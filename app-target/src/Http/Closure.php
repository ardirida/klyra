<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\Closure as ClosureStore;
use Wf\Data\EventLog;
use Wf\Data\Inventory;
use Wf\Data\Memberships;
use Wf\Data\Tokens;
use Wf\Data\Users;
use Wf\Domain\Approval;
use Wf\Domain\CalendarDate;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;
use Wf\Security\Token;
use Wf\View\Component;

/**
 * La chiusura del proprio conto e il collegamento che la annulla.
 * Si contano le righe che spariscono, si chiedono password e indirizzo riscritto, e niente si cancella subito:
 * la finestra di ripensamento è la vera difesa.
 */
final class Closure
{
    use CredentialCheck;
    use LinkPage;
    use WaitText;
    use OutcomeForm;

    /** Il prefisso dei testi della pagina che riapre il conto. */
    private const REOPEN_TEXT = 'reopen';

    /** Campi del modulo. */
    public const PASSWORD_FIELD = 'current_password';
    public const CONFIRM_FIELD = 'confirm';

    /** Nomi delle due operazioni nel registro delle azioni, distinti per sapere quale è avvenuta. */
    private const CLOSE_EVENT = 'account.close';
    private const REOPEN_EVENT = 'account.reopen';

    /** Identificativo dell'avviso di esito. */
    private const NOTICE_ID = 'closure-notice';

    /** Prefisso dei testi che dicono l'attesa. */
    private const WAIT_TEXT = 'closure.blocked.';

    /**
     * Giorni del giro delle copie fuori dalla macchina: dalle copie i dati spariscono quando la copia viene
     * sostituita.
     */
    public const BACKUP_DAYS = 90;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'invio che chiude. Ordine dei controlli: tentativi, indirizzo riscritto, password. */
    public function close(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note('Chiusura del conto durante il blocco.');

            return $this->blocked($wait);
        }

        if (!$this->confirmed($identity)) {
            $this->note('Indirizzo del conto non riscritto nella chiusura.');

            return $this->back(Routes::MISMATCH);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->context->events()->record(self::CLOSE_EVENT, EventLog::DENIED, $identity);
            $this->note('Password non corrispondente nella chiusura del conto.');

            $refused = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($refused) ? $this->blocked($refused) : $this->back(Routes::INVALID);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        $stake = $this->stake($now);

        if ($stake['shared'] && !$this->consent()->spend(Approval::DELETE_SPACE, (int) $stake['target'], $now)) {
            $this->context->events()->record(self::CLOSE_EVENT, EventLog::DENIED, $identity);
            $this->note('Chiusura senza il consenso del secondo proprietario.');

            return $this->back(Routes::CONSENT_NEEDED);
        }

        return $this->apply($identity, $now);
    }

    /**
     * Che cosa porta via la chiusura oltre al conto, e se serve il consenso di un altro proprietario.
     * Lo spazio sparisce solo se chiude chi lo possiede.
     *
     * @return array{atStake: bool, shared: bool, awaits: bool, target: ?int, request: ?array{id: int, operation: string, target: int, requester: int, granter: ?int, expires: int}}
     */
    private function stake(int $now): array
    {
        $membership = $this->context->membership();

        if ($membership === null || !$membership->allows(Permissions::OWNERSHIP_WRITE)) {
            return ['atStake' => false, 'shared' => false, 'awaits' => false, 'target' => null, 'request' => null];
        }

        $target = (new Memberships($this->context->database(), $membership))->own();
        $situation = $this->consent()->situation(Approval::DELETE_SPACE, (int) $target, $now);
        $request = $situation['request'];
        $shared = $situation['path'] === Approval::SECOND_CONSENT;

        return [
            'atStake' => true,
            'shared' => $shared,
            'awaits' => $shared && ($request === null || Approval::stateOf($request, $now) !== Approval::GRANTED),
            'target' => $target,
            'request' => $request,
        ];
    }

    /** Chi controlla se la chiusura ha il consenso che le serve. */
    private function consent(): Consent
    {
        return new Consent($this->context, $this->membership());
    }

    /**
     * La chiusura vera e propria: conto, collegamento di riapertura, sessioni e messaggio in una transazione sola.
     */
    private function apply(int $identity, int $now): Response
    {
        $token = Token::newToken();
        $users = new Users($this->context->database());

        $closed = $this->context->atomically(function () use ($identity, $now, $token, $users): bool {
            if (!$this->store($identity)->close(Token::fingerprint($token), $now)) {
                return false;
            }

            $this->announce(
                $users->emailOf($identity),
                $users->nameOf($identity),
                $token,
                ClosureStore::removalAt($now),
            );

            return true;
        });

        if (!$closed) {
            $this->note('Chiusura di un conto già chiuso.');

            return $this->finish();
        }

        $this->context->cache()->forget(Memberships::ownedBy($this->context->database(), $identity));
        $this->context->events()->record(self::CLOSE_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::CLOSE_EVENT,
            'success',
            'Conto chiuso su richiesta del proprietario.',
            $identity,
        );

        return $this->finish();
    }

    /** La pagina del collegamento che riapre il conto. */
    public function offer(): Response
    {
        $token = $this->presentedToken();
        $holder = $token === null
            ? null
            : (new Tokens($this->context->database()))->holderOf(
                Token::fingerprint($token),
                ClosureStore::RESTORE_TYPE,
                $this->context->now(),
            );

        if ($holder === null) {
            return $this->expired();
        }

        return Response::html(Response::STATUS_OK, $this->linkPage(self::REOPEN_TEXT, Routes::REOPEN . '/' . $token));
    }

    /**
     * L'invio che riapre il conto. Il collegamento si consuma prima di riaprire; chi riapre passa poi dall'accesso.
     */
    public function restore(): Response
    {
        $token = $this->presentedToken();

        if ($token === null) {
            return $this->expired();
        }

        $outcome = $this->context->atomically(function () use ($token): array {
            $holder = (new Tokens($this->context->database()))->claim(
                Token::fingerprint($token),
                ClosureStore::RESTORE_TYPE,
                $this->context->now(),
            );

            if ($holder === null) {
                return ['holder' => null, 'restored' => false];
            }

            return ['holder' => $holder, 'restored' => $this->store($holder)->restore()];
        });

        $holder = $outcome['holder'];

        if ($holder === null) {
            return $this->expired();
        }

        if (!$outcome['restored']) {
            $this->context->events()->record(self::REOPEN_EVENT, EventLog::FAILURE, $holder);

            return $this->expired();
        }

        $this->context->events()->record(self::REOPEN_EVENT, EventLog::SUCCESS, $holder);
        $this->context->logger()->write(
            Logger::INFO,
            self::REOPEN_EVENT,
            'success',
            'Chiusura annullata da collegamento.',
            $holder,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::REOPENED,
        );
    }

    /** Se chi invia ha riscritto l'indirizzo del conto, senza badare a maiuscole e spazi ai bordi. */
    private function confirmed(int $identity): bool
    {
        $stored = (new Users($this->context->database()))->emailOf($identity);
        $written = trim($this->context->form(self::CONFIRM_FIELD) ?? '');

        return $stored !== '' && strcasecmp($stored, $written) === 0;
    }

    /** Il messaggio con il collegamento di riapertura e il giorno oltre il quale non vale più. */
    private function announce(string $email, string $name, string $token, int $removalAt): void
    {
        if ($email === '') {
            return;
        }

        $link = $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::REOPEN . '/' . $token;

        $this->context->queueMail(
            $email,
            $this->context->text('email.account_closed.subject'),
            $this->context->text('email.account_closed.body', [
                'name' => $name,
                'product' => $this->context->text('app.name'),
                'day' => CalendarDate::today($removalAt),
                'link' => $link,
            ]),
            MailKind::Notice,
        );
    }

    /** Dopo la chiusura si torna al modulo di accesso, con la notizia sopra. */
    private function finish(): Response
    {
        $this->context->endSession();

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::CLOSED_ACCOUNT,
        );
    }

    /** Il deposito della chiusura per questo conto. */
    private function store(int $identity): ClosureStore
    {
        $database = $this->context->database();
        $membership = Memberships::lookup($database, $identity, $this->context->now());

        if ($membership === null) {
            throw new ForbiddenError('Chiusura del conto raggiunta senza appartenenza.');
        }

        return new ClosureStore(
            $database,
            $identity,
            $membership->role,
            $this->context->sessions(),
            new Tokens($database),
        );
    }

    /** Il valore del collegamento arrivato nel percorso, se leggibile. */
    private function presentedToken(): ?string
    {
        return Token::presented($this->context->segment());
    }

    /** L'identità di chi chiede. Il controllo resta contro una rotta dichiarata male. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Chiusura del conto raggiunta senza identità.');
        }

        return $identity;
    }

    /** Lo spazio e il ruolo di chi guarda. Senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Chiusura del conto raggiunta senza appartenenza.');
        }

        return $membership;
    }

    /** L'indirizzo a cui torna un invio rifiutato. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::CLOSURE . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il rifiuto per troppi tentativi: una pagina, per portare codice e intestazione dell'attesa. */
    private function blocked(int $wait): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->toast($this->waitText($wait), Countdown::declare($this->context, $wait, Routes::CLOSURE))),
            ['Retry-After' => (string) $wait],
        );
    }

    /** Un collegamento di annullamento che non vale: un esito solo per inesistente, scaduto o già usato. */
    private function expired(): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::REOPEN_EVENT,
            'denied',
            'Collegamento di riapertura scaduto, già usato o sconosciuto.',
        );

        return Response::html(
            Response::STATUS_GONE,
            $this->linkPage(self::REOPEN_TEXT, Routes::REOPEN . '/', $this->context->text(self::REOPEN_TEXT . '.expired')),
        );
    }

    /** L'avviso da mostrare, già reso, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        $text = match ($outcome) {
            Routes::MISMATCH => 'closure.mismatch',
            Routes::INVALID => 'closure.invalid',
            Routes::CONSENT_NEEDED => 'closure.consent_needed',
            default => null,
        };

        return $text === null ? null : $this->toast($this->context->text($text));
    }

    /**
     * L'avviso di un rifiuto, in cima alla pagina.
     *
     * @param ?array<string, string> $countdown
     */
    private function toast(string $text, ?array $countdown = null): string
    {
        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => 'danger',
            'title' => $this->context->text('notice.failed'),
            'text' => $text,
            'countdown' => $countdown,
            'dismissible' => true,

            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** La schermata della chiusura, con l'eventuale avviso. */
    private function page(?string $notice): string
    {
        $this->context->streamHead();

        $identity = $this->identity();
        $now = $this->context->now();
        $stake = $this->stake($now);
        $rows = $this->countRows();

        return Response::view(__DIR__ . '/../View/closure.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('closure.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('closure.intro'),
            'countsTitle' => $this->context->text('closure.counts.title'),
            'countsCaption' => $this->context->text('closure.counts.caption'),
            'countColumns' => [
                $this->context->text('closure.counts.column.entity'),
                $this->context->text('closure.counts.column.total'),
            ],
            'counts' => $rows,
            'whenTitle' => $this->context->text('closure.when.title'),
            'whenText' => $this->context->text('closure.when.text', [
                'number' => (string) ClosureStore::GRACE_DAYS,
                'day' => CalendarDate::today(ClosureStore::removalAt($now)),
            ]),
            'whereTitle' => $this->context->text('closure.where.title'),
            'whereText' => $this->context->text('closure.where.text', ['number' => (string) self::BACKUP_DAYS]),
            'keptText' => $this->context->text('closure.kept.text'),
            'exportText' => $this->context->text('closure.export.text'),
            'exportLabel' => $this->context->text('closure.export.link'),
            'exportPath' => Routes::APPROVALS . '?' . Routes::OPERATION . '=' . rawurlencode(Approval::EXPORT),
        ] + $this->formValues($stake, $identity, $notice));
    }

    /**
     * Quante righe di ogni genere contiene lo spazio, per la tabella dei conteggi.
     *
     * @return list<array{label: string, total: string}>
     */
    private function countRows(): array
    {
        $membership = $this->membership();
        $counts = (new Inventory($this->context->database(), $membership))->counts(Inventory::lostBy($membership));
        $rows = [];

        foreach ($counts as $entity => $total) {
            $rows[] = [
                'label' => $this->context->text('closure.entity.' . $entity),
                'total' => (string) $total,
            ];
        }

        return $rows;
    }

    /**
     * I valori della pagina dal consenso in giù: richiesta di consenso, modulo di conferma e campi.
     *
     * @param array<string, mixed> $stake
     * @return array<string, mixed>
     */
    private function formValues(array $stake, int $identity, ?string $notice): array
    {
        return [
        'aloneText' => $stake['atStake'] && !$stake['shared'] ? $this->context->text('closure.alone') : '',
        'stakeText' => $stake['atStake'] ? $this->context->text('closure.stake') : '',
        'awaits' => $stake['awaits'],
        'awaitsText' => $this->context->text(
            $stake['request'] === null ? 'closure.consent.absent' : 'closure.consent.pending',
        ),
        'askLabel' => $this->context->text('closure.consent.ask'),
        'askPath' => Routes::APPROVALS_REQUEST,
        'approvalsLabel' => $this->context->text('closure.consent.link'),
        'approvalsPath' => Routes::APPROVALS,
        'operationField' => Approvals::OPERATION_FIELD,
        'operation' => Approval::DELETE_SPACE,
        'formTitle' => $this->context->text('closure.form.title'),
        'formText' => $this->context->text('closure.form.text', [
            'address' => (new Users($this->context->database()))->emailOf($identity),
        ]),
        'passwordLabel' => $this->context->text('closure.password.label'),
        'confirmLabel' => $this->context->text('closure.confirm.label'),
        'confirmHint' => $this->context->text('closure.confirm.hint'),
        'submitLabel' => $this->context->text('closure.submit'),
        'actionPath' => Routes::CLOSURE,
        'backLabel' => $this->context->text('closure.back.link'),
        'backPath' => Routes::SETTINGS,
        'notice' => $notice,
        'passwordInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::INVALID),
        'confirmInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::MISMATCH),
        'token' => $this->context->csrfToken(),
        'tokenField' => Csrf::FIELD,
        'passwordField' => self::PASSWORD_FIELD,
        'confirmField' => self::CONFIRM_FIELD,
        'passwordMax' => Password::MAX_LENGTH,
        ];
    }

    /** Scrive nel registro tecnico una chiusura rifiutata. */
    private function note(string $detail): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::CLOSE_EVENT,
            'denied',
            $detail,
            $this->context->identity(),
        );
    }
}
