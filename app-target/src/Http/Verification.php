<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Data\Users;
use Wf\Security\Destination;
use Wf\Security\Password;
use Wf\Security\RateLimit;
use Wf\Security\Token;
use Wf\View\Component;

/**
 * Il collegamento che conferma un indirizzo, ultimo passo della registrazione.
 *
 * Non apre una sessione, perché il collegamento viaggia in chiaro. Chiede la password scelta alla
 * registrazione: un'altra iscrizione con lo stesso indirizzo potrebbe averla riscritta prima del clic.
 */
final class Verification
{
    use LinkPage;

    /** L'evento nel registro tecnico. */
    private const EVENT = 'signup.confirm';

    /** Il campo della password scelta alla registrazione. */
    public const PASSWORD_FIELD = 'password';

    /** Riceve il contesto della richiesta: da lì vengono configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'apertura del collegamento. Chi è già dentro va alla pagina iniziale senza consumarlo. */
    public function confirm(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $presented = Token::presented($this->context->query(Routes::TOKEN));

        if ($presented === null) {
            return $this->refuse('Collegamento di conferma senza un valore utilizzabile.');
        }

        $holder = (new Tokens($this->context->database()))->holderOf(
            Token::fingerprint($presented),
            Token::EMAIL_VERIFY,
            $this->context->now(),
        );

        if ($holder === null) {
            return $this->refuse('Collegamento di conferma scaduto, già usato o sconosciuto.');
        }

        return Response::html(Response::STATUS_OK, $this->askPage($presented, null));
    }

    /**
     * L'invio che conferma davvero. La password si controlla prima di consumare il collegamento,
     * e i tentativi sbagliati si contano sull'origine come nell'accesso.
     */
    public function submit(): Response
    {
        if ($this->context->session() !== null) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Destination::FALLBACK);
        }

        $presented = Token::presented($this->context->segment());

        if ($presented === null) {
            $this->context->events()->record(Signup::CONFIRM_EVENT, EventLog::DENIED);

            return $this->refuse('Invio di conferma senza un valore utilizzabile.');
        }

        $database = $this->context->database();
        $tokens = new Tokens($database);
        $now = $this->context->now();
        $holder = $tokens->holderOf(Token::fingerprint($presented), Token::EMAIL_VERIFY, $now);

        if ($holder === null) {
            return $this->refuse('Collegamento di conferma scaduto, già usato o sconosciuto.');
        }

        $limit = $this->context->rateLimit();
        $origin = [RateLimit::ORIGIN => $this->context->originPrint()];

        if ($limit->wait(RateLimit::SIGN_IN, $origin, $now) > 0) {
            $this->context->logger()->write(Logger::WARNING, self::EVENT, 'denied', 'Conferma durante il blocco dei tentativi.', $holder);

            return Response::html(
                Response::STATUS_TOO_MANY_REQUESTS,
                $this->askPage($presented, $this->context->text('verify.link.password.blocked')),
            );
        }

        $password = $this->context->form(self::PASSWORD_FIELD) ?? '';
        $stored = (new Users($database))->credentialOf($holder);

        if (!Password::withinLimit($password) || $stored === null || !Password::verify($password, $stored, $this->context->pepper())) {
            $limit->fail(RateLimit::SIGN_IN, $origin, $now);
            $this->context->logger()->write(Logger::WARNING, self::EVENT, 'denied', 'Conferma con una password diversa da quella del conto in attesa.', $holder);
            $this->context->events()->record(Signup::CONFIRM_EVENT, EventLog::DENIED, $holder);

            return Response::html(
                Response::STATUS_UNPROCESSABLE_CONTENT,
                $this->askPage($presented, $this->context->text('verify.link.password.refused')),
            );
        }

        $signup = new Signup($database, $tokens, $this->context->events());
        $userId = $signup->confirm(
            Token::fingerprint($presented),
            Token::EMAIL_VERIFY,
            $now,
        );

        if ($userId === null) {
            return $this->refuse('Collegamento di conferma scaduto, già usato o sconosciuto.');
        }

        $this->context->logger()->write(Logger::INFO, self::EVENT, 'success', 'Indirizzo confermato.', $userId);

        return Response::html(
            Response::STATUS_OK,
            MessagePage::render($this->context, 'verify.done', Routes::SIGN_IN, 'verify.done.link'),
        );
    }

    /** La pagina del collegamento, con il campo della password. */
    private function askPage(string $token, ?string $notice): string
    {
        $actionPath = Routes::VERIFY . '/' . $token;

        return $this->linkPage('verify.link', $actionPath, null, Component::render(
            Component::FIELD,
            $this->context->attributesFor($actionPath, self::PASSWORD_FIELD) + [
                'id' => 'confirm-password',
                'name' => self::PASSWORD_FIELD,
                'label' => $this->context->text('verify.link.password.label'),
                'value' => '',
                'hint' => null,
                'error' => $notice,
                'required' => true,
                'disabled' => false,
                'options' => [],
            ],
        ));
    }

    /** Il rifiuto di un collegamento che non vale. Il motivo va solo nel registro, per non aiutare chi prova a caso. */
    private function refuse(string $detail): Response
    {
        $this->context->logger()->write(Logger::WARNING, self::EVENT, 'denied', $detail);

        return Response::html(
            Response::STATUS_OK,
            MessagePage::render($this->context, 'verify.failed', Routes::SIGN_IN, 'verify.failed.link'),
        );
    }
}
