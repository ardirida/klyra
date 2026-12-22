<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\SecondFactor;
use Wf\Data\Users;
use Wf\Security\Csrf;
use Wf\Security\Encryption;
use Wf\Security\Password;
use Wf\Security\RateLimit;
use Wf\Security\RecoveryCodes;
use Wf\Security\Totp;
use Wf\View\QrCode;

/**
 * La schermata da cui il secondo fattore si accende e si spegne.
 * Ogni passo chiede la password; i codici di rientro si mostrano una volta sola.
 */
final class SecondFactorSetup
{
    use CredentialCheck;
    use SecurityNotice;
    use WaitText;
    use OutcomeForm;

    /** I campi dei moduli. */
    public const CODE_FIELD = 'code';
    public const PASSWORD_FIELD = 'password';


    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'profile.blocked.';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Primo passo: propone un segreto nuovo, non ancora in vigore. Uno già in vigore non si sostituisce. */
    public function propose(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note('Proposta di un secondo fattore durante il blocco.');

            return $this->blocked($wait, Routes::PROFILE_SECOND_FACTOR);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->note('Password non corrispondente alla proposta di un secondo fattore.');
            $this->context->events()->record(SecondFactor::PROPOSE_EVENT, EventLog::DENIED, $identity);

            $failure = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($failure)
                ? $this->blocked($failure, Routes::PROFILE_SECOND_FACTOR)
                : $this->back(Routes::MISMATCH);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        if (!Encryption::available()) {
            $this->note('Secondo fattore chiesto senza cifratura disponibile.');

            return $this->back(Routes::INVALID);
        }

        $secret = Totp::newSecret();
        $factor = new SecondFactor($this->context->database());

        if (!$factor->propose($identity, $this->context->encryption()->protect($secret, Encryption::SECOND_FACTOR))) {
            $this->note('Proposta di un secondo fattore su un conto che ne ha già uno in vigore.');
            $this->context->events()->record(SecondFactor::PROPOSE_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::ARMED);
        }

        $this->context->events()->record(SecondFactor::PROPOSE_EVENT, EventLog::SUCCESS, $identity);

        return $this->back(null);
    }

    /**
     * Secondo passo: il codice del telefono mette in vigore il segreto e crea i codici di rientro, mostrati nella risposta.
     */
    public function arm(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $refused = $this->armRefusal($limit, $subjects, $identity, $now);

        if ($refused !== null) {
            return $refused;
        }

        $factor = new SecondFactor($this->context->database());
        $state = $factor->stateOf($identity);

        if ($state !== null && $state['armed']) {
            $this->note('Conferma del secondo fattore ripetuta a fattore già in vigore.');

            return $this->back(Routes::ARMED);
        }

        $step = $this->stepOf($state, $now);

        if ($step === null) {
            $this->note('Codice non corrispondente alla conferma del secondo fattore.');
            $this->context->events()->record(SecondFactor::ARM_EVENT, EventLog::DENIED, $identity);

            $failure = $limit->fail(RateLimit::SECOND_FACTOR, $subjects, $now);

            return RateLimit::isBlock($failure)
                ? $this->blocked($failure, Routes::PROFILE_SECOND_FACTOR_CONFIRM)
                : $this->back(Routes::CODE_MISMATCH);
        }

        return $this->armWith($factor, $identity, $step, $limit, $subjects);
    }

    /**
     * I controlli prima del codice: i blocchi e la password. Restituisce il rifiuto, oppure null.
     *
     * @param array<string, string> $subjects
     */
    private function armRefusal(RateLimit $limit, array $subjects, int $identity, int $now): ?Response
    {
        $wait = $limit->wait(RateLimit::SECOND_FACTOR, $subjects, $now);

        if ($wait > 0) {
            $this->note('Conferma del secondo fattore durante il blocco.');

            return $this->blocked($wait, Routes::PROFILE_SECOND_FACTOR_CONFIRM);
        }

        $passwordWait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($passwordWait > 0) {
            $this->note('Conferma del secondo fattore durante il blocco della password.');

            return $this->blocked($passwordWait, Routes::PROFILE_SECOND_FACTOR_CONFIRM);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->note('Password non corrispondente alla conferma del secondo fattore.');
            $this->context->events()->record(SecondFactor::ARM_EVENT, EventLog::DENIED, $identity);

            $failure = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($failure)
                ? $this->blocked($failure, Routes::PROFILE_SECOND_FACTOR_CONFIRM)
                : $this->back(Routes::MISMATCH);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return null;
    }

    /**
     * Il passo del codice presentato, oppure null se il segreto manca o il codice è sbagliato.
     *
     * @param array{secret: ?string, armed: bool, lastStep: ?int}|null $state
     */
    private function stepOf(?array $state, int $now): ?int
    {
        $secret = $state === null || $state['secret'] === null
            ? null
            : $this->context->encryption()->reveal($state['secret'], Encryption::SECOND_FACTOR);

        return $secret === null ? null : Totp::match(
            $secret,
            $this->context->form(self::CODE_FIELD) ?? '',
            $now,
            $state['lastStep'] ?? null,
        );
    }

    /**
     * Mette in vigore il segreto con i nuovi codici di rientro e l'avviso, nella stessa transazione.
     *
     * @param array<string, string> $subjects
     */
    private function armWith(SecondFactor $factor, int $identity, int $step, RateLimit $limit, array $subjects): Response
    {
        $now = $this->context->now();

        $codes = RecoveryCodes::newBatch();
        $prints = array_map(
            static fn (string $code): string => RecoveryCodes::fingerprint((string) RecoveryCodes::presented($code)),
            $codes,
        );

        $armed = $this->changeAndNotify(
            $identity,
            'email.second_factor_armed',
            static fn (): bool => $factor->arm($identity, $step, $now, $prints),
        );

        if (!$armed) {
            $this->context->events()->record(SecondFactor::ARM_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::ARMED);
        }

        $limit->clear(RateLimit::SECOND_FACTOR, $subjects, $identity);
        $this->context->events()->record(SecondFactor::ARM_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            SecondFactor::ARM_EVENT,
            'success',
            'Secondo fattore messo in vigore.',
            $identity,
        );

        return Response::html(Response::STATUS_OK, $this->codesPage($codes));
    }

    /** Toglie il secondo fattore; chiede la password, contata come nel cambio di password. */
    public function disarm(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $refused = $this->disarmRefusal($limit, $subjects, $identity, $now);

        if ($refused !== null) {
            return $refused;
        }

        $disarmed = $this->changeAndNotify(
            $identity,
            'email.second_factor_disarmed',
            fn (): bool => (new SecondFactor($this->context->database()))->disarm($identity),
        );

        if (!$disarmed) {
            return $this->back(Routes::DISARMED);
        }

        $this->context->events()->record(SecondFactor::DISARM_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::WARNING,
            SecondFactor::DISARM_EVENT,
            'success',
            'Secondo fattore tolto.',
            $identity,
        );

        return $this->back(Routes::DISARMED);
    }

    /**
     * I controlli prima della rimozione: il blocco e la password. Restituisce il rifiuto, oppure null.
     *
     * @param array<string, string> $subjects
     */
    private function disarmRefusal(RateLimit $limit, array $subjects, int $identity, int $now): ?Response
    {
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note('Rimozione del secondo fattore durante il blocco.');

            return $this->blocked($wait, Routes::PROFILE_SECOND_FACTOR_REMOVE);
        }

        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->note('Password non corrispondente alla rimozione del secondo fattore.');
            $this->context->events()->record(SecondFactor::DISARM_EVENT, EventLog::DENIED, $identity);

            $failure = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($failure)
                ? $this->blocked($failure, Routes::PROFILE_SECOND_FACTOR_REMOVE)
                : $this->back(Routes::MISMATCH);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return null;
    }

    /** Chi chiede; il controllo resta anche se la rotta è già riservata. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata del secondo fattore raggiunta senza identità.');
        }

        return $identity;
    }

    /** L'avviso dell'esito, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::ARMED => $this->context->text('factor.already'),
            Routes::DISARMED => $this->context->text('factor.removed'),
            Routes::CODE_MISMATCH => $this->context->text('factor.code_mismatch'),
            Routes::MISMATCH => $this->context->text('factor.password_mismatch'),
            Routes::INVALID => $this->context->text('factor.unavailable'),
            default => null,
        };
    }

    /** Il ritorno alla schermata con l'esito, con una redirezione. */
    private function back(?string $outcome): Response
    {
        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            $outcome === null
                ? Routes::PROFILE_SECOND_FACTOR
                : Routes::PROFILE_SECOND_FACTOR . '?' . Routes::OUTCOME . '=' . $outcome,
        );
    }

    /** Il rifiuto per troppi tentativi, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait, string $form): Response
    {
        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->waitText($wait), Countdown::declare($this->context, $wait, $form)),
            ['Retry-After' => (string) $wait],
        );
    }

    /** Registra nel log un rifiuto. */
    private function note(string $detail): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            SecondFactor::ARM_EVENT,
            'denied',
            $detail,
            $this->context->identity(),
        );
    }

    /** La schermata nei suoi tre stati, con o senza avviso. */
    private function page(?string $notice, ?array $countdown = null): string
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Schermata del secondo fattore costruita senza una sessione.');
        }
        $this->context->streamHead();

        $identity = $this->identity();
        [$armed, $proposed, $remaining] = $this->factorState($identity);
        $settled = $armed || $this->context->secondFactorSettled();

        return Response::view(__DIR__ . '/../View/second-factor.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('factor.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('factor.intro'),
            'requiredText' => $settled ? null : $this->context->text('factor.required'),
            'notice' => $notice,
            'countdown' => $countdown,
            'available' => Encryption::available(),
            'unavailableText' => $this->context->text('factor.unavailable'),
            'armed' => $armed,
            'armedText' => $this->context->text('factor.armed'),
            'remainingText' => $remaining === null ? null : $this->remainingText($remaining),
            'lowText' => $remaining === null || !RecoveryCodes::runningLow($remaining)
                ? null
                : $this->context->text($remaining === 0 ? 'factor.remaining.empty' : 'factor.remaining.low'),
        ] + $this->setupVariables($proposed, $identity, $notice) + [
            'backLabel' => $settled ? $this->context->text('factor.back.link') : null,
            'backPath' => Routes::PROFILE,
            'startPath' => Routes::PROFILE_SECOND_FACTOR,
            'confirmPath' => Routes::PROFILE_SECOND_FACTOR_CONFIRM,
            'removePath' => Routes::PROFILE_SECOND_FACTOR_REMOVE,
            'token' => Csrf::tokenFor((string) $session['id'], $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'passwordField' => self::PASSWORD_FIELD,
            'passwordMax' => Password::MAX_LENGTH,
        ]);
    }

    /**
     * Lo stato del secondo fattore: se è in vigore, il segreto proposto e i codici di rientro rimasti.
     *
     * @return array{0: bool, 1: ?string, 2: ?int}
     */
    private function factorState(int $identity): array
    {
        $factor = new SecondFactor($this->context->database());
        $state = $factor->stateOf($identity);
        $armed = $state !== null && $state['armed'];

        $proposed = $state !== null && !$armed && $state['secret'] !== null
            ? $this->context->encryption()->reveal($state['secret'], Encryption::SECOND_FACTOR)
            : null;

        $remaining = $armed ? $factor->remaining($identity) : null;

        return [$armed, $proposed, $remaining];
    }

    /**
     * Le variabili dei passi della schermata.
     *
     * @return array<string, mixed>
     */
    private function setupVariables(?string $proposed, int $identity, ?string $notice): array
    {
        $uri = $proposed === null ? null : Totp::uri(
            $this->context->text('app.name'),
            (new Users($this->context->database()))->emailOf($identity),
            $proposed,
        );

        $matrix = $uri === null ? null : QrCode::matrix($uri);

        return [
            'offText' => $this->context->text('factor.off'),
            'startLabel' => $this->context->text('factor.start'),
            'secret' => $proposed === null ? null : Totp::grouped($proposed),
            'secretLabel' => $this->context->text('factor.secret.label'),
            'secretHint' => $this->context->text('factor.secret.hint'),
            'uri' => $uri,
            'linkTitle' => $this->context->text('factor.link.title'),
            'linkText' => $this->context->text($matrix === null ? 'factor.link.text.plain' : 'factor.link.text'),
            'openLabel' => $this->context->text('factor.open'),
            'qr' => $matrix === null ? null : [
                'path' => QrCode::path($matrix),
                'side' => QrCode::side(count($matrix)),
                'label' => $this->context->text('factor.qr.label'),
            ],
            'copyLabel' => $this->context->text('factor.copy'),
            'copiedText' => $this->context->text('factor.copied'),
            'copyFailedText' => $this->context->text('factor.copy.failed'),
            'passcode' => $this->context->passcodeField(
                [
                    'id' => 'factor-code',
                    'name' => self::CODE_FIELD,
                    'labelKey' => 'factor.code.label',
                    'hintKey' => 'factor.code.hint',
                ],
                $notice !== null,
                $notice === null ? null : 'factor-notice',
            ) + ['invalid' => $notice !== null && $notice === $this->context->text('factor.code_mismatch')],
            'passwordInvalid' => $notice !== null && $notice === $this->context->text('factor.password_mismatch'),
            'confirmLabel' => $this->context->text('factor.confirm'),
            'passwordLabel' => $this->context->text('factor.password.label'),
            'passwordHint' => $this->context->text('factor.password.hint'),
            'removeLabel' => $this->context->text('factor.remove'),
        ];
    }

    /** Quanti codici di rientro restano; lo zero ha una frase sua. */
    private function remainingText(int $remaining): string
    {
        return $remaining === 0
            ? $this->context->text('factor.remaining.none')
            : $this->context->plural('factor.remaining', $remaining);
    }

    /**
     * La pagina con i codici di rientro, mostrata una volta sola.
     *
     * @param list<string> $codes
     */
    private function codesPage(array $codes): string
    {
        return Response::view(__DIR__ . '/../View/recovery-codes.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('codes.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('codes.intro'),
            'warning' => $this->context->text('codes.warning'),
            'codes' => $codes,
            'backLabel' => $this->context->text('codes.back.link'),
            'backPath' => Routes::PROFILE_SECOND_FACTOR,
        ]);
    }
}
