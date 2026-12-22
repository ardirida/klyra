<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\EventLog;
use Wf\Data\Passkeys as Keys;
use Wf\Data\Users;
use Wf\Domain\SafeText;
use Wf\Security\Csrf;
use Wf\Security\Password;
use Wf\Security\RateLimit;
use Wf\Security\WebAuthn;
use Wf\Security\WebAuthnError;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * Le chiavi del dispositivo e l'interruttore della password.
 *
 * La password si spegne solo con almeno due chiavi. Aggiungere o togliere chiavi e spegnere la password chiedono la
 * password; riaccenderla chiede una chiave.
 */
final class Passkeys
{
    use CredentialCheck;
    use KeyChallenge;
    use SecurityNotice;
    use WaitText;
    use OutcomeForm;

    public const NAME_FIELD = 'name';
    public const PASSWORD_FIELD = 'password';
    public const KEY_FIELD = 'key';
    public const ATTESTATION_FIELD = 'attestation';
    public const TRANSPORTS_FIELD = 'transports';

    /** I campi con cui il browser riporta una firma, gli stessi del modulo di accesso. */
    public const CLIENT_FIELD = Login::CLIENT_FIELD;
    public const CREDENTIAL_FIELD = Login::CREDENTIAL_FIELD;
    public const AUTHENTICATOR_FIELD = Login::AUTHENTICATOR_FIELD;
    public const SIGNATURE_FIELD = Login::SIGNATURE_FIELD;
    public const CHALLENGE_FIELD = Login::CHALLENGE_FIELD;

    /** I nomi della password spenta e riaccesa nel registro delle azioni. */
    public const DISABLE_EVENT = 'password.disable';
    public const ENABLE_EVENT = 'password.enable';

    /** Sotto quante chiavi la password non si spegne. */
    public const KEYS_TO_DISABLE = 2;

    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'profile.blocked.';

    private const NOTICE_ID = 'passkeys-notice';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Una chiave nuova: prima il nome, poi la password, l'attestato per ultimo. */
    public function add(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $name = trim($this->context->form(self::NAME_FIELD) ?? '');

        if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > WebAuthn::NAME_MAX) {
            $this->note(Keys::ADD_EVENT, 'Nome della chiave non accettabile.');

            return $this->back(Routes::INVALID);
        }

        $keys = new Keys($this->context->database());

        if ($keys->countOf($identity) >= Keys::MAX_KEYS) {
            $this->note(Keys::ADD_EVENT, 'Chiave in più oltre il tetto.');

            return $this->back(Routes::FULL);
        }

        $refused = $this->refusedPassword($identity, Keys::ADD_EVENT, Routes::PROFILE_PASSKEYS, $now);

        if ($refused !== null) {
            return $refused->status() === 303
                ? Response::html(422, $this->page($this->noticeFor(Routes::MISMATCH), $name))
                : $refused;
        }

        try {
            $born = $this->registrationOf($now);
        } catch (WebAuthnError $refusal) {
            $this->note(Keys::ADD_EVENT, 'Chiave rifiutata: ' . $refusal->getMessage());
            $this->context->events()->record(Keys::ADD_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::KEY_UNREGISTERED);
        }

        return $this->stored($keys, $identity, $name, $born);
    }

    /**
     * La chiave attestata entra con il suo nome e l'avviso che la annuncia.
     *
     * @param array{credentialId: string, publicKey: string, algorithm: int, signCount: int, aaguid: ?string, backedUp: bool, verified: bool} $born
     */
    private function stored(Keys $keys, int $identity, string $name, array $born): Response
    {
        $born['name'] = $name;
        $born['transports'] = $this->transportsIn($this->context->form(self::TRANSPORTS_FIELD));

        $added = $this->changeAndNotify(
            $identity,
            'email.passkey_added',
            static fn (): bool => $keys->add($identity, $born),
        );

        if (!$added) {
            $this->note(Keys::ADD_EVENT, 'Chiave con un identificativo già registrato.');
            $this->context->events()->record(Keys::ADD_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::KEY_UNREGISTERED);
        }

        $this->context->events()->record(Keys::ADD_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(Logger::INFO, Keys::ADD_EVENT, 'success', 'Chiave del dispositivo aggiunta.', $identity);

        return $this->back(Routes::KEY_ADDED);
    }

    /** Toglie una chiave. A password spenta l'ultima non si toglie. */
    public function remove(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $chosen = (int) ($this->context->form(self::KEY_FIELD) ?? '0');
        $refused = $this->refusedPassword($identity, Keys::REMOVE_EVENT, Routes::PROFILE_PASSKEYS_REMOVE, $now);

        if ($refused !== null) {
            return $refused;
        }

        $keys = new Keys($this->context->database());
        $users = new Users($this->context->database());

        // Nullo vuol dire che è l'ultima chiave di un conto senza password, falso che la chiave non c'era.
        $removed = $this->changeAndNotify(
            $identity,
            'email.passkey_removed',
            static fn (): ?bool => $users->passwordDisabled($identity) && $keys->countOf($identity) <= 1
                ? null
                : $chosen > 0 && $keys->remove($identity, $chosen),
        );

        if ($removed === null) {
            $this->note(Keys::REMOVE_EVENT, 'Rimozione dell\'ultima chiave a password spenta.');

            return $this->back(Routes::KEY_LAST);
        }

        if (!$removed) {
            $this->note(Keys::REMOVE_EVENT, 'Rimozione di una chiave che non c\'era.');

            return $this->back(Routes::GONE);
        }

        $this->context->events()->record(Keys::REMOVE_EVENT, EventLog::SUCCESS, $identity, $chosen);
        $this->context->logger()->write(Logger::WARNING, Keys::REMOVE_EVENT, 'success', 'Chiave del dispositivo tolta.', $identity);

        return $this->back(Routes::KEY_REMOVED);
    }

    /** Spegne la password e chiude le altre sessioni. */
    public function disablePassword(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $keys = new Keys($this->context->database());

        if ($keys->countOf($identity) < self::KEYS_TO_DISABLE) {
            $this->note(self::DISABLE_EVENT, 'Password da spegnere con meno di due chiavi.');

            return $this->back(Routes::KEYS_FEW);
        }

        $refused = $this->refusedPassword($identity, self::DISABLE_EVENT, Routes::PROFILE_PASSWORD_OFF, $now);

        if ($refused !== null) {
            return $refused;
        }

        $users = new Users($this->context->database());
        $store = $this->context->sessions();
        $current = $this->currentPrint();

        $disabled = $this->changeAndNotify(
            $identity,
            'email.password_disabled',
            static function () use ($users, $store, $identity, $now, $current): bool {
                if (!$users->disablePassword($identity, $now)) {
                    return false;
                }

                $store->revokeAll($identity, $current);

                return true;
            },
        );

        if (!$disabled) {
            return $this->back(Routes::PASSWORD_OFF);
        }

        $this->context->events()->record(self::DISABLE_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(Logger::WARNING, self::DISABLE_EVENT, 'success', 'Password spenta: il conto si apre solo con le chiavi.', $identity);

        return $this->back(Routes::PASSWORD_OFF);
    }

    /** Riaccende la password con la firma di una chiave di chi chiede. */
    public function enablePassword(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $keys = new Keys($this->context->database());

        try {
            $credentialId = WebAuthn::decode($this->context->form(self::CREDENTIAL_FIELD) ?? '');
            $found = $credentialId === null || $credentialId === '' ? null : $keys->find($credentialId);

            if ($found === null || $found['user'] !== $identity) {
                throw new WebAuthnError('Chiave che non è di questo conto.');
            }

            $entry = $this->assertionOf($found, $now);
        } catch (WebAuthnError $refusal) {
            $this->note(self::ENABLE_EVENT, 'Firma rifiutata: ' . $refusal->getMessage());
            $this->context->events()->record(self::ENABLE_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::KEY_REFUSED);
        }

        $keys->used($found['id'], $entry['signCount'], $now);

        $enabled = $this->changeAndNotify(
            $identity,
            'email.password_enabled',
            fn (): bool => (new Users($this->context->database()))->enablePassword($identity),
        );

        if (!$enabled) {
            return $this->back(Routes::PASSWORD_ON);
        }

        $this->context->events()->record(self::ENABLE_EVENT, EventLog::SUCCESS, $identity, $found['id']);
        $this->context->logger()->write(Logger::INFO, self::ENABLE_EVENT, 'success', 'Password riaccesa con una chiave.', $identity);

        return $this->back(Routes::PASSWORD_ON);
    }

    /**
     * La chiave riportata dal browser, verificata.
     *
     * @return array{credentialId: string, publicKey: string, algorithm: int, signCount: int, aaguid: ?string, backedUp: bool, verified: bool}
     * @throws WebAuthnError
     */
    private function registrationOf(int $now): array
    {
        $challenge = $this->challengeFor($this->currentPrint(), $now);
        $attestation = WebAuthn::decode($this->context->form(self::ATTESTATION_FIELD) ?? '');
        $clientJson = WebAuthn::decode($this->context->form(self::CLIENT_FIELD) ?? '');

        if ($attestation === null || $attestation === '' || $clientJson === null || $clientJson === '') {
            throw new WebAuthnError('Risposta del browser scritta in una forma che non si legge.');
        }

        $baseUrl = $this->context->config()->text(ConfigSchema::APP_BASE_URL);

        return WebAuthn::registration($attestation, $clientJson, $challenge, WebAuthn::origin($baseUrl), WebAuthn::rpId($baseUrl));
    }

    /**
     * La firma riportata dal browser, verificata contro una chiave di questo conto.
     *
     * @param array{id: int, user: int, publicKey: string, algorithm: int, signCount: int, active: bool, verified: bool} $found
     * @return array{signCount: int, verified: bool}
     * @throws WebAuthnError
     */
    private function assertionOf(array $found, int $now): array
    {
        $challenge = $this->challengeFor($this->currentPrint(), $now);
        $clientJson = WebAuthn::decode($this->context->form(self::CLIENT_FIELD) ?? '');
        $authData = WebAuthn::decode($this->context->form(self::AUTHENTICATOR_FIELD) ?? '');
        $signature = WebAuthn::decode($this->context->form(self::SIGNATURE_FIELD) ?? '');

        if ($clientJson === null || $authData === null || $signature === null) {
            throw new WebAuthnError('Risposta del browser scritta in una forma che non si legge.');
        }

        $baseUrl = $this->context->config()->text(ConfigSchema::APP_BASE_URL);

        return WebAuthn::assertion(
            $found,
            ['clientJson' => $clientJson, 'authData' => $authData, 'signature' => $signature],
            $challenge,
            WebAuthn::origin($baseUrl),
            WebAuthn::rpId($baseUrl),
        );
    }

    /** I modi di trasporto dichiarati dal browser, filtrati sull'elenco della specifica; null se non li dice. */
    private function transportsIn(?string $written): ?string
    {
        if ($written === null || trim($written) === '') {
            return null;
        }

        $kept = [];

        foreach (explode(',', $written) as $word) {
            $word = trim($word);

            if (preg_match('/^[a-z-]{1,20}$/', $word) === 1 && !in_array($word, $kept, true)) {
                $kept[] = $word;
            }
        }

        return $kept === [] ? null : substr(implode(',', $kept), 0, 100);
    }

    /** Il rifiuto di una password sbagliata, o null, con il conteggio del cambio di password. */
    private function refusedPassword(int $identity, string $event, string $form, int $now): ?Response
    {
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note($event, 'Invio durante il blocco.');

            return $this->blocked($wait, $form);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->note($event, 'Password non corrispondente.');
            $this->context->events()->record($event, EventLog::DENIED, $identity);

            $failure = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($failure) ? $this->blocked($failure, $form) : $this->back(Routes::MISMATCH);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return null;
    }

    /** L'identità di chi chiede, controllata anche se la rotta la pretende già. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata delle chiavi raggiunta senza identità.');
        }

        return $identity;
    }

    /** L'identificativo della sessione a cui la sfida si lega. */
    private function currentPrint(): string
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Schermata delle chiavi raggiunta senza una sessione.');
        }

        return (string) $session['id'];
    }

    /** Scrive nel registro tecnico un rifiuto. */
    private function note(string $event, string $detail): void
    {
        $this->context->logger()->write(Logger::WARNING, $event, 'denied', $detail, $this->context->identity());
    }

    /** L'avviso di esito di questa apertura, già reso. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::KEY_ADDED => [Component::TONE_SUCCESS, 'notice.done', 'passkeys.added'],
            Routes::KEY_REMOVED => [Component::TONE_SUCCESS, 'notice.done', 'passkeys.removed'],
            Routes::PASSWORD_OFF => [Component::TONE_SUCCESS, 'notice.done', 'passkeys.password_off'],
            Routes::PASSWORD_ON => [Component::TONE_SUCCESS, 'notice.done', 'passkeys.password_on'],
            Routes::KEY_REFUSED => [Component::TONE_DANGER, 'notice.failed', 'passkeys.key_refused'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'passkeys.mismatch'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'passkeys.gone'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'passkeys.invalid'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'passkeys.full'],
            Routes::KEYS_FEW => [Component::TONE_DANGER, 'notice.failed', 'passkeys.few'],
            Routes::KEY_UNREGISTERED => [Component::TONE_DANGER, 'notice.failed', 'passkeys.refused'],
            Routes::KEY_LAST => [Component::TONE_DANGER, 'notice.failed', 'passkeys.last'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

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

    /** L'indirizzo a cui torna un invio. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::PROFILE_PASSKEYS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il rifiuto per troppi tentativi, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait, string $form): Response
    {
        $notice = Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => Component::TONE_DANGER,
            'title' => $this->context->text('notice.failed'),
            'text' => $this->waitText($wait),
            'countdown' => Countdown::declare($this->context, $wait, $form),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);

        return Response::html(Response::STATUS_TOO_MANY_REQUESTS, $this->page($notice), ['Retry-After' => (string) $wait]);
    }

    /** La schermata: le chiavi, i moduli e l'interruttore della password. */
    private function page(?string $notice, string $name = ''): string
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Schermata delle chiavi costruita senza una sessione.');
        }
        $this->context->streamHead();

        $identity = $this->identity();
        $now = $this->context->now();
        $users = new Users($this->context->database());
        $keys = (new Keys($this->context->database()))->of($identity);
        $disabled = $users->passwordDisabled($identity);
        [$rows, $choices, $known] = $this->keyLists($keys);

        $baseUrl = $this->context->config()->text(ConfigSchema::APP_BASE_URL);
        $challenge = WebAuthn::issue($now, (string) $session['id'], $this->context->key());

        return Response::view(__DIR__ . '/../View/passkeys.php', $this->listVariables($notice, $rows) + [
            'add' => ['nameValue' => $name] + $this->addForm($identity, $users),
            'remove' => $rows === [] ? null : $this->removeForm($choices),
            'password' => $this->passwordSwitch($disabled, count($rows)),
            'passkey' => $this->passkeyForm($challenge, $baseUrl, $known),
            'passwordField' => self::PASSWORD_FIELD,
            'passwordMax' => Password::MAX_LENGTH,
            'backLabel' => $this->context->text('passkeys.back.link'),
            'backPath' => Routes::PROFILE,
            'token' => Csrf::tokenFor((string) $session['id'], $this->context->key()),
            'tokenField' => Csrf::FIELD,
        ]);
    }

    /**
     * Righe della tabella, scelte del modulo di rimozione e chiavi già note al dispositivo.
     *
     * @param list<array{id: int, name: string, credentialId: string, transports: ?string, backedUp: bool, created: string, lastUsed: ?string}> $keys
     * @return array{0: list<array<string, mixed>>, 1: list<array{value: string, label: string}>, 2: list<array{id: string, transports: string}>}
     */
    private function keyLists(array $keys): array
    {
        $rows = [];
        $choices = [];
        $known = [];

        foreach ($keys as $key) {
            $rows[] = [
                'id' => (string) $key['id'],
                'name' => $key['name'],
                'synced' => $key['backedUp'],
                'created' => Formatter::date($key['created']) ?? '',
                'used' => $key['lastUsed'] === null ? null : (Formatter::date($key['lastUsed']) ?? ''),
            ];
            $choices[] = ['value' => (string) $key['id'], 'label' => $key['name']];
            $known[] = ['id' => WebAuthn::encode($key['credentialId']), 'transports' => $key['transports'] ?? ''];
        }

        return [$rows, $choices, $known];
    }

    /**
     * Le variabili della schermata: testi, righe, vuoto e tetto.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private function listVariables(?string $notice, array $rows): array
    {
        return [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('passkeys.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('passkeys.intro'),
            'unsupported' => $this->context->text('passkeys.unsupported'),
            'notice' => $notice,
            'nameInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::INVALID),
            'caption' => $this->context->text('passkeys.caption'),
            'columns' => [
                $this->context->text('passkeys.column.name'),
                $this->context->text('passkeys.column.created'),
                $this->context->text('passkeys.column.used'),
            ],
            'rows' => $rows,
            'syncedLabel' => $this->context->text('passkeys.synced'),
            'neverLabel' => $this->context->text('passkeys.never'),
            'empty' => $rows === [] ? Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('passkeys.empty.title'),
                'text' => $this->context->text('passkeys.empty.text'),
                'action' => ['label' => $this->context->text('passkeys.empty.action'), 'path' => '#passkeys-name'],
            ]) : null,
            'full' => count($rows) >= Keys::MAX_KEYS,
            'fullText' => $this->context->text('passkeys.full'),
        ];
    }

    /**
     * Il modulo che aggiunge una chiave.
     *
     * @return array<string, mixed>
     */
    private function addForm(int $identity, Users $users): array
    {
        return [
            'title' => $this->context->text('passkeys.add.title'),
            'text' => $this->context->text('passkeys.add.text'),
            'nameLabel' => $this->context->text('passkeys.add.name.label'),
            'nameHint' => $this->context->text('passkeys.add.name.hint'),
            'nameField' => self::NAME_FIELD,
            'nameMax' => WebAuthn::NAME_MAX,
            'passwordLabel' => $this->context->text('passkeys.add.password.label'),
            'submit' => $this->context->text('passkeys.add.submit'),
            'working' => $this->context->text('passkeys.add.working'),
            'path' => Routes::PROFILE_PASSKEYS,
            'attestationField' => self::ATTESTATION_FIELD,
            'transportsField' => self::TRANSPORTS_FIELD,
            'handle' => WebAuthn::encode(WebAuthn::handle($identity, $this->context->key())),
            'userName' => $users->emailOf($identity),
            'displayName' => $users->nameOf($identity),
            'algorithms' => implode(',', WebAuthn::ALGORITHMS),
        ];
    }

    /**
     * Il modulo che toglie una chiave.
     *
     * @param list<array{value: string, label: string}> $choices
     * @return array<string, mixed>
     */
    private function removeForm(array $choices): array
    {
        return [
            'title' => $this->context->text('passkeys.remove.title'),
            'text' => $this->context->text('passkeys.remove.text'),
            'label' => $this->context->text('passkeys.remove.label'),
            'choose' => $this->context->text('movements.field.choose'),
            'field' => self::KEY_FIELD,
            'choices' => $choices,
            'passwordLabel' => $this->context->text('passkeys.remove.password.label'),
            'submit' => $this->context->text('passkeys.remove.submit'),
            'path' => Routes::PROFILE_PASSKEYS_REMOVE,
        ];
    }

    /**
     * L'interruttore della password nel suo stato.
     *
     * @return array<string, mixed>
     */
    private function passwordSwitch(bool $disabled, int $count): array
    {
        return [
            'title' => $this->context->text('passkeys.password.title'),
            'disabled' => $disabled,
            'text' => $this->context->text($disabled ? 'passkeys.password.off.text' : 'passkeys.password.on.text'),
            'enough' => $count >= self::KEYS_TO_DISABLE,
            'fewText' => $this->context->text('passkeys.few'),
            'passwordLabel' => $this->context->text('passkeys.password.off.password.label'),
            'offSubmit' => $this->context->text('passkeys.password.off.submit'),
            'offPath' => Routes::PROFILE_PASSWORD_OFF,
            'onSubmit' => $this->context->text('passkeys.password.on.submit'),
            'onPath' => Routes::PROFILE_PASSWORD_ON,
            'working' => $this->context->text('passkeys.password.working'),
        ];
    }

    /**
     * Quello che lo script deve sapere per chiedere una firma al dispositivo.
     *
     * @param list<array{id: string, transports: string}> $known
     * @return array<string, mixed>
     */
    private function passkeyForm(string $challenge, string $baseUrl, array $known): array
    {
        return [
            'challengeField' => self::CHALLENGE_FIELD,
            'challenge' => $challenge,
            'clientField' => self::CLIENT_FIELD,
            'credentialField' => self::CREDENTIAL_FIELD,
            'authenticatorField' => self::AUTHENTICATOR_FIELD,
            'signatureField' => self::SIGNATURE_FIELD,
            'rpId' => WebAuthn::rpId($baseUrl),
            'rpName' => $this->context->text('app.name'),
            'timeout' => (string) WebAuthn::TIMEOUT_MILLISECONDS,
            'known' => json_encode($known, JSON_THROW_ON_ERROR),
        ];
    }
}
