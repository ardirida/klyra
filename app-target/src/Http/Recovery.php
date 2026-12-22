<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Queue;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\PasswordReset;
use Wf\Data\Tokens;
use Wf\Data\Users;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Destination;
use Wf\Security\FormGate;
use Wf\Security\FormTicket;
use Wf\Security\MailDomain;
use Wf\Security\Password;
use Wf\Security\ProofOfWork;
use Wf\Security\RateLimit;
use Wf\Security\SingleUse;
use Wf\Domain\SafeText;
use Wf\Security\Token;

/**
 * Il recupero della password: chiedere l'indirizzo, scegliere la password nuova.
 *
 * La risposta al primo passo è sempre la stessa, nel testo e nel tempo, che il conto esista o no.
 */
final class Recovery
{
    use WaitText;
    use PasswordCost;
    use MailPost;

    /** Il genere dei messaggi di questo modulo. */
    private const MAIL_KIND = MailKind::Recovery;

    public const EMAIL_FIELD = 'email';
    public const PASSWORD_FIELD = 'password';

    /** I nomi dei due passi nel registro su file. */
    private const REQUEST_EVENT = 'recovery.request';
    private const RESET_EVENT = 'recovery.reset';

    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'recovery.blocked.';

    /** Riceve il contesto della richiesta: da lì vengono configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Il modulo che chiede l'indirizzo, o la pagina che dice di aspettare la email. */
    public function form(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $outcome = $this->context->query(Routes::OUTCOME);

        if ($outcome === Routes::SENT) {
            return Response::html(Response::STATUS_OK, MessagePage::render(
                $this->context,
                'recovery.sent',
                Routes::SIGN_IN,
                'recovery.sent.link',
            ));
        }

        return Response::html(Response::STATUS_OK, $this->askPage($this->noticeFor($outcome)));
    }

    /** L'invio del modulo che chiede l'indirizzo. */
    public function request(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $now = $this->context->now();
        $limit = $this->context->rateLimit();

        // Si conta chi chiede e non la casella, che un estraneo potrebbe bloccare: quanti messaggi riceve lo limita la coda.
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];
        $wait = $limit->wait(RateLimit::RECOVERY, $subjects, $now);

        if ($wait > 0) {
            $this->note(self::REQUEST_EVENT, 'Richiesta di recupero durante il blocco.');

            return $this->blocked($wait);
        }

        $owed = $this->owed($limit, $now);

        if ($owed !== null) {
            return $owed;
        }

        $spent = $limit->fail(RateLimit::RECOVERY, $subjects, $now);

        if (RateLimit::isBlock($spent)) {
            return $this->blocked($spent);
        }

        return $this->screen($now, $limit, $subjects);
    }

    /** La sfida della pagina, emessa sempre, anche a difficoltà zero. */
    private function challenge(): string
    {
        $now = $this->context->now();
        $origin = $this->context->originPrint();
        $failures = $this->context->rateLimit()
            ->failures(RateLimit::RECOVERY, [RateLimit::ORIGIN => $origin], $now);

        return ProofOfWork::newChallenge(ProofOfWork::bitsFor($failures), $now, $origin, $this->context->key());
    }

    /** Il rifiuto quando l'invio non porta il lavoro dovuto, o null. Conta solo l'origine. */
    private function owed(RateLimit $limit, int $now): ?Response
    {
        $origin = $this->context->originPrint();
        $failures = $limit->failures(RateLimit::RECOVERY, [RateLimit::ORIGIN => $origin], $now);
        $required = ProofOfWork::bitsFor($failures);

        if ($required === 0) {
            return null;
        }

        $receipts = new SingleUse($this->context->counters());
        $proof = (string) $this->context->form(ProofOfWork::CHALLENGE_FIELD) . "\0" . (string) $this->context->form(FormGate::STAMP_FIELD);

        if ($receipts->spent(Routes::RECOVER, $proof, [], $now)) {
            return $this->slow(ProofOfWork::waitFor($failures));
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
            $receipts->record(Routes::RECOVER, $proof, [], $now);

            return null;
        }

        $waited = FormGate::age($this->context->form(FormGate::STAMP_FIELD), $now, $this->context->key()) ?? 0;
        $left = ProofOfWork::waitFor($failures) - $waited;

        if ($left <= 0) {
            $receipts->record(Routes::RECOVER, $proof, [], $now);

            return null;
        }

        $this->note(self::REQUEST_EVENT, 'Invio senza il lavoro chiesto e prima dell\'attesa che lo sostituisce.');

        return $this->slow($left);
    }

    /** L'invito ad aspettare per chi non può svolgere il calcolo. */
    private function slow(int $wait): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->askPage($this->context->text('recovery.slow')),
            ['Retry-After' => (string) $wait],
        );
    }

    /**
     * I controlli invisibili, poi il campo dell'indirizzo.
     *
     * @param array<string, string> $subjects
     */
    private function screen(int $now, RateLimit $limit, array $subjects): Response
    {
        $verdict = FormGate::verdict($this->context->submission(), $now, $this->context->key());

        if ($verdict === FormGate::DECOY_FILLED) {
            $this->note(self::REQUEST_EVENT, 'Campo esca compilato.');

            return $this->backToForm(Routes::SENT);
        }

        if (FormGate::refuses($verdict)) {
            $this->note(self::REQUEST_EVENT, 'Invio senza un marcatore temporale utilizzabile.');

            return $this->backToForm(Routes::STALE);
        }

        if (FormGate::suspects($verdict)) {
            $this->note(
                self::REQUEST_EVENT,
                'Invio partito prima che il modulo si potesse leggere: conta doppio nel conteggio dei tentativi.',
                FormGate::SUSPECT_OUTCOME,
            );

            $spent = $limit->fail(RateLimit::RECOVERY, $subjects, $now);

            if (RateLimit::isBlock($spent)) {
                return $this->blocked($spent);
            }
        }

        return $this->addressed($now);
    }

    /** Il campo dell'indirizzo: forma e dominio che riceve posta, poi l'offerta del collegamento. */
    private function addressed(int $now): Response
    {
        $presented = $this->context->form(self::EMAIL_FIELD) ?? '';
        $email = Authentication::email($presented);

        if ($email === null || !SafeText::isClean($email)) {
            $this->note(self::REQUEST_EVENT, 'Indirizzo non utilizzabile.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->askPage($this->noticeFor(Routes::INVALID)));
        }

        if (MailDomain::unreachable($email, $this->context->mailDomains())) {
            $this->note(self::REQUEST_EVENT, 'Indirizzo con un dominio che non riceve posta.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->askPage($this->noticeFor(Routes::UNREACHABLE)));
        }

        return $this->offerLink($email, $now);
    }

    /** L'emissione del collegamento: i due rami costano lo stesso e rispondono uguale. */
    private function offerLink(string $email, int $now): Response
    {
        $database = $this->context->database();

        if (!Queue::accepts($this->context->mailQueue()->waiting(), self::MAIL_KIND)) {
            $this->note(self::REQUEST_EVENT, 'Recupero rifiutato: coda dei messaggi piena.');

            return $this->backToForm(Routes::FULL);
        }

        $recovery = new PasswordReset($database, new Tokens($database), $this->context->events());
        $known = $recovery->lookup($email);

        if ($known !== null && $known['keysOnly']) {
            $recovery->noteMiss();
            $this->deliverKeysOnly($email, $known['name']);

            return $this->backToForm(Routes::SENT);
        }

        if ($known === null || !$known['ready']) {
            $recovery->noteMiss();
            $this->deliverMiss($email);

            return $this->backToForm(Routes::SENT);
        }

        $token = Token::newToken();

        // Il collegamento nuovo spegne quello di prima, quindi nasce solo se il messaggio che lo porta è in coda.
        $this->context->atomically(function () use ($recovery, $known, $token, $now, $email): void {
            if ($this->deliverLink($email, $known['name'], $token)) {
                $recovery->issue($known['id'], [
                    'print' => Token::fingerprint($token),
                    'expires' => $now + Token::PASSWORD_RESET_SECONDS,
                ], Token::PASSWORD_RESET);
            }
        });

        return $this->backToForm(Routes::SENT);
    }

    /** La pagina della password nuova. Il collegamento si guarda senza consumarlo. */
    public function choose(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $presented = Token::presented($this->context->segment());

        if ($presented === null) {
            return $this->refuseLink('Collegamento di recupero senza un valore utilizzabile.');
        }

        $database = $this->context->database();
        $holder = (new Tokens($database))->holderOf(
            Token::fingerprint($presented),
            Token::PASSWORD_RESET,
            $this->context->now(),
        );

        if ($holder === null) {
            return $this->refuseLink('Collegamento di recupero scaduto, già usato o sconosciuto.');
        }

        return Response::html(Response::STATUS_OK, $this->choosePage($presented, $this->resetNoticeFor(
            $this->context->query(Routes::OUTCOME),
        )));
    }

    /** L'invio della password nuova: il collegamento si consuma e la password si scrive. */
    public function save(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $presented = Token::presented($this->context->segment());

        if ($presented === null) {
            return $this->refuseLink('Invio di recupero senza un valore utilizzabile.');
        }

        $password = $this->context->form(self::PASSWORD_FIELD) ?? '';
        $problems = Password::problems($password, null, [...$this->holderWords($presented), 'klyra']);

        if ($problems !== []) {
            $this->note(self::RESET_EVENT, 'Password non accettabile.');

            return $this->backToChoose(
                $presented,
                in_array(Password::TOO_COMMON, $problems, true) ? Routes::TOO_COMMON : Routes::INVALID,
            );
        }

        $database = $this->context->database();
        $recovery = new PasswordReset($database, new Tokens($database), $this->context->events());
        $print = Token::fingerprint($presented);
        $hash = Password::hash($password, $this->cost(), $this->context->pepper());
        $now = $this->context->now();

        $userId = $this->context->atomically(function () use ($recovery, $print, $hash, $now): ?int {
            $userId = $recovery->complete($print, Token::PASSWORD_RESET, $hash, $now);

            if ($userId !== null) {
                $this->context->closeAccesses($userId);
            }

            return $userId;
        });

        if ($userId === null) {
            return $this->refuseLink('Collegamento di recupero scaduto, già usato o sconosciuto.');
        }

        return $this->finish($userId);
    }

    /** Dopo la password nuova si chiudono tutte le sessioni e si azzera il conteggio degli accessi. */
    private function finish(int $userId): Response
    {
        $database = $this->context->database();

        $email = (new Users($database))->emailOf($userId);

        if ($email !== '') {
            foreach ([RateLimit::SIGN_IN, RateLimit::SIGN_IN_IDENTITY] as $action) {
                $this->context->rateLimit()->clear(
                    $action,
                    [RateLimit::IDENTITY => $this->context->identityPrint($email)],
                    $userId,
                );
            }
        }

        $this->context->logger()->write(
            Logger::INFO,
            self::RESET_EVENT,
            'success',
            'Password reimpostata da collegamento.',
            $userId,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::RESET_DONE,
        );
    }

    /** Manda il collegamento per scegliere la password nuova e dice se il messaggio è in coda. */
    private function deliverLink(string $email, string $name, string $token): bool
    {
        $address = $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::RESET . '/' . $token;

        return $this->post(
            $email,
            $this->context->text('email.reset.subject'),
            $this->context->text('email.reset.body', [
                'name' => $name,
                'link' => $address,
                'product' => $this->context->text('app.name'),
            ]),
        );
    }

    /** Il messaggio a chi ha chiesto un recupero per un indirizzo senza conto. */
    private function deliverMiss(string $email): void
    {
        $this->post(
            $email,
            $this->context->text('email.reset_missing.subject'),
            $this->context->text('email.reset_missing.body', [
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::SIGN_IN,
                'product' => $this->context->text('app.name'),
            ]),
        );
    }

    /** Il messaggio a chi ha chiesto un recupero per un conto che entra solo con le chiavi. */
    private function deliverKeysOnly(string $email, string $name): void
    {
        $this->post(
            $email,
            $this->context->text('email.reset_keys_only.subject'),
            $this->context->text('email.reset_keys_only.body', [
                'name' => $name,
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::SIGN_IN,
                'product' => $this->context->text('app.name'),
            ]),
        );
    }

    /** L'avviso sopra il modulo, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::REFUSED => $this->context->text('recovery.refused'),
            Routes::INVALID => $this->context->text('recovery.invalid'),
            Routes::STALE => $this->context->text('recovery.stale'),
            Routes::UNREACHABLE => $this->context->text('recovery.unreachable'),
            Routes::FULL => $this->context->text('recovery.queue_full'),
            default => null,
        };
    }

    /** L'avviso sopra la pagina della password nuova. */
    private function resetNoticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::RECLAIMED => $this->context->text('reset.reclaimed'),
            Routes::REFUSED => $this->context->text('reset.refused'),
            Routes::INVALID => $this->context->text('reset.invalid'),
            Routes::TOO_COMMON => $this->context->text('password.too_common'),
            default => null,
        };
    }

    /** L'indirizzo a cui torna la richiesta di un collegamento. */
    private function backToForm(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::RECOVER . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** L'indirizzo a cui torna una password rifiutata: la stessa pagina, con lo stesso collegamento. */
    private function backToChoose(string $token, string $outcome): Response
    {
        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::RESET . '/' . $token . '?' . Routes::OUTCOME . '=' . $outcome,
        );
    }

    /** La pagina per un collegamento che non vale, con il motivo nel registro. Risponde 200. */
    private function refuseLink(string $detail): Response
    {
        $this->note(self::RESET_EVENT, $detail);

        return Response::html(Response::STATUS_OK, MessagePage::render(
            $this->context,
            'reset.failed',
            Routes::RECOVER,
            'reset.failed.link',
        ));
    }

    /** Il rifiuto per troppi invii, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->askPage($this->waitText($wait), Countdown::declare($this->context, $wait, Routes::RECOVER)),
            ['Retry-After' => (string) $wait],
        );
    }

    /** L'attesa detta a parole. */
    private function note(string $event, string $detail, string $outcome = 'denied'): void
    {
        $this->context->logger()->write(Logger::WARNING, $event, $outcome, $detail);
    }

    /** Il modulo che chiede l'indirizzo, con o senza un avviso. */
    private function askPage(?string $notice, ?array $countdown = null): string
    {
        $ticket = $this->context->formTicket();

        return Response::view(__DIR__ . '/../View/recovery.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('recovery.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text('recovery.intro'),
            'emailLabel' => $this->context->text('recovery.email.label'),
            'emailHint' => $this->context->text('recovery.email.hint'),
            'challengeField' => ProofOfWork::CHALLENGE_FIELD,
            'solutionField' => ProofOfWork::SOLUTION_FIELD,
            'challenge' => $this->challenge(),
            'decoyId' => 'recovery-website',
            'decoyLabel' => $this->context->text('recovery.decoy.label'),
            'submitLabel' => $this->context->text('recovery.submit'),
            'signInLabel' => $this->context->text('recovery.signin.link'),
            'signInPath' => Routes::SIGN_IN,
            'recoverPath' => Routes::RECOVER,
            'notice' => $notice,
            'countdown' => $countdown,
            'invalid' => $notice !== null && in_array($notice, [
                $this->context->text('recovery.invalid'),
                $this->context->text('recovery.unreachable'),
            ], true),
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'emailField' => self::EMAIL_FIELD,
            'emailValue' => trim($this->context->form(self::EMAIL_FIELD) ?? ''),
            'decoyField' => FormGate::DECOY_FIELD,
            'stampField' => FormGate::STAMP_FIELD,
            'stamp' => FormGate::stamp($this->context->now(), $this->context->key()),
            'emailMax' => Authentication::EMAIL_MAX,
        ]);
    }

    /** La pagina della password nuova. */
    private function choosePage(string $token, ?string $notice): string
    {
        $ticket = $this->context->formTicket();

        return Response::view(__DIR__ . '/../View/reset.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('reset.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text('reset.intro'),
            'password' => $this->context->passwordChoice(
                [
                    'id' => 'reset-password',
                    'name' => self::PASSWORD_FIELD,
                    'labelKey' => 'reset.password.label',
                    'hintKey' => 'reset.password.hint',
                ],
                true,
                $notice === null ? null : 'reset-notice',
            ) + [
                'invalid' => $notice !== null && in_array($notice, [
                    $this->context->text('reset.invalid'),
                    $this->context->text('password.too_common'),
                ], true),
            ],
            'submitLabel' => $this->context->text('reset.submit'),
            'resetPath' => Routes::RESET . '/' . $token,
            'notice' => $notice,
            'calm' => $notice === $this->context->text('reset.reclaimed'),
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'username' => $this->holderAddress($token),
        ]);
    }

    /** L'indirizzo del conto del collegamento, per il gestore di password; null se il collegamento non vale. */
    private function holderAddress(string $token): ?string
    {
        $holder = $this->holderOf($token);

        return $holder === null ? null : (new Users($this->context->database()))->emailOf($holder);
    }

    /**
     * Le parole del conto che una password nuova non può contenere: il nome e la parte dell'indirizzo prima della chiocciola.
     *
     * @return list<string>
     */
    private function holderWords(string $token): array
    {
        $holder = $this->holderOf($token);

        if ($holder === null) {
            return [];
        }

        $users = new Users($this->context->database());

        return [Authentication::localPart($users->emailOf($holder)), $users->nameOf($holder)];
    }

    /** Di chi è il collegamento, senza consumarlo, o null se non vale. */
    private function holderOf(string $token): ?int
    {
        return (new Tokens($this->context->database()))->holderOf(
            Token::fingerprint($token),
            Token::PASSWORD_RESET,
            $this->context->now(),
        );
    }
}
