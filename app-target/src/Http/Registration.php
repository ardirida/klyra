<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\LegalText;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\EventLog;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Destination;
use Wf\Security\FormGate;
use Wf\Security\FormTicket;
use Wf\Security\MailDomain;
use Wf\Security\Password;
use Wf\Security\ProofOfWork;
use Wf\Security\RandomTokens;
use Wf\Security\RateLimit;
use Wf\Security\SingleUse;
use Wf\Domain\SafeText;
use Wf\Security\Token;
use Wf\Security\TokenSource;

/**
 * La registrazione: la pagina e l'invio.
 *
 * A registrazioni chiuse la rotta risponde 404. La risposta non dice mai se un indirizzo ha già un conto, e la
 * password si deriva in ogni caso, così il tempo non tradisce il ramo.
 */
final class Registration
{
    use VisitorSubjects;
    use WaitText;
    use PasswordCost;
    use PrivacyConsent;
    use MailPost;

    /** Il genere dei messaggi di questo modulo. */
    private const MAIL_KIND = MailKind::Address;

    public const NAME_FIELD = 'name';
    public const EMAIL_FIELD = 'email';
    public const EMAIL_CONFIRM_FIELD = 'email_confirm';
    public const PASSWORD_FIELD = 'password';
    public const CONSENT_FIELD = 'consent';

    /** Il valore della casella spuntata. */
    public const CONSENT_VALUE = 'yes';

    /** La casella dell'età minima e il suo valore. */
    public const AGE_FIELD = 'age';
    public const AGE_VALUE = 'yes';

    /** Larghezza della colonna del nome. */
    public const NAME_MAX = 100;

    /** Il nome dell'invio nel registro. */
    public const EVENT = 'signup.request';

    /** La finalità e la schermata conservate con il consenso. */
    public const CONSENT_PURPOSE = 'privacy_notice';
    public const CONSENT_CHANNEL = 'signup_form';

    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'signup.blocked.';


    /** Riceve il contesto della richiesta e chi sorteggia il valore dei collegamenti. */
    public function __construct(
        private readonly Context $context,
        private readonly TokenSource $tokens = new RandomTokens(),
    ) {
    }

    /** La pagina con il modulo, o quella che dice di aspettare la email. */
    public function form(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $outcome = $this->context->query(Routes::OUTCOME);

        if ($outcome === Routes::SENT) {
            return Response::html(Response::STATUS_OK, MessagePage::render($this->context, 'signup.sent', Routes::SIGN_IN, 'signup.sent.link'));
        }

        return Response::html(Response::STATUS_OK, $this->page($this->noticeFor($outcome)));
    }

    /** L'invio del modulo. */
    public function submit(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($this->context->form(self::EMAIL_FIELD) ?? '');

        $wait = $limit->wait(RateLimit::SIGN_UP, $subjects, $now);

        if ($wait > 0) {
            $this->note('denied', 'Invio di registrazione durante il blocco.');

            return $this->blocked($wait);
        }

        $owed = $this->owed($limit, $now);

        if ($owed !== null) {
            return $owed;
        }

        $spent = $limit->fail(RateLimit::SIGN_UP, $subjects, $now);

        if (RateLimit::isBlock($spent)) {
            return $this->blocked($spent);
        }

        return $this->screen($now, $limit, $subjects);
    }

    /**
     * I controlli invisibili, poi i campi. L'esca compilata riceve la risposta di un invio riuscito.
     *
     * @param array<string, string> $subjects
     */
    private function screen(int $now, RateLimit $limit, array $subjects): Response
    {
        $verdict = FormGate::verdict($this->context->submission(), $now, $this->context->key());

        if ($verdict === FormGate::DECOY_FILLED) {
            $this->note('denied', 'Campo esca compilato.');

            return $this->backTo(Routes::SENT);
        }

        if (FormGate::refuses($verdict)) {
            $this->note('denied', 'Invio senza un marcatore temporale utilizzabile.');

            return $this->backTo(Routes::STALE);
        }

        if (FormGate::suspects($verdict)) {
            $this->note(
                FormGate::SUSPECT_OUTCOME,
                'Invio partito prima che il modulo si potesse leggere: conta doppio nel conteggio dei tentativi.',
            );

            $spent = $limit->fail(RateLimit::SIGN_UP, $subjects, $now);

            if (RateLimit::isBlock($spent)) {
                return $this->blocked($spent);
            }
        }

        if ($this->context->form(self::AGE_FIELD) !== self::AGE_VALUE) {
            $this->note('denied', 'Invio senza la dichiarazione di età minima.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor($this->refusal())));
        }

        $person = $this->person();

        if ($person === null) {
            $this->note('denied', 'Campi non validi.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor($this->refusal())));
        }

        if (MailDomain::unreachable($person['email'], $this->context->mailDomains())) {
            $this->note('denied', 'Indirizzo con un dominio che non riceve posta.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::UNREACHABLE)));
        }

        return $this->enrol($person, $now);
    }

    /** Quale rifiuto dire: la password troppo diffusa viene prima degli altri campi. */
    private function refusal(): string
    {
        $problems = Password::problems($this->context->form(self::PASSWORD_FIELD) ?? '', null, [
            Authentication::localPart($this->context->form(self::EMAIL_FIELD) ?? ''),
            $this->context->form(self::NAME_FIELD) ?? '',
            'klyra',
        ]);

        return in_array(Password::TOO_COMMON, $problems, true) ? Routes::TOO_COMMON : Routes::INVALID;
    }

    /** La sfida della pagina, emessa sempre, anche a difficoltà zero. */
    private function challenge(): string
    {
        $now = $this->context->now();
        $origin = $this->context->originPrint();
        $failures = $this->context->rateLimit()
            ->failures(RateLimit::SIGN_UP, [RateLimit::ORIGIN => $origin], $now);

        return ProofOfWork::newChallenge(ProofOfWork::bitsFor($failures), $now, $origin, $this->context->key());
    }

    /** Il rifiuto quando l'invio non porta il lavoro dovuto, o null. Conta solo l'origine. */
    private function owed(RateLimit $limit, int $now): ?Response
    {
        $origin = $this->context->originPrint();
        $failures = $limit->failures(RateLimit::SIGN_UP, [RateLimit::ORIGIN => $origin], $now);
        $required = ProofOfWork::bitsFor($failures);

        if ($required === 0) {
            return null;
        }

        $receipts = new SingleUse($this->context->counters());
        $proof = (string) $this->context->form(ProofOfWork::CHALLENGE_FIELD) . "\0" . (string) $this->context->form(FormGate::STAMP_FIELD);

        if ($receipts->spent(Routes::SIGN_UP, $proof, [], $now)) {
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
            $receipts->record(Routes::SIGN_UP, $proof, [], $now);

            return null;
        }

        $waited = FormGate::age($this->context->form(FormGate::STAMP_FIELD), $now, $this->context->key()) ?? 0;
        $left = ProofOfWork::waitFor($failures) - $waited;

        if ($left <= 0) {
            $receipts->record(Routes::SIGN_UP, $proof, [], $now);

            return null;
        }

        $this->note('denied', 'Invio senza il lavoro chiesto e prima dell\'attesa che lo sostituisce.');

        return $this->slow($left);
    }

    /** L'invito ad aspettare per chi non può svolgere il calcolo. */
    private function slow(int $wait): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->context->text('signup.slow')),
            ['Retry-After' => (string) $wait],
        );
    }

    /**
     * I campi validati, o null se uno non va.
     *
     * @return array{email: string, name: string, password: string}|null
     */
    private function person(): ?array
    {
        $name = trim($this->context->form(self::NAME_FIELD) ?? '');
        $email = Authentication::email($this->context->form(self::EMAIL_FIELD) ?? '');
        $again = Authentication::email($this->context->form(self::EMAIL_CONFIRM_FIELD) ?? '');
        $password = $this->context->form(self::PASSWORD_FIELD) ?? '';

        if ($this->context->form(self::CONSENT_FIELD) !== self::CONSENT_VALUE) {
            return null;
        }

        if ($email === null || $again !== $email || !SafeText::isClean($email) || !SafeText::isPersonName($name, self::NAME_MAX)) {
            return null;
        }

        return Password::problems($password, null, [Authentication::localPart($email), $name, 'klyra']) === []
            ? ['email' => $email, 'name' => $name, 'password' => $password]
            : null;
    }

    /**
     * L'iscrizione, con la sua unica risposta.
     *
     * @param array{email: string, name: string, password: string} $person
     */
    private function enrol(array $person, int $now): Response
    {
        $hash = Password::hash($person['password'], $this->cost(), $this->context->pepper());
        $database = $this->context->database();
        $signup = new Signup($database, new Tokens($database), $this->context->events());
        $known = $signup->lookup($person['email'], $now);

        $token = $this->tokens->token();
        $link = [
            'print' => Token::fingerprint($token),
            'type' => Token::EMAIL_VERIFY,
            'expires' => $now + Token::EMAIL_VERIFY_SECONDS,
        ];

        if ($known === null) {
            $known = $this->createdOrKnown($signup, $person, $hash, $link, $token);

            if ($known === null) {
                return $this->backTo(Routes::SENT);
            }
        }

        if (!$known['verified']) {
            $renewed = $this->context->atomically(
                function () use ($signup, $known, $hash, $link, $now, $person, $token): bool {
                    if (!$signup->renew($known['id'], $hash, $this->consent(), $link, $now)) {
                        return false;
                    }

                    $this->deliverLink($person, $token);

                    return true;
                },
            );

            if ($renewed) {
                return $this->backTo(Routes::SENT);
            }
        }

        return $this->warned($known, $person);
    }

    /**
     * Il conto nuovo e il messaggio nella stessa transazione. Null se il conto è nato, o il conto già esistente.
     *
     * @param array{email: string, name: string, password: string} $person
     * @param array{print: string, type: string, expires: int} $link
     * @return array{id: int, verified: bool}|null
     */
    private function createdOrKnown(Signup $signup, array $person, string $hash, array $link, string $token): ?array
    {
        $now = $this->context->now();

        try {
            $this->context->atomically(function () use ($signup, $person, $hash, $link, $now, $token): void {
                $signup->create(
                    ['email' => $person['email'], 'name' => $person['name'], 'hash' => $hash],
                    $this->consent(),
                    $link,
                    $now,
                );

                $this->deliverLink($person, $token);
            });

            return null;
        } catch (\PDOException $failure) {
            if (($failure->errorInfo[1] ?? null) !== 1062) {
                throw $failure;
            }

            $known = $signup->lookup($person['email'], $now);

            if ($known === null) {
                throw $failure;
            }

            return $known;
        }
    }

    /**
     * L'indirizzo è già di un conto confermato: l'avviso al proprietario e la stessa risposta.
     *
     * @param array{id: int, verified: bool} $known
     * @param array{email: string, name: string, password: string} $person
     */
    private function warned(array $known, array $person): Response
    {
        $this->context->events()->record(self::EVENT, EventLog::DENIED, $known['id']);
        $this->deliverWarning($person['email']);

        return $this->backTo(Routes::SENT);
    }

    /**
     * Il collegamento che conferma l'indirizzo.
     *
     * @param array{email: string, name: string, password: string} $person
     */
    private function deliverLink(array $person, string $token): void
    {
        $address = $this->context->config()->text(ConfigSchema::APP_BASE_URL)
            . Routes::VERIFY . '?' . Routes::TOKEN . '=' . rawurlencode($token);

        $this->post(
            $person['email'],
            $this->context->text('email.verify.subject'),
            $this->context->text('email.verify.body', [
                'name' => $person['name'],
                'link' => $address,
                'product' => $this->context->text('app.name'),
            ]),
        );
    }

    /** L'avviso a chi possiede già un conto con questo indirizzo. */
    private function deliverWarning(string $email): void
    {
        $this->post(
            $email,
            $this->context->text('email.taken.subject'),
            $this->context->text('email.taken.body', [
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::SIGN_IN,
                'product' => $this->context->text('app.name'),
            ]),
        );
    }

    /** L'avviso sopra il modulo, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::REFUSED => $this->context->text('signup.refused'),
            Routes::INVALID => $this->invalidText(),
            Routes::TOO_COMMON => $this->context->text('password.too_common'),
            Routes::STALE => $this->context->text('signup.stale'),
            Routes::UNREACHABLE => $this->context->text('signup.unreachable'),
            default => null,
        };
    }

    /** Il rifiuto dei campi, per il primo campo che non va. */
    private function invalidText(): string
    {
        $limits = [
            'name' => (string) self::NAME_MAX,
            'number' => (string) Password::MIN_LENGTH,
            'max' => (string) Password::MAX_LENGTH,
        ];
        $name = $this->context->form(self::NAME_FIELD);
        $email = $this->context->form(self::EMAIL_FIELD);
        $password = $this->context->form(self::PASSWORD_FIELD);

        if ($name === null && $email === null && $password === null) {
            return $this->context->text('signup.invalid', $limits);
        }

        $name = trim($name ?? '');

        if (!SafeText::isPersonName($name, self::NAME_MAX)) {
            return $this->context->text('signup.invalid.name', $limits);
        }

        $address = Authentication::email($email ?? '');

        if ($address === null || !SafeText::isClean($address)) {
            return $this->context->text('signup.invalid.email', $limits);
        }

        if (Password::problems($password ?? '') !== []) {
            return $this->context->text('signup.invalid.password', $limits);
        }

        if ($this->context->form(self::CONSENT_FIELD) !== self::CONSENT_VALUE) {
            return $this->context->text('signup.invalid.consent', $limits);
        }

        return $this->context->text('signup.invalid', $limits);
    }

    /** L'indirizzo a cui torna un invio. */
    private function backTo(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SIGN_UP . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il rifiuto per troppi invii, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->waitText($wait), Countdown::declare($this->context, $wait, Routes::SIGN_UP)),
            ['Retry-After' => (string) $wait],
        );
    }

    /** Registra nel log un esito del modulo. */
    private function note(string $outcome, string $detail): void
    {
        $this->context->logger()->write(Logger::WARNING, self::EVENT, $outcome, $detail);
    }

    /** La pagina del modulo, con o senza un avviso. */
    private function page(?string $notice, ?array $countdown = null): string
    {
        $ticket = $this->context->formTicket();

        return Response::view(__DIR__ . '/../View/registration.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('signup.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text('signup.intro'),
            'nameLabel' => $this->context->text('signup.name.label'),
            'nameHint' => $this->context->text('signup.name.hint'),
            'emailLabel' => $this->context->text('signup.email.label'),
            'emailHint' => $this->context->text('signup.email.hint'),
            'emailAgainLabel' => $this->context->text('signup.email_again.label'),
            'emailAgainHint' => $this->context->text('signup.email_again.hint'),
            'password' => $this->context->passwordChoice(
                [
                    'id' => 'signup-password',
                    'name' => self::PASSWORD_FIELD,
                    'labelKey' => 'signup.password.label',
                    'hintKey' => 'signup.password.hint',
                ],
                false,
                $notice === null ? null : 'signup-notice',
            ) + ['invalid' => $notice !== null && $notice === $this->context->text('password.too_common')],
            'emailInvalid' => $notice !== null && $notice === $this->context->text('signup.unreachable'),
            'challengeField' => ProofOfWork::CHALLENGE_FIELD,
            'solutionField' => ProofOfWork::SOLUTION_FIELD,
            'challenge' => $this->challenge(),
            'decoyId' => 'signup-website',
            'decoyLabel' => $this->context->text('signup.decoy.label'),
            'consentLabel' => $this->context->text('signup.consent.label'),
            'noticeLabel' => $this->context->text('signup.consent.link'),
            'noticePath' => Routes::NOTICE,
            'submitLabel' => $this->context->text('signup.submit'),
            'signInLabel' => $this->context->text('signup.signin.link'),
            'signInPath' => Routes::SIGN_IN,
            'signUpPath' => Routes::SIGN_UP,
            'notice' => $notice,
            'countdown' => $countdown,
            'values' => [
                'name' => trim($this->context->form(self::NAME_FIELD) ?? ''),
                'email' => trim($this->context->form(self::EMAIL_FIELD) ?? ''),
                'emailAgain' => trim($this->context->form(self::EMAIL_CONFIRM_FIELD) ?? ''),
                'consent' => $this->context->form(self::CONSENT_FIELD) === self::CONSENT_VALUE,
                'age' => $this->context->form(self::AGE_FIELD) === self::AGE_VALUE,
            ],
            'token' => Csrf::tokenFor(FormTicket::fingerprint($ticket), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'nameField' => self::NAME_FIELD,
            'emailField' => self::EMAIL_FIELD,
            'emailAgainField' => self::EMAIL_CONFIRM_FIELD,
            'consentField' => self::CONSENT_FIELD,
            'consentValue' => self::CONSENT_VALUE,
            'ageField' => self::AGE_FIELD,
            'ageValue' => self::AGE_VALUE,
            'ageLabel' => $this->context->text('signup.age.label'),
            'decoyField' => FormGate::DECOY_FIELD,
            'stampField' => FormGate::STAMP_FIELD,
            'stamp' => FormGate::stamp($this->context->now(), $this->context->key()),
            'nameMax' => self::NAME_MAX,
            'emailMax' => Authentication::EMAIL_MAX,
        ]);
    }
}
