<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\Contexts;
use Wf\Data\EventLog;
use Wf\Data\Memberships;
use Wf\Data\Passkeys;
use Wf\Data\SecondFactor;
use Wf\Data\Tokens;
use Wf\Data\Users;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Destination;
use Wf\Security\Encryption;
use Wf\Security\FormGate;
use Wf\Security\FormTicket;
use Wf\Security\Password;
use Wf\Security\ProofOfWork;
use Wf\Security\PendingSignIn;
use Wf\Security\RateLimit;
use Wf\Security\SingleUse;
use Wf\Security\RecoveryCodes;
use Wf\Security\Session;
use Wf\Security\SessionCookie;
use Wf\Security\SessionStore;
use Wf\Security\Token;
use Wf\Security\Totp;
use Wf\Security\WebAuthn;
use Wf\Security\WebAuthnError;
use Wf\View\Component;

/**
 * Il modulo di accesso, con il secondo passo e le chiavi del dispositivo.
 *
 * Il rifiuto ha lo stesso messaggio per ogni motivo e la differenza resta nel registro. Il successo è una
 * redirezione, così un ricarico non reinvia la password.
 */
final class Login
{
    use KeyChallenge;
    use SecurityNotice;
    use VisitorSubjects;
    use WaitText;

    /** I campi del modulo. */
    public const EMAIL_FIELD = 'email';
    public const PASSWORD_FIELD = 'password';

    /** Il campo del secondo passo, per il codice del telefono e per quello di rientro. */
    public const CODE_FIELD = 'code';

    /** I campi con la firma di una chiave del dispositivo, in base64 per indirizzi, sfida compresa. */
    public const CREDENTIAL_FIELD = 'credential';
    public const CLIENT_FIELD = 'client';
    public const AUTHENTICATOR_FIELD = 'authenticator';
    public const SIGNATURE_FIELD = 'signature';
    public const CHALLENGE_FIELD = 'key_challenge';

    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'signin.blocked.';

    /** Il nome dell'accesso da un dispositivo nuovo nel registro. */
    public const NEW_CONTEXT_EVENT = 'signin.new_device';

    /** I prefissi delle due chiavi che dicono perché l'avviso è partito. */
    private const NEW_CONTEXT_TEXT = 'email.new_device';
    private const IMPOSSIBLE_TEXT = 'email.impossible_travel';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina con il modulo; chi ha già una sessione va dove stava andando. */
    public function form(): Response
    {
        $wanted = $this->destination($this->context->query(Routes::DESTINATION));

        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, $wanted ?? Destination::FALLBACK);
        }

        $outcome = $this->context->query(Routes::OUTCOME);

        return Response::html(Response::STATUS_OK, $this->page($this->noticeFor($outcome), $wanted, self::calm($outcome)));
    }

    /** Se un esito è una notizia e non un rifiuto. */
    private static function calm(?string $outcome): bool
    {
        return in_array($outcome, [
            Routes::RESET_DONE,
            Routes::CLOSED_ACCOUNT,
            Routes::REOPENED,
            Routes::ADDRESS_CHANGED,
            Routes::SESSION_EXPIRED,
            Routes::CLOSED_ELSEWHERE,
            Routes::SIGNED_OUT,
            Routes::JOINED,
        ], true);
    }

    /** L'avviso di questa apertura, se c'è; dipende da come si è arrivati, non dal conto. */
    private function noticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::REFUSED => $this->context->text('signin.refused'),
            Routes::STALE => $this->context->text('signin.stale'),
            Routes::RESET_DONE => $this->context->text('signin.reset_done'),
            Routes::CLOSED_ACCOUNT => $this->context->text('signin.account_closed'),
            Routes::REOPENED => $this->context->text('signin.account_reopened'),
            Routes::REVOKED => $this->context->text('signin.sessions_revoked'),
            Routes::SESSION_EXPIRED => $this->context->text('signin.session_expired'),
            Routes::CLOSED_ELSEWHERE => $this->context->text('signin.closed_elsewhere'),
            Routes::SIGNED_OUT => $this->context->text('signin.signed_out'),
            Routes::ADDRESS_CHANGED => $this->context->text('signin.address_changed'),
            Routes::KEY_REFUSED => $this->context->text('signin.key_refused'),
            Routes::JOINED => $this->context->text('signin.joined'),
            default => null,
        };
    }

    /** La pagina del modulo; la revisione installata sta in un commento dell'HTML. */
    private function page(?string $notice, ?string $destination, bool $calm = false, ?array $countdown = null): string
    {
        $ticket = $this->context->formTicket();

        return Response::view(__DIR__ . '/../View/login.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'revision' => $this->context->release()?->revisionInComment(),
            'title' => $this->context->text('signin.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text('signin.intro'),
            'emailLabel' => $this->context->text('signin.email.label'),
            'passwordLabel' => $this->context->text('signin.password.label'),
            'submitLabel' => $this->context->text('signin.submit'),
            'recoveryLabel' => $this->context->text('signin.recovery.link'),
            'recoveryPath' => Routes::RECOVER,
            'signUpLabel' => $this->context->text('signin.signup.link'),
            'signUpPath' => $this->context->config()->flag(ConfigSchema::APP_OPEN_REGISTRATIONS) ? Routes::SIGN_UP : null,
            'signUpClosed' => $this->context->text('signin.signup.closed'),
            'notice' => $notice,
            'calm' => $calm,
            'countdown' => $countdown,
            'invalid' => $notice !== null && $notice === $this->context->text('signin.refused'),
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'emailField' => self::EMAIL_FIELD,
            'emailValue' => trim($this->context->form(self::EMAIL_FIELD) ?? ''),
            'passwordField' => self::PASSWORD_FIELD,
            'destinationField' => Routes::DESTINATION,
            'destination' => $destination,
            'challengeField' => ProofOfWork::CHALLENGE_FIELD,
            'solutionField' => ProofOfWork::SOLUTION_FIELD,
            'challenge' => $this->puzzle(),
            'decoyId' => 'signin-website',
            'decoyLabel' => $this->context->text('signin.decoy.label'),
            'decoyField' => FormGate::DECOY_FIELD,
            'stampField' => FormGate::STAMP_FIELD,
            'stamp' => FormGate::stamp($this->context->now(), $this->context->key()),
            'passkey' => $this->passkeyForm($ticket),
        ]);
    }

    /**
     * I dati che la pagina dà allo script per chiedere una chiave al dispositivo, senza elenco di chiavi.
     *
     * @return array<string, string>
     */
    private function passkeyForm(string $ticket): array
    {
        return [
            'path' => Routes::SIGN_IN_PASSKEY,
            'label' => $this->context->text('signin.key.submit'),
            'hint' => $this->context->text('signin.key.hint'),
            'challengeField' => self::CHALLENGE_FIELD,
            'challenge' => WebAuthn::issue($this->context->now(), FormTicket::fingerprint($ticket), $this->context->key()),
            'credentialField' => self::CREDENTIAL_FIELD,
            'clientField' => self::CLIENT_FIELD,
            'authenticatorField' => self::AUTHENTICATOR_FIELD,
            'signatureField' => self::SIGNATURE_FIELD,
            'rpId' => WebAuthn::rpId($this->context->config()->text(ConfigSchema::APP_BASE_URL)),
            'timeout' => (string) WebAuthn::TIMEOUT_MILLISECONDS,
        ];
    }

    /** L'ingresso con una chiave del dispositivo, contato sulla sola origine. */
    public function passkey(): Response
    {
        $wanted = $this->destination($this->context->form(Routes::DESTINATION));

        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, $wanted ?? Destination::FALLBACK);
        }

        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];
        $wait = $limit->wait(RateLimit::SIGN_IN, $subjects, $now);

        if ($wait > 0) {
            return $this->refuseWait($wait, $wanted);
        }

        $keys = new Passkeys($this->context->database());
        $found = null;

        try {
            $credentialId = WebAuthn::decode($this->context->form(self::CREDENTIAL_FIELD) ?? '');
            $found = $credentialId === null || $credentialId === '' ? null : $keys->find($credentialId);

            if ($found === null) {
                throw new WebAuthnError('Chiave che nessun conto conosce.');
            }

            $entry = $this->assertionOf($found, $now);
        } catch (WebAuthnError $refusal) {
            $this->keyRefused($refusal, $found);

            return $this->refuseAttempt($limit->fail(RateLimit::SIGN_IN, $subjects, $now), $wanted, Routes::KEY_REFUSED);
        }

        $keys->used($found['id'], $entry['signCount'], $now);
        $limit->clear(RateLimit::SIGN_IN, $subjects, $found['user']);
        $this->keyEntered($found, $entry['verified']);

        return $entry['verified']
            ? $this->enter($found['user'], $wanted ?? Destination::FALLBACK)
            : $this->step($found['user'], $wanted);
    }

    /**
     * Il rifiuto di un ingresso con una chiave: la ragione resta nel registro.
     *
     * @param array{id: int, user: int, publicKey: string, algorithm: int, signCount: int, active: bool, verified: bool}|null $found
     */
    private function keyRefused(WebAuthnError $refusal, ?array $found): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            Passkeys::SIGN_IN_EVENT,
            'denied',
            'Ingresso con una chiave rifiutato: ' . $refusal->getMessage(),
            $found['user'] ?? null,
        );
        $this->context->events()->record(
            $refusal->getCode() === WebAuthnError::CLONE ? Passkeys::CLONE_EVENT : Passkeys::SIGN_IN_EVENT,
            EventLog::DENIED,
            $found['user'] ?? null,
            $found['id'] ?? null,
        );
    }

    /**
     * L'ingresso con una chiave riuscito.
     *
     * @param array{id: int, user: int, publicKey: string, algorithm: int, signCount: int, active: bool, verified: bool} $found
     */
    private function keyEntered(array $found, bool $verified): void
    {
        $this->context->events()->record(Passkeys::SIGN_IN_EVENT, EventLog::SUCCESS, $found['user'], $found['id']);
        $this->context->logger()->write(
            Logger::INFO,
            Passkeys::SIGN_IN_EVENT,
            'success',
            'Ingresso con una chiave del dispositivo' . ($verified ? ', persona verificata dal dispositivo.' : ', senza verifica della persona.'),
            $found['user'],
        );
    }

    /**
     * La firma del browser, verificata contro la chiave conservata.
     *
     * @param array{id: int, user: int, publicKey: string, algorithm: int, signCount: int, active: bool, verified: bool} $found
     * @return array{signCount: int, verified: bool}
     * @throws WebAuthnError con la ragione, per il registro
     */
    private function assertionOf(array $found, int $now): array
    {
        $challenge = $this->challengeFor(FormTicket::fingerprint($this->context->formTicket()), $now);
        $clientJson = WebAuthn::decode($this->context->form(self::CLIENT_FIELD) ?? '');
        $authData = WebAuthn::decode($this->context->form(self::AUTHENTICATOR_FIELD) ?? '');
        $signature = WebAuthn::decode($this->context->form(self::SIGNATURE_FIELD) ?? '');

        if ($clientJson === null || $authData === null || $signature === null) {
            throw new WebAuthnError('Risposta del browser scritta in una forma che non si legge.');
        }

        $baseUrl = $this->context->config()->text(ConfigSchema::APP_BASE_URL);
        $entry = WebAuthn::assertion(
            $found,
            ['clientJson' => $clientJson, 'authData' => $authData, 'signature' => $signature],
            $challenge,
            WebAuthn::origin($baseUrl),
            WebAuthn::rpId($baseUrl),
        );

        if (!$found['active'] || !$found['verified']) {
            throw new WebAuthnError('Firma buona di un conto chiuso o mai confermato.');
        }

        return $entry;
    }

    /** L'invio del modulo; la prova di provenienza è già verificata. */
    public function submit(): Response
    {
        $wanted = $this->destination($this->context->form(Routes::DESTINATION));

        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, $wanted ?? Destination::FALLBACK);
        }

        [$origin, $identity] = $this->attemptSubjects();
        $limit = $this->context->rateLimit();
        $now = $this->context->now();
        $refused = $this->earlyRefusal($limit, $origin, $now, $wanted);

        if ($refused !== null) {
            return $refused;
        }

        $verdict = $this->authentication()->attempt(
            $this->context->form(self::EMAIL_FIELD) ?? '',
            $this->context->form(self::PASSWORD_FIELD) ?? '',
        );

        $this->context->logger()->write(
            $verdict['outcome'] === Authentication::GRANTED ? Logger::INFO : Logger::WARNING,
            Authentication::EVENT,
            $verdict['outcome'] === Authentication::GRANTED ? 'success' : 'denied',
            'Tentativo di accesso: ' . ($verdict['reason'] === '' ? 'riuscito' : $verdict['reason']) . '.',
            $verdict['user'],
        );

        if ($verdict['outcome'] !== Authentication::GRANTED) {
            $limit->fail(RateLimit::SIGN_IN_IDENTITY, $identity, $now);

            return $this->refuseAttempt($limit->fail(RateLimit::SIGN_IN, $origin, $now), $wanted);
        }

        $limit->clear(RateLimit::SIGN_IN, $origin, (int) $verdict['user']);
        $limit->clear(RateLimit::SIGN_IN_IDENTITY, $identity, (int) $verdict['user']);

        return $this->step((int) $verdict['user'], $wanted);
    }

    /**
     * I controlli prima della derivazione della password: la risposta del primo che rifiuta, oppure null.
     *
     * @param array<string, string> $origin il secchiello dell'origine, il solo che può bloccare
     */
    private function earlyRefusal(RateLimit $limit, array $origin, int $now, ?string $wanted): ?Response
    {
        $wait = $limit->wait(RateLimit::SIGN_IN, $origin, $now);

        if ($wait > 0) {
            return $this->refuseWait($wait, $wanted);
        }

        $owed = $this->owed($now, $wanted);

        if ($owed !== null) {
            return $owed;
        }

        $screened = $this->screen($now, $limit, $origin, $wanted);

        if ($screened !== null) {
            return $screened;
        }

        return null;
    }

    /**
     * Le due trappole del modulo: una risposta se fermano l'invio, null se no.
     *
     * @param array<string, string> $subjects i soggetti a cui il conteggio è intestato
     */
    private function screen(int $now, RateLimit $limit, array $subjects, ?string $destination): ?Response
    {
        $gate = FormGate::verdict($this->context->submission(), $now, $this->context->key());

        if ($gate === FormGate::DECOY_FILLED) {
            $this->context->logger()->write(
                Logger::WARNING,
                Authentication::EVENT,
                'denied',
                'Campo esca compilato nel modulo di accesso.',
            );

            return $this->refuseAttempt($limit->fail(RateLimit::SIGN_IN, $subjects, $now), $destination);
        }

        if (FormGate::refuses($gate)) {
            $this->context->logger()->write(
                Logger::WARNING,
                Authentication::EVENT,
                'denied',
                'Accesso senza un marcatore temporale utilizzabile.',
            );

            return Response::redirect(Response::STATUS_SEE_OTHER, $this->refusal($destination, Routes::STALE));
        }

        if (FormGate::suspects($gate)) {
            $this->context->logger()->write(
                Logger::WARNING,
                Authentication::EVENT,
                FormGate::SUSPECT_OUTCOME,
                'Accesso partito prima che il modulo si potesse leggere: conta doppio nel conteggio dei tentativi.',
            );

            $spent = $limit->fail(RateLimit::SIGN_IN, $subjects, $now);

            if (RateLimit::isBlock($spent)) {
                return $this->refuseAttempt($spent, $destination);
            }
        }

        return null;
    }

    /** La sfida di questa pagina, emessa sempre, anche a difficoltà zero. */
    private function puzzle(): string
    {
        $now = $this->context->now();

        return ProofOfWork::newChallenge(
            ProofOfWork::bitsFor($this->weighingFailures($now)),
            $now,
            $this->context->originPrint(),
            $this->context->key(),
        );
    }

    /**
     * I soggetti di un tentativo: l'origine, la sola che può bloccare, e l'indirizzo scritto, che alza solo il lavoro.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function attemptSubjects(): array
    {
        $subjects = $this->subjects($this->context->form(self::EMAIL_FIELD) ?? '');
        $origin = [RateLimit::ORIGIN => $subjects[RateLimit::ORIGIN]];

        return [$origin, array_diff_key($subjects, $origin)];
    }

    /** I fallimenti che decidono il lavoro da fare: il conteggio più alto fra l'origine e l'indirizzo scritto. */
    private function weighingFailures(int $now): int
    {
        [$origin, $identity] = $this->attemptSubjects();
        $limit = $this->context->rateLimit();

        return max(
            $limit->failures(RateLimit::SIGN_IN, $origin, $now),
            $limit->failures(RateLimit::SIGN_IN_IDENTITY, $identity, $now),
        );
    }

    /** Il rifiuto quando l'invio non porta il lavoro dovuto, oppure null. */
    private function owed(int $now, ?string $destination): ?Response
    {
        $failures = $this->weighingFailures($now);
        $origin = $this->context->originPrint();
        $required = ProofOfWork::bitsFor($failures);

        if ($required === 0) {
            return null;
        }

        $receipts = new SingleUse($this->context->counters());
        $proof = (string) $this->context->form(ProofOfWork::CHALLENGE_FIELD) . "\0" . (string) $this->context->form(FormGate::STAMP_FIELD);

        if ($receipts->spent(Routes::SIGN_IN, $proof, [], $now)) {
            return $this->slow(ProofOfWork::waitFor($failures), $destination);
        }

        if (
            ProofOfWork::solved(
                [
                    'challenge' => $this->context->form(ProofOfWork::CHALLENGE_FIELD),
                    'solution' => $this->context->form(ProofOfWork::SOLUTION_FIELD),
                ],
                $required,
                $now,
                $origin,
                $this->context->key(),
            )
        ) {
            $receipts->record(Routes::SIGN_IN, $proof, [], $now);

            return null;
        }

        $waited = FormGate::age($this->context->form(FormGate::STAMP_FIELD), $now, $this->context->key()) ?? 0;
        $left = ProofOfWork::waitFor($failures) - $waited;

        if ($left <= 0) {
            $receipts->record(Routes::SIGN_IN, $proof, [], $now);

            return null;
        }

        $this->context->logger()->write(
            Logger::WARNING,
            Authentication::EVENT,
            'denied',
            'Accesso senza il lavoro chiesto e prima dell\'attesa che lo sostituisce.',
        );

        return $this->slow($left, $destination);
    }

    /** L'invito ad aspettare, per chi non può svolgere il calcolo. */
    private function slow(int $wait, ?string $destination): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->context->text('signin.slow'), $destination),
            $this->retryAfter($wait),
        );
    }

    /** Dopo la password: l'ingresso, oppure l'attesa del codice. La sessione non nasce prima del codice. */
    private function step(int $userId, ?string $destination): Response
    {
        $state = (new SecondFactor($this->context->database()))->stateOf($userId);

        if ($state === null || !$state['armed']) {
            return $this->enter($userId, $destination ?? Destination::FALLBACK);
        }

        return $this->await($userId, $destination);
    }

    /** Mette l'accesso in attesa del codice, revocando l'attesa precedente. */
    private function await(int $userId, ?string $destination): Response
    {
        $now = $this->context->now();
        $ticket = PendingSignIn::newTicket();
        $tokens = new Tokens($this->context->database());

        $tokens->revoke($userId, PendingSignIn::TYPE);
        $tokens->issue(
            $userId,
            PendingSignIn::TYPE,
            PendingSignIn::fingerprint($ticket),
            $now + PendingSignIn::LIFETIME_SECONDS,
        );

        Response::cookie(
            PendingSignIn::NAME,
            $ticket,
            PendingSignIn::options($now + PendingSignIn::LIFETIME_SECONDS),
        );

        $this->context->logger()->write(
            Logger::INFO,
            SecondFactor::VERIFY_EVENT,
            'pending',
            'Password riconosciuta, accesso in attesa del secondo fattore.',
            $userId,
        );

        return Response::redirect(Response::STATUS_SEE_OTHER, $this->codePath($destination));
    }

    /** La pagina del secondo passo; senza un'attesa valida si torna all'accesso. */
    public function challenge(): Response
    {
        $wanted = $this->destination($this->context->query(Routes::DESTINATION));

        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, $wanted ?? Destination::FALLBACK);
        }

        if ($this->awaiting() === null) {
            return $this->restart();
        }

        return Response::html(Response::STATUS_OK, $this->codePage(
            $this->codeNoticeFor($this->context->query(Routes::OUTCOME)),
            $wanted,
            $this->context->query(Routes::CODE_METHOD) === Routes::CODE_RECOVERY,
        ));
    }

    /** L'invio del secondo passo: prima il codice, poi l'attesa, consumata con una scrittura sola. */
    public function verify(): Response
    {
        $wanted = $this->destination($this->context->form(Routes::DESTINATION));
        $recovery = $this->context->form(Routes::CODE_METHOD) === Routes::CODE_RECOVERY;

        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, $wanted ?? Destination::FALLBACK);
        }

        $ticket = PendingSignIn::presented($this->context->cookies());
        $userId = $this->awaiting();

        if ($ticket === null || $userId === null) {
            return $this->restart();
        }

        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->codeSubjects($userId);
        $wait = $limit->wait(RateLimit::SECOND_FACTOR, $subjects, $now);

        if ($wait > 0) {
            $this->context->logger()->write(
                Logger::WARNING,
                RateLimit::DENY_EVENT,
                'denied',
                'Secondo fattore presentato durante il blocco.',
                $userId,
            );

            return $this->codeBlocked($wait, $wanted, $recovery);
        }

        if (!$this->accepted($userId, $this->context->form(self::CODE_FIELD) ?? '', $now)) {
            $failure = $limit->fail(RateLimit::SECOND_FACTOR, $subjects, $now);

            if (!RateLimit::isBlock($failure)) {
                return Response::redirect(Response::STATUS_SEE_OTHER, $this->codePath($wanted, Routes::CODE_MISMATCH, $recovery));
            }

            // Chi sbaglia i codici fino al blocco conosce già la password: il titolare deve saperlo.
            $this->announce($userId, 'email.codes_refused');

            return $this->codeBlocked($failure, $wanted, $recovery);
        }

        $limit->clear(RateLimit::SECOND_FACTOR, $subjects, $userId);

        return $this->completed($ticket, $userId, $now, $wanted);
    }

    /** La fine del secondo passo: consuma l'attesa e apre la sessione. */
    private function completed(string $ticket, int $userId, int $now, ?string $wanted): Response
    {
        if ((new Tokens($this->context->database()))->claim(
            PendingSignIn::fingerprint($ticket),
            PendingSignIn::TYPE,
            $now,
        ) === null) {
            return $this->restart();
        }

        Response::cookie(PendingSignIn::NAME, '', PendingSignIn::clearingOptions($now));

        return $this->enter($userId, $wanted ?? Destination::FALLBACK);
    }

    /** Se il valore apre il conto: codice del telefono oppure codice di rientro. */
    private function accepted(int $userId, string $presented, int $now): bool
    {
        $factor = new SecondFactor($this->context->database());
        $state = $factor->stateOf($userId);

        if ($state === null || !$state['armed'] || $state['secret'] === null) {
            return false;
        }

        $code = Totp::presented($presented);

        if ($code !== null) {
            $secret = $this->context->encryption()->reveal($state['secret'], Encryption::SECOND_FACTOR);
            $step = $secret === null ? null : Totp::match($secret, $code, $now, $state['lastStep']);
            $granted = $step !== null && $factor->spendStep($userId, $step);

            $this->context->events()->record(
                SecondFactor::VERIFY_EVENT,
                $granted ? EventLog::SUCCESS : EventLog::DENIED,
                $userId,
            );

            return $granted;
        }

        $recovery = RecoveryCodes::presented($presented);

        if ($recovery !== null) {
            return $this->context->atomically(function () use ($factor, $userId, $recovery, $now): bool {
                $granted = $factor->spendRecovery($userId, RecoveryCodes::fingerprint($recovery), $now);

                $this->context->events()->record(
                    SecondFactor::RECOVERY_EVENT,
                    $granted ? EventLog::SUCCESS : EventLog::DENIED,
                    $userId,
                );

                if ($granted) {
                    $this->warnIfFew($userId, $factor->remaining($userId));
                }

                return $granted;
            });
        }

        $this->context->events()->record(SecondFactor::VERIFY_EVENT, EventLog::DENIED, $userId);

        return false;
    }

    /** Avvisa che i codici di rientro stanno finendo; l'esito non cambia l'accesso. */
    private function warnIfFew(int $userId, int $remaining): void
    {
        if (!RecoveryCodes::runningLow($remaining)) {
            return;
        }

        $users = new Users($this->context->database());
        $email = $users->emailOf($userId);

        if ($email === '') {
            return;
        }

        $values = [
            'name' => $users->nameOf($userId),
            'product' => $this->context->text('app.name'),
        ];

        $this->context->queueMail(
            $email,
            $this->context->text('email.recovery_low.subject'),
            $remaining === 0
                ? $this->context->text('email.recovery_low.body.none', $values)
                : $this->context->plural('email.recovery_low.body', $remaining, $values),
            MailKind::Notice,
        );
    }

    /** Di chi è l'attesa in corso, oppure null. */
    private function awaiting(): ?int
    {
        $ticket = PendingSignIn::presented($this->context->cookies());

        if ($ticket === null) {
            return null;
        }

        return (new Tokens($this->context->database()))->holderOf(
            PendingSignIn::fingerprint($ticket),
            PendingSignIn::TYPE,
            $this->context->now(),
        );
    }

    /** Torna al modulo di accesso e toglie dal browser il valore dell'attesa. */
    private function restart(): Response
    {
        Response::cookie(PendingSignIn::NAME, '', PendingSignIn::clearingOptions($this->context->now()));

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SIGN_IN);
    }

    /**
     * I soggetti dei tentativi del secondo passo.
     *
     * @return array<string, string>
     */
    private function codeSubjects(int $userId): array
    {
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];
        $email = (new Users($this->context->database()))->emailOf($userId);

        if ($email !== '') {
            $subjects[RateLimit::IDENTITY] = $this->context->identityPrint($email);
        }

        return $subjects;
    }

    /** L'indirizzo del secondo passo, nella forma del codice che si stava usando. */
    private function codePath(?string $destination, ?string $outcome = null, bool $recovery = false): string
    {
        $parameters = [];

        if ($outcome !== null) {
            $parameters[Routes::OUTCOME] = $outcome;
        }

        if ($destination !== null) {
            $parameters[Routes::DESTINATION] = $destination;
        }

        if ($recovery) {
            $parameters[Routes::CODE_METHOD] = Routes::CODE_RECOVERY;
        }

        return $parameters === []
            ? Routes::SECOND_FACTOR
            : Routes::SECOND_FACTOR . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    /** L'avviso di questa apertura del secondo passo; i due esiti hanno lo stesso testo. */
    private function codeNoticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::CODE_MISMATCH, Routes::REFUSED => $this->context->text('code.refused'),
            default => null,
        };
    }

    /** Il rifiuto per troppi tentativi sul secondo passo, con codice e intestazione dell'attesa. */
    private function codeBlocked(int $wait, ?string $destination, bool $recovery = false): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->codePage($this->waitText($wait), $destination, $recovery, $this->countdown($wait, Routes::SECOND_FACTOR)),
            $this->retryAfter($wait),
        );
    }

    /** La pagina del secondo passo, nella forma del codice del telefono o di quello di rientro. */
    private function codePage(?string $notice, ?string $destination, bool $recovery = false, ?array $countdown = null): string
    {
        $ticket = $this->context->formTicket();
        $switchTo = $recovery ? [] : [Routes::CODE_METHOD => Routes::CODE_RECOVERY];

        if ($destination !== null) {
            $switchTo[Routes::DESTINATION] = $destination;
        }

        $refused = $notice !== null && $notice === $this->context->text('code.refused');

        return Response::view(__DIR__ . '/../View/code.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text($recovery ? 'code.recovery.title' : 'code.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text($recovery ? 'code.recovery.intro' : 'code.intro'),
            'recovery' => $recovery,
            'passcode' => $this->context->passcodeField(
                [
                    'id' => 'code-value',
                    'name' => self::CODE_FIELD,
                    'labelKey' => 'code.label',
                    'hintKey' => 'code.hint',
                ],
                true,
                $notice === null ? null : 'code-notice',
            ) + ['invalid' => $refused],
            'recoveryLabel' => $this->context->text('code.recovery.label'),
            'recoveryHint' => $this->context->text('code.recovery.hint'),
            'switchLabel' => $this->context->text($recovery ? 'code.phone.link' : 'code.recovery.link'),
            'switchPath' => $switchTo === []
                ? Routes::SECOND_FACTOR
                : Routes::SECOND_FACTOR . '?' . http_build_query($switchTo, '', '&', PHP_QUERY_RFC3986),
            'submitLabel' => $this->context->text('code.submit'),
            'backLabel' => $this->context->text('code.back.link'),
            'backPath' => Routes::SIGN_IN,
            'actionPath' => Routes::SECOND_FACTOR,
            'notice' => $notice,
            'countdown' => $countdown,
            'invalid' => $refused,
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'codeField' => self::CODE_FIELD,
            'destinationField' => Routes::DESTINATION,
            'destination' => $destination,
            'methodField' => Routes::CODE_METHOD,
            'methodRecovery' => Routes::CODE_RECOVERY,
            'recoveryLength' => RecoveryCodes::WRITTEN_LENGTH,
            'recoveryWidth' => Component::fieldWidth(RecoveryCodes::WRITTEN_LENGTH),
            'username' => $this->pendingAddress(),
        ]);
    }

    /** L'indirizzo di chi è a metà dell'accesso, per il gestore di password; null se nessun accesso è in corso. */
    private function pendingAddress(): ?string
    {
        $userId = $this->awaiting();

        return $userId === null ? null : (new Users($this->context->database()))->emailOf($userId);
    }

    /** La risposta a un tentativo fallito: il rifiuto, oppure il blocco appena nato. */
    private function refuseAttempt(int $wait, ?string $destination, string $outcome = Routes::REFUSED): Response
    {
        return RateLimit::isBlock($wait)
            ? Response::html(Response::STATUS_TOO_MANY_REQUESTS, $this->page($this->waitText($wait), $destination, false, $this->countdown($wait)), $this->retryAfter($wait))
            : Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor($outcome), $destination));
    }

    /** Il rifiuto di un invio durante l'attesa, con quanto manca. */
    private function refuseWait(int $wait, ?string $destination): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            RateLimit::DENY_EVENT,
            'denied',
            'Tentativo di accesso durante il blocco.',
        );

        return Response::html(Response::STATUS_TOO_MANY_REQUESTS, $this->page($this->waitText($wait), $destination, false, $this->countdown($wait)), $this->retryAfter($wait));
    }

    /**
     * L'intestazione che dice fra quanti secondi riprovare.
     *
     * @return array<string, string>
     */
    private function retryAfter(int $wait): array
    {
        return ['Retry-After' => (string) $wait];
    }

    /**
     * L'attesa che la pagina fa scorrere prima di riaprire il comando fermato.
     *
     * @return array<string, string>
     */
    private function countdown(int $wait, string $form = Routes::SIGN_IN): array
    {
        return Countdown::declare($this->context, $wait, $form);
    }

    /** L'ingresso: sessione nuova, cookie e tagliando del modulo tolto. */
    private function enter(int $userId, string $target): Response
    {
        $membership = Memberships::lookup($this->context->database(), $userId, $this->context->now());

        if ($membership === null) {
            $this->context->logger()->write(
                Logger::WARNING,
                Authentication::EVENT,
                'denied',
                'Password riconosciuta, nessuno spazio a cui entrare.',
                $userId,
            );

            return Response::html(Response::STATUS_FORBIDDEN, $this->page($this->context->text('signin.no_space'), null));
        }

        $now = $this->context->now();
        $agent = $this->context->userAgentPrint();
        $identifier = $this->context->sessions()->create(
            $userId,
            $agent,
            $this->context->device(),
            $now,
            $this->sessionLimit($userId),
        );

        $this->announceIfUnusual($userId, $membership->role, $agent, $now);

        Response::cookie(
            SessionCookie::NAME,
            $identifier,
            SessionCookie::options(SessionCookie::expiry(
                $now + Session::ABSOLUTE_SECONDS,
                $now + Session::IDLE_SECONDS,
            )),
        );

        Response::cookie(FormTicket::NAME, '', FormTicket::options($now - 1));

        return Response::redirect(Response::STATUS_SEE_OTHER, $target);
    }

    /** Avvisa di un accesso da un dispositivo mai visto, con un collegamento che chiude ogni sessione. */
    private function announceIfUnusual(int $userId, string $role, ?string $agentPrint, int $now): void
    {
        $database = $this->context->database();
        $contexts = new Contexts($database, $userId, $role);

        $unseen = $contexts->remember($agentPrint, $now);

        $travelled = !$unseen && Authentication::impossibleTravel(
            $this->context->events()->previousSuccess(SessionStore::CREATE_EVENT, $userId),
            $this->context->originPrint(),
        );

        if (!$unseen && !$travelled) {
            return;
        }

        $users = new Users($database);
        $email = $users->emailOf($userId);

        if ($email === '') {
            return;
        }

        $this->announceEntry($userId, $travelled, $now);
    }

    /** L'avviso di un ingresso insolito, con il collegamento che chiude tutto, l'azione e il messaggio nella stessa transazione. */
    private function announceEntry(int $userId, bool $travelled, int $now): void
    {
        $token = Token::newToken();

        $this->context->atomically(function () use ($userId, $token, $now, $travelled): void {
            (new Tokens($this->context->database()))->issue(
                $userId,
                Token::SESSION_REVOKE,
                Token::fingerprint($token),
                $now + Token::SESSION_REVOKE_SECONDS,
            );

            $this->context->events()->record(
                $travelled ? Authentication::IMPOSSIBLE_EVENT : self::NEW_CONTEXT_EVENT,
                EventLog::SUCCESS,
                $userId,
            );

            $this->announce($userId, $travelled ? self::IMPOSSIBLE_TEXT : self::NEW_CONTEXT_TEXT, [
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::REVOKE . '/' . $token,
            ]);
        });
    }

    /** Quante sessioni questa persona tiene aperte insieme. */
    private function sessionLimit(int $userId): int
    {
        return (new Users($this->context->database()))->sessionLimitOf($userId);
    }

    /** Chi confronta indirizzo e password, con il costo della derivazione scritto nella configurazione. */
    private function authentication(): Authentication
    {
        $config = $this->context->config();

        return new Authentication(
            $this->context->database(),
            $this->context->events(),
            $config->text(ConfigSchema::SECURITY_DECOY_PASSWORD_HASH),
            Password::cost(
                $config->number(ConfigSchema::SECURITY_ARGON2_MEMORY_KIB),
                $config->number(ConfigSchema::SECURITY_ARGON2_ITERATIONS),
                $config->number(ConfigSchema::SECURITY_ARGON2_PARALLELISM),
            ),
            $this->context->pepper(),
        );
    }

    /** La pagina chiesta prima dell'accesso, se l'applicazione la serve; un valore non ammesso si registra. */
    private function destination(?string $requested): ?string
    {
        if ($requested === null || $requested === '') {
            return null;
        }

        $allowed = Destination::internal($requested, $this->context->routes());

        if ($allowed === null) {
            $this->context->logger()->write(
                Logger::WARNING,
                'destination.check',
                'denied',
                'Destinazione fuori dai percorsi serviti.',
            );
        }

        return $allowed;
    }

    /** L'indirizzo di ritorno di un invio rifiutato. */
    private function refusal(?string $destination, string $outcome = Routes::REFUSED): string
    {
        $target = Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . $outcome;

        return $destination === null
            ? $target
            : $target . '&' . Routes::DESTINATION . '=' . rawurlencode($destination);
    }
}
