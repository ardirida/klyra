<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\PasswordChange;
use Wf\Data\Users;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Password;
use Wf\Security\RateLimit;
use Wf\View\Component;

/**
 * Il proprio conto: il cambio della password, con la password corrente, la chiusura delle altre sessioni e un
 * messaggio al conto.
 */
final class Profile
{
    use CredentialCheck;
    use KeysChoice;
    use SecurityNotice;
    use WaitText;
    use PasswordCost;
    use OutcomeForm;

    public const CURRENT_FIELD = 'current_password';
    public const PASSWORD_FIELD = 'password';

    /** Il nome del cambio nel registro su file. */
    private const EVENT = PasswordChange::EVENT;

    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'profile.blocked.';

    /** L'identificativo dell'avviso di esito, che il campo della password nuova nomina. */
    private const NOTICE_ID = 'profile-notice';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'invio del modulo. */
    public function password(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);

        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->note('Cambio di password durante il blocco.');

            return $this->blocked($wait);
        }

        $owner = new Users($this->context->database());
        $problems = Password::problems($this->context->form(self::PASSWORD_FIELD) ?? '', null, [
            Authentication::localPart($owner->emailOf($identity)),
            $owner->nameOf($identity),
            'klyra',
        ]);

        if ($problems !== []) {
            $this->note('Password nuova non accettabile.');

            return $this->back(
                in_array(Password::TOO_COMMON, $problems, true) ? Routes::TOO_COMMON : Routes::INVALID,
            );
        }

        if (!$this->proven($identity, $this->context->form(self::CURRENT_FIELD) ?? '')) {
            return $this->refuse($limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now), $identity);
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return $this->apply($identity, $this->context->form(self::PASSWORD_FIELD) ?? '');
    }

    /** Scrive la password nuova e continua con l'identificativo di sessione che l'accompagna. */
    private function apply(int $userId, string $password): Response
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Cambio di password senza una sessione da sostituire.');
        }

        $hash = Password::hash($password, $this->cost(), $this->context->pepper());
        $identifier = $this->rotated($userId, $hash, (string) $session['id']);

        if ($identifier === null) {
            throw new ForbiddenError('Cambio di password su un conto non più utilizzabile.');
        }

        $this->context->replaceSession($identifier);

        $this->context->logger()->write(
            Logger::INFO,
            self::EVENT,
            'success',
            'Password cambiata dal proprio conto.',
            $userId,
        );

        return $this->back(Routes::CHANGED);
    }

    /** Il cambio con il suo avviso. Restituisce l'identificativo nuovo, o null se il conto non è utilizzabile. */
    private function rotated(int $userId, string $hash, string $sessionId): ?string
    {
        return $this->changeAndNotify($userId, 'email.password_changed', function () use ($userId, $hash, $sessionId): ?string {
            $database = $this->context->database();

            $this->revokeChosenKeys($userId);

            return (new PasswordChange(
                $database,
                $this->context->sessions(),
                new Users($database),
                $this->context->events(),
            ))->apply($userId, $hash, $sessionId, $this->context->now());
        });
    }

    /** La risposta a una password corrente sbagliata: il rifiuto, o il blocco appena nato. */
    private function refuse(int $wait, int $userId): Response
    {
        $this->context->events()->record(self::EVENT, EventLog::DENIED, $userId);
        $this->note('Password attuale non corrispondente.');

        return RateLimit::isBlock($wait) ? $this->blocked($wait) : $this->back(Routes::MISMATCH);
    }

    /** L'identità di chi chiede, controllata anche se la rotta la pretende già. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata del profilo raggiunta senza identità.');
        }

        return $identity;
    }

    /** L'avviso di esito di questa apertura, già reso. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::CHANGED => [Component::TONE_SUCCESS, 'notice.done', 'profile.changed'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'profile.mismatch'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'profile.invalid'],
            Routes::TOO_COMMON => [Component::TONE_DANGER, 'notice.failed', 'password.too_common'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return $this->toast($tone, $this->context->text($title), $this->context->text($text));
    }

    /**
     * Il messaggio di esito reso, con o senza un'attesa da far scorrere.
     *
     * @param ?array<string, string> $countdown
     */
    private function toast(string $tone, string $title, string $text, ?array $countdown = null): string
    {
        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => $tone,
            'title' => $title,
            'text' => $text,
            'countdown' => $countdown,
            'dismissible' => true,

            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** L'indirizzo a cui torna un invio: sempre una redirezione, così ricaricare non rimanda le password. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::PROFILE . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il rifiuto per troppi tentativi, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait): Response
    {
        $notice = $this->toast(
            Component::TONE_DANGER,
            $this->context->text('notice.failed'),
            $this->waitText($wait),
            Countdown::declare($this->context, $wait, Routes::PROFILE_PASSWORD),
        );

        return Response::html(Response::STATUS_TOO_MANY_REQUESTS, $this->page($notice), ['Retry-After' => (string) $wait]);
    }

    /** Registra un rifiuto di questa schermata. */
    private function note(string $detail): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::EVENT,
            'denied',
            $detail,
            $this->context->identity(),
        );
    }

    /** La schermata, con o senza un avviso. */
    private function page(?string $notice): string
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Schermata del profilo costruita senza una sessione.');
        }
        $this->context->streamHead();

        return Response::view(__DIR__ . '/../View/profile.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('profile.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('profile.intro'),
            'currentLabel' => $this->context->text('profile.current.label'),
            'currentInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::MISMATCH),
            'password' => [
                'invalid' => $notice !== null && in_array($notice, [$this->noticeFor(Routes::INVALID), $this->noticeFor(Routes::TOO_COMMON)], true),
            ] + $this->context->passwordChoice(
                [
                    'id' => 'profile-password',
                    'name' => self::PASSWORD_FIELD,
                    'labelKey' => 'profile.password.label',
                    'hintKey' => 'profile.password.hint',
                ],
                false,
                $notice !== null && in_array($notice, [$this->noticeFor(Routes::INVALID), $this->noticeFor(Routes::TOO_COMMON)], true) ? self::NOTICE_ID : null,
            ),
            'keysChoice' => $this->keysChoice($this->identity(), 'profile'),
            'submitLabel' => $this->context->text('profile.submit'),
            'submittingLabel' => $this->context->text('profile.submitting'),
            'backLabel' => $this->context->text('profile.back.link'),
            'backPath' => Routes::HOME,
            'factorLabel' => $this->context->text('profile.factor.link'),
            'factorPath' => Routes::PROFILE_SECOND_FACTOR,
            'keysLabel' => $this->context->text('profile.keys.link'),
            'keysPath' => Routes::PROFILE_PASSKEYS,
            'sessionsLabel' => $this->context->text('profile.sessions.link'),
            'sessionsPath' => Routes::SESSIONS,
            'activityLabel' => $this->context->text('profile.activity.link'),
            'activityPath' => Routes::ACTIVITY,
            'settingsLabel' => $this->context->text('profile.settings.link'),
            'settingsPath' => Routes::SETTINGS,
            'actionPath' => Routes::PROFILE_PASSWORD,
            'notice' => $notice,
            'token' => Csrf::tokenFor((string) $session['id'], $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'currentField' => self::CURRENT_FIELD,
            'passwordMax' => Password::MAX_LENGTH,
            'username' => (new Users($this->context->database()))->emailOf($this->identity()),
        ]);
    }
}
