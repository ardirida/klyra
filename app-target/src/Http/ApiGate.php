<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Failure;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\ApiTokens;
use Wf\Data\EventLog;
use Wf\Security\ApiToken;
use Wf\Security\RateLimit;
use Wf\Security\Validator;

/**
 * Il custode dell'API pubblica, fra la chiamata e il suo controller.
 * Al posto di sessione e prova di provenienza vale una chiave nell'intestazione, con ambito e scadenza.
 */
final class ApiGate
{
    /** Versione dell'API, dichiarata in ogni risposta. */
    private const VERSION_HEADER = 'X-Klyra-Api-Version';
    private const VERSION = 'v1';

    /** Riceve il contesto della richiesta, da cui legge la chiave presentata. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La chiave con cui è entrata la chiamata, per segnarne l'uso alla fine. */
    private ?int $tokenId = null;

    /**
     * Autentica la chiamata e la porta nel suo ambito: null se può proseguire, altrimenti il rifiuto.
     *
     * @param array<string, mixed> $route
     */
    public function admit(array $route, int $now): ?Response
    {
        $limit = $this->context->rateLimit();
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];

        if ($limit->wait(RateLimit::API, $subjects, $now) > 0) {
            return $this->refuse(Response::STATUS_TOO_MANY_REQUESTS, Failure::TOO_MANY_REQUESTS, 'api.error.throttled', 'Chiamata durante il blocco per troppi tentativi.', null);
        }

        $found = $this->token($limit, $subjects, $now);

        if ($found instanceof Response) {
            return $found;
        }

        $granted = ApiToken::read($found['scopes']);
        $required = (string) ($route['scope'] ?? '');

        if ($required !== '' && !ApiToken::allows($granted, $required)) {
            return $this->refuse(Response::STATUS_FORBIDDEN, Failure::API_FORBIDDEN, 'api.error.forbidden', 'Chiave fuori ambito per ' . $required . '.', $found['id']);
        }

        $limit->clear(RateLimit::API, $subjects);
        $this->context->asApiClient($found['user'], $found['workspace'], $granted);
        $this->tokenId = $found['id'];

        return $this->validate($route);
    }

    /**
     * La chiave presentata e valida, oppure il rifiuto. Ogni rifiuto conta un tentativo fallito.
     *
     * @param array<string, string> $subjects
     * @return array{id: int, user: int, workspace: int, scopes: string, expires: int, revoked: bool, active: bool}|Response
     */
    private function token(RateLimit $limit, array $subjects, int $now): array|Response
    {
        $presented = ApiToken::presented($this->context->authorization());

        if ($presented === null) {
            $limit->fail(RateLimit::API, $subjects, $now);

            return $this->refuse(Response::STATUS_UNAUTHORIZED, Failure::API_UNAUTHORIZED, 'api.error.unauthorized', 'Chiamata senza una chiave nella forma attesa.', null);
        }

        $tokens = new ApiTokens($this->context->database());
        $found = $this->foundToken($tokens, $presented);

        if ($found === null || $found['revoked'] || !$found['active']) {
            $limit->fail(RateLimit::API, $subjects, $now);

            return $this->refuse(Response::STATUS_UNAUTHORIZED, Failure::API_UNAUTHORIZED, 'api.error.unauthorized', 'Chiave sconosciuta, revocata o di un conto non attivo.', $found['id'] ?? null);
        }

        if ($found['expires'] <= $now) {
            $limit->fail(RateLimit::API, $subjects, $now);

            return $this->refuse(Response::STATUS_UNAUTHORIZED, Failure::API_TOKEN_EXPIRED, 'api.error.expired', 'Chiave scaduta.', $found['id']);
        }

        return $found;
    }

    /**
     * Segna l'uso riuscito della chiave e mette sulla risposta le intestazioni dell'API.
     *
     * @param array<string, mixed> $route
     */
    public function finish(Response $response, array $route, int $now): Response
    {
        if ($this->tokenId !== null) {
            $identity = $this->context->apiMembership()?->userId;
            (new ApiTokens($this->context->database()))->touch($this->tokenId, $now);
            $this->context->events()->record(ApiTokens::USE_EVENT, EventLog::SUCCESS, $identity, $this->tokenId);
            $this->context->logger()->write(Logger::INFO, ApiTokens::USE_EVENT, 'success', 'Chiamata dell\'API riuscita.', $identity);
        }

        return $this->headed($response, $route);
    }

    /** Applica lo schema della rotta: null se va bene, altrimenti il rifiuto. */
    private function validate(array $route): ?Response
    {
        $checked = Validator::check(
            $this->context->schemaFor((string) $route['controller'], (string) $route['action']),
            [Validator::QUERY => $this->context->rawQuery(), Validator::FORM => [], Validator::FILES => []],
        );

        if ($checked['refused'] !== []) {
            $this->context->logger()->write(Logger::WARNING, 'input.validate', 'denied', 'Chiamata dell\'API fuori dallo schema: ' . implode(' ', $checked['refused']) . '.');

            return Failure::json(Response::STATUS_UNPROCESSABLE_CONTENT, Failure::INVALID_INPUT, ['title' => $this->context->text('api.error.invalid.title'), 'text' => $this->context->text('api.error.invalid.text'), 'reference' => $this->context->logger()->correlation()]);
        }

        $this->context->accept($checked['values']);

        return null;
    }

    /** Le intestazioni dell'API: la versione sempre, la dismissione quando la rotta ne ha una. */
    private function headed(Response $response, array $route): Response
    {
        $headers = [self::VERSION_HEADER => self::VERSION];
        $sunset = $route['sunset'] ?? null;

        if (is_string($sunset) && \Wf\Domain\CalendarDate::valid($sunset)) {
            $headers['Deprecation'] = 'true';
            $headers['Sunset'] = gmdate('D, d M Y H:i:s', \Wf\Security\Session::moment($sunset . ' 00:00:00')) . ' GMT';
        }

        return $response->withHeaders($headers);
    }

    /**
     * Un rifiuto dell'API, con codice stabile e correlazione.
     *
     * Il registro delle azioni racconta che cosa succede alle chiavi di qualcuno, quindi riceve solo i rifiuti di una chiave
     * conosciuta. Chi bussa senza lascia una riga nel registro tecnico, che ruota, e a contarlo pensa il blocco.
     */
    private function refuse(int $status, string $code, string $textKey, string $detail, ?int $tokenId): Response
    {
        $identity = $this->context->apiMembership()?->userId;
        $this->context->logger()->write(Logger::WARNING, ApiTokens::DENY_EVENT, 'denied', $detail, $identity);

        if ($tokenId !== null) {
            $this->context->events()->record(ApiTokens::DENY_EVENT, EventLog::DENIED, $identity, $tokenId);
        }

        $response = Failure::json(
            $status,
            $code,
            [
                'title' => $this->context->text($textKey . '.title'),
                'text' => $this->context->text($textKey . '.text'),
                'reference' => $this->context->logger()->correlation(),
            ],
            [],
            $status === Response::STATUS_UNAUTHORIZED ? ['WWW-Authenticate' => 'Bearer'] : [],
        );

        return $response->withHeaders([self::VERSION_HEADER => self::VERSION]);
    }

    /**
     * La riga della chiave presentata. Se la chiave d'installazione in vigore non la trova si provano quelle
     * ritirate,
     * e la prima chiamata riscrive l'impronta con la chiave nuova.
     *
     * @return array<string, mixed>|null
     */
    private function foundToken(ApiTokens $tokens, string $presented): ?array
    {
        $current = ApiToken::fingerprint($presented, $this->context->key());
        $found = $tokens->find($current);

        if ($found !== null) {
            return $found;
        }

        foreach ($this->context->retiredKeys() as $retired) {
            $found = $tokens->find(ApiToken::fingerprint($presented, $retired));

            if ($found !== null) {
                $tokens->rehash((int) $found['id'], $current);

                return $found;
            }
        }

        return null;
    }
}
