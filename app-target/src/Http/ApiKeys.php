<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\ApiTokens;
use Wf\Data\EventLog;
use Wf\Domain\CalendarDate;
use Wf\Domain\SafeText;
use Wf\Security\ApiToken;
use Wf\Security\Csrf;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * La schermata delle chiavi dell'API: crearle, guardarle, revocarle.
 * La governa chi possiede lo spazio; il valore si mostra una volta sola e in tabella resta l'impronta.
 */
final class ApiKeys
{
    use CredentialCheck;
    use SecurityNotice;
    use WaitText;

    /** I campi dei moduli. */
    public const NAME_FIELD = Routes::API_NAME_FIELD;
    public const LIFETIME_FIELD = Routes::API_LIFETIME_FIELD;
    public const KEY_FIELD = Routes::API_KEY_FIELD;

    /** La password di chi crea la chiave: una sessione rubata da sola non basta. */
    public const PASSWORD_FIELD = 'password';

    /** Prefisso dei testi che dicono l'attesa. */
    private const WAIT_TEXT = 'profile.blocked.';

    /**
     * Un campo per ambito: il confine rifiuta un campo che arriva come elenco.
     *
     * @var array<string, string>
     */
    public const SCOPE_FIELDS = [
        ApiToken::ACCOUNTS_READ => Routes::API_SCOPE_FIELD . '_conti',
        ApiToken::MOVEMENTS_READ => Routes::API_SCOPE_FIELD . '_movimenti',
        ApiToken::GOALS_READ => Routes::API_SCOPE_FIELD . '_obiettivi',
    ];

    /** Il valore che una casella accesa manda. */
    public const SCOPE_ON = 'on';

    private const NOTICE_ID = 'api-notice';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La schermata, con l'eventuale avviso. */
    public function form(): Response
    {
        $this->context->events()->record(
            'api_token.list',
            EventLog::SUCCESS,
            $this->identity(),
            $this->workspace(),
        );

        return Response::html(Response::STATUS_OK, $this->page($this->noticeFor($this->context->query(Routes::OUTCOME)), null));
    }

    /**
     * Crea una chiave e la mostra una volta.
     * Prima nome e ambiti, poi la password con il conteggio dei tentativi.
     */
    public function create(): Response
    {
        $this->requireOwner(ApiTokens::CREATE_EVENT);

        $name = trim($this->context->form(self::NAME_FIELD) ?? '');
        $scopes = ApiToken::write($this->chosenScopes());
        $lifetime = (int) ($this->context->form(self::LIFETIME_FIELD) ?? '0');

        $invalid = $this->invalidReason($name, $scopes, $lifetime);

        if ($invalid !== null) {
            $this->note(ApiTokens::CREATE_EVENT, $invalid);

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::INVALID), null));
        }

        $refused = $this->refusedPassword();

        if ($refused !== null) {
            return $refused;
        }

        $store = new ApiTokens($this->context->database());

        if ($store->activeCount($this->workspace()) >= ApiTokens::MAX_TOKENS) {
            $this->note(ApiTokens::CREATE_EVENT, 'Chiave in più oltre il tetto.');

            return $this->back(Routes::FULL);
        }

        [$done, $token] = $this->mint($store, $name, $scopes, $lifetime);

        if ($done['replayed']) {
            return Response::html(Response::STATUS_OK, $this->page(null, null));
        }

        $id = (int) $done['result']['id'];

        $this->context->events()->record(ApiTokens::CREATE_EVENT, EventLog::SUCCESS, $this->identity(), $id);
        $this->context->logger()->write(Logger::INFO, ApiTokens::CREATE_EVENT, 'success', 'Credenziale dell\'API creata.', $this->identity());

        return Response::html(Response::STATUS_OK, $this->page(null, ['name' => $name, 'token' => $token]));
    }

    /** Il rifiuto se la password non corrisponde, altrimenti null. Conta come un cambio di password. */
    private function refusedPassword(): ?Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note(ApiTokens::CREATE_EVENT, 'Creazione di una chiave durante il blocco.');

            return $this->blocked($wait);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->note(ApiTokens::CREATE_EVENT, 'Password non corrispondente alla creazione di una chiave.');
            $this->context->events()->record(ApiTokens::CREATE_EVENT, EventLog::DENIED, $identity);
            $failure = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($failure)
                ? $this->blocked($failure)
                : Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::MISMATCH), null));
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return null;
    }

    /** Il rifiuto per troppi tentativi, con l'attesa dichiarata. */
    private function blocked(int $wait): Response
    {
        $notice = Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => Component::TONE_DANGER,
            'title' => $this->context->text('notice.failed'),
            'text' => $this->waitText($wait),
            'countdown' => Countdown::declare($this->context, $wait, Routes::SETTINGS_API),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);

        return Response::html(Response::STATUS_TOO_MANY_REQUESTS, $this->page($notice, null), ['Retry-After' => (string) $wait]);
    }

    /**
     * Gli ambiti spuntati, nell'ordine dei campi.
     *
     * @return list<string>
     */
    private function chosenScopes(): array
    {
        $chosen = [];

        foreach (self::SCOPE_FIELDS as $scope => $field) {
            if ($this->context->form($field) === self::SCOPE_ON) {
                $chosen[] = $scope;
            }
        }

        return $chosen;
    }

    /** Perché la chiave non si può creare, oppure null. */
    private function invalidReason(string $name, string $scopes, int $lifetime): ?string
    {
        if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > ApiToken::NAME_MAX) {
            return 'Nome della chiave non accettabile.';
        }

        if ($scopes === '') {
            return 'Chiave senza nessun ambito.';
        }

        if (!in_array($lifetime, ApiToken::LIFETIMES_DAYS, true)) {
            return 'Durata della chiave fuori dall\'elenco.';
        }

        return null;
    }

    /**
     * La chiave nuova in chiaro e l'esito dell'operazione che ne salva l'impronta.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function mint(ApiTokens $store, string $name, string $scopes, int $lifetime): array
    {
        $now = $this->context->now();
        $expires = $now + $lifetime * CalendarDate::DAY_SECONDS;
        $token = ApiToken::newToken();

        $done = (new \Wf\Data\Operations(
            $this->context->database(),
            $this->identity(),
            (string) $this->context->membership()?->role,
        ))->once(
            $now,
            $this->context->operationKey() ?? '',
            ApiTokens::CREATE_EVENT,
            fn (): array => ['id' => $this->changeAndNotify(
                $this->identity(),
                'email.api_key_added',
                fn (): int => $store->create(
                    [
                        'workspace' => $this->workspace(),
                        'user' => $this->identity(),
                    ],
                    $name,
                    ApiToken::fingerprint($token, $this->context->key()),
                    $scopes,
                    $expires,
                ),
                ['key' => $name, 'day' => CalendarDate::today($expires)],
            )],
        );

        return [$done, $token];
    }

    /** Revoca una chiave dello spazio. */
    public function revoke(): Response
    {
        $this->requireOwner(ApiTokens::REVOKE_EVENT);

        $chosen = (int) ($this->context->form(self::KEY_FIELD) ?? '0');
        $store = new ApiTokens($this->context->database());

        if ($chosen <= 0 || !$store->revoke($this->workspace(), $chosen, $this->context->now())) {
            $this->note(ApiTokens::REVOKE_EVENT, 'Revoca di una chiave che non c\'era o era già revocata.');

            return $this->back(Routes::GONE);
        }

        $this->context->events()->record(ApiTokens::REVOKE_EVENT, EventLog::SUCCESS, $this->identity(), $chosen);
        $this->context->logger()->write(Logger::WARNING, ApiTokens::REVOKE_EVENT, 'success', 'Credenziale dell\'API revocata.', $this->identity());

        return $this->back(Routes::API_REVOKED);
    }

    /** Ferma chi non possiede lo spazio: creare e revocare chiavi spetta a lui. */
    private function requireOwner(string $event): void
    {
        if (!$this->writes()) {
            $this->note($event, 'Gesto sulle chiavi dell\'API da chi non possiede lo spazio.');
            $this->context->events()->record($event, EventLog::DENIED, $this->identity());

            throw new ForbiddenError('Le chiavi dell\'API le governa chi possiede lo spazio.');
        }
    }

    /** Se chi guarda possiede lo spazio. */
    private function writes(): bool
    {
        return $this->context->membership()?->allows(Permissions::SETTINGS_WRITE) === true;
    }

    /** Lo spazio di chi chiede. Senza appartenenza la schermata non si apre. */
    private function workspace(): int
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata delle chiavi dell\'API raggiunta senza appartenenza.');
        }

        return $membership->workspaceId;
    }

    /** La persona che chiede. Senza sessione la schermata non si apre. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata delle chiavi dell\'API raggiunta senza identità.');
        }

        return $identity;
    }

    /** Scrive nel registro tecnico un rifiuto. */
    private function note(string $event, string $detail): void
    {
        $this->context->logger()->write(Logger::WARNING, $event, 'denied', $detail, $this->context->identity());
    }

    /** L'avviso da mostrare, già reso, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::API_REVOKED => [Component::TONE_SUCCESS, 'notice.done', 'api.keys.revoked'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'api.keys.mismatch'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'api.keys.gone'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'api.keys.invalid'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'api.keys.full'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        if ($outcome === Routes::INVALID && $this->context->form(self::NAME_FIELD) !== null) {
            $name = trim($this->context->form(self::NAME_FIELD) ?? '');
            $scoped = false;

            foreach (self::SCOPE_FIELDS as $field) {
                $scoped = $scoped || $this->context->form($field) === self::SCOPE_ON;
            }

            $text = match (true) {
                $name === '' || !SafeText::isClean($name) || SafeText::length($name) > ApiToken::NAME_MAX => 'api.keys.invalid.name',
                !$scoped => 'api.keys.invalid.scopes',
                default => 'api.keys.invalid.lifetime',
            };
        }

        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => $tone,
            'title' => $this->context->text($title),
            'text' => $this->context->text($text),
            'dismissible' => true,
            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** Torna alla schermata con l'esito nell'indirizzo. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SETTINGS_API . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /**
     * La schermata: chiavi, modulo di creazione e, dopo una creazione, il valore.
     *
     * @param array{name: string, token: string}|null $born
     */
    private function page(?string $notice, ?array $born): string
    {
        $writes = $this->writes();
        $rows = $this->tokenRows();

        return Response::view(__DIR__ . '/../View/api-keys.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('api.keys.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('api.keys.intro'),
            'notice' => $notice,
            'writes' => $writes,
            'readOnly' => $writes ? null : $this->context->text('api.keys.read_only'),
            'born' => $born,
            'bornTitle' => $this->context->text('api.keys.born.title'),
            'bornText' => $this->context->text('api.keys.born.text'),
            'bornLabel' => $this->context->text('api.keys.born.label'),
            'caption' => $this->context->text('api.keys.caption'),
            'columns' => [
                $this->context->text('api.keys.column.name'),
                $this->context->text('api.keys.column.holder'),
                $this->context->text('api.keys.column.scopes'),
                $this->context->text('api.keys.column.expires'),
                $this->context->text('api.keys.column.used'),
            ],
            'rows' => $rows,
            'revokedLabel' => $this->context->text('api.keys.revoked_mark'),
            'neverLabel' => $this->context->text('api.keys.never'),
            'revokeLabel' => $this->context->text('api.keys.revoke'),
            'revokePath' => Routes::SETTINGS_API_REVOKE,
            'keyField' => self::KEY_FIELD,
            'empty' => $rows === [] ? Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('api.keys.empty.title'),
                'text' => $this->context->text('api.keys.empty.text'),
                'action' => ['label' => $this->context->text('api.keys.empty.action'), 'path' => '#api-name'],
            ]) : null,
        ] + $this->formData($rows));
    }

    /**
     * Le chiavi dello spazio, pronte per la tabella.
     *
     * @return list<array<string, mixed>>
     */
    private function tokenRows(): array
    {
        $store = new ApiTokens($this->context->database());
        $rows = [];

        foreach ($store->ofWorkspace($this->workspace()) as $token) {
            $rows[] = [
                'id' => (string) $token['id'],
                'name' => $token['name'],
                'holder' => $token['holder'],
                'scopes' => ApiToken::read($token['scopes']),
                'expires' => Formatter::date($token['expires']) ?? '',
                'lastUsed' => $token['lastUsed'] === null ? null : (Formatter::date($token['lastUsed']) ?? ''),
                'revoked' => $token['revoked'] === null ? null : (Formatter::date($token['revoked']) ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Le durate tra cui scegliere.
     *
     * @return list<array{value: string, label: string, chosen: bool}>
     */
    private function lifetimeChoices(): array
    {
        $wanted = (string) ($this->context->form(self::LIFETIME_FIELD) ?? '');
        $lifetimes = [];

        foreach (ApiToken::LIFETIMES_DAYS as $days) {
            $lifetimes[] = [
                'value' => (string) $days,
                'label' => $this->context->text('api.keys.lifetime.' . $days),
                'chosen' => $wanted === '' ? $days === ApiToken::DEFAULT_LIFETIME_DAYS : (string) $days === $wanted,
            ];
        }

        return $lifetimes;
    }

    /**
     * Gli ambiti da spuntare, come scelti prima di un rifiuto.
     *
     * @return list<array{field: string, value: string, label: string, checked: bool}>
     */
    private function scopeChoices(): array
    {
        $scopeChoices = [];

        foreach (self::SCOPE_FIELDS as $scope => $field) {
            $scopeChoices[] = [
                'field' => $field,
                'value' => self::SCOPE_ON,
                'label' => $this->context->text('api.keys.scope.' . $scope),
                'checked' => $this->context->form($field) === self::SCOPE_ON,
            ];
        }

        return $scopeChoices;
    }

    /**
     * I valori del modulo, e se il tetto delle chiavi attive è raggiunto.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private function formData(array $rows): array
    {
        $lifetimes = $this->lifetimeChoices();
        $scopeChoices = $this->scopeChoices();

        return [
        'createTitle' => $this->context->text('api.keys.create.title'),
        'createText' => $this->context->text('api.keys.create.text'),
        'nameLabel' => $this->context->text('api.keys.name.label'),
        'nameHint' => $this->context->text('api.keys.name.hint'),
        'nameField' => self::NAME_FIELD,
        'nameValue' => trim($this->context->form(self::NAME_FIELD) ?? ''),
        'nameMax' => ApiToken::NAME_MAX,
        'scopesLabel' => $this->context->text('api.keys.scopes.label'),
        'scopeChoices' => $scopeChoices,
        'lifetimeLabel' => $this->context->text('api.keys.lifetime.label'),
        'lifetimeField' => self::LIFETIME_FIELD,
        'lifetimes' => $lifetimes,
        'createSubmit' => $this->context->text('api.keys.create.submit'),
        'createPath' => Routes::SETTINGS_API,
        'full' => count(array_filter($rows, static fn (array $r): bool => $r['revoked'] === null)) >= ApiTokens::MAX_TOKENS,
        'fullText' => $this->context->text('api.keys.full'),
        'backLabel' => $this->context->text('api.keys.back.link'),
        'backPath' => Routes::SETTINGS,
        'token' => $this->context->csrfToken(),
        'tokenField' => Csrf::FIELD,
        'passwordField' => self::PASSWORD_FIELD,
        'passwordLabel' => $this->context->text('api.keys.password.label'),
        'passwordMax' => Password::MAX_LENGTH,
        'operation' => $this->context->operationKey() ?? \Wf\Core\Idempotency::newKey(),
        'operationField' => \Wf\Core\Idempotency::FIELD,
        ];
    }
}
