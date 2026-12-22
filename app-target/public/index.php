<?php
declare(strict_types=1);

/**
 * Il front controller: unico punto di ingresso e punto di composizione delle dipendenze.
 * L'ordine conta: gestore degli errori, configurazione, controlli sulla richiesta, poi il codice.
 */

// La radice: un livello sopra se la radice servita è public/, altrimenti qui.
$appRoot = is_file(__DIR__ . '/src/Core/ClassMap.php') ? __DIR__ : dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

date_default_timezone_set('UTC');

$trace = Wf\Core\Trace::begin();

/** @var array<string, string> $text */
$text = require $appRoot . '/src/View/text/' . Wf\Core\Language::DEFAULT . '.php';

$errorView = $appRoot . '/src/View/errors/error.php';

// Il gestore degli errori per primo: vale anche per i fallimenti prima della configurazione.

$release = Wf\Core\Release::read(__DIR__ . '/version.txt');

$logger = new Wf\Core\Logger(
    $appRoot . '/var/log',
    $release?->revision ?? Wf\Core\Logger::UNKNOWN_REVISION,
    Wf\Core\Logger::newCorrelation(),
    Wf\Core\Inbound::origin($_SERVER),
    Wf\Core\Logger::serverIdFrom($_SERVER),
);

/** La risposta di un errore, sempre con l'identificatore di correlazione. */
$page = static function (
    Throwable $error,
    int $status,
    ?string $reference,
    array $headers = [],
    ?string $code = null,
) use ($errorView, $text, $logger): Wf\Core\Response {
    $unavailable = $error instanceof Wf\Core\DependencyError;

    if (Wf\Core\Inbound::asksData($_SERVER)) {
        return Wf\Core\Failure::json(
            $status,
            $code ?? Wf\Core\Failure::codeOf($status),
            [
                'title' => $text[$unavailable ? Wf\View\ErrorPage::UNAVAILABLE_TITLE : 'error.' . $status . '.title'],
                'text' => $text[$unavailable ? Wf\View\ErrorPage::UNAVAILABLE_TEXT : 'error.' . $status . '.text'],
                'reference' => $logger->correlation(),
            ],
            [],
            $headers,
        );
    }

    $fromAddress = $status === Wf\View\ErrorPage::INVALID
        && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET';

    $content = $unavailable
        ? Wf\View\ErrorPage::unavailable($reference, $text, $_COOKIE)
        : Wf\View\ErrorPage::content(
            $status,
            $reference,
            $text,
            $_COOKIE,
            [
                'configKeys' => $error instanceof Wf\Core\InvalidConfig ? $error->keys() : null,
                'listPath' => $fromAddress ? Wf\Core\Router::path((string) ($_SERVER['REQUEST_URI'] ?? '/')) : null,
            ],
        );

    return Wf\Core\Response::html($status, Wf\Core\Response::view($errorView, $content), $headers);
};

/** Un rifiuto previsto, che non passa dal gestore centrale. */
$refusal = (static fn(int $status, array $headers = [], ?string $code = null): Wf\Core\Response => $page(new RuntimeException(), $status, null, $headers, $code));

$security = Wf\Core\SecurityHeaders::generate(static fn (): string => Wf\View\Asset::inlineStyleSource());

$handler = new Wf\Core\ErrorHandler($logger, $appRoot, $page, $security);
$handler->activate();

// Senza configurazione si mostra che l'applicazione non è installata; un sigillo che non si apre è un guasto.
$secrets = Wf\Core\Secrets::locate($appRoot . '/config');

if ($secrets === null) {
    $refusal(Wf\Core\Response::STATUS_SERVICE_UNAVAILABLE)->send($security);

    return;
}

$config = $secrets->configuration();

Wf\Core\Logger::verbose($config->flag(Wf\Core\ConfigSchema::APP_DEVELOPMENT));

// L'host si confronta con l'elenco ammesso, prima di ogni connessione.
$host = Wf\Core\Inbound::host($_SERVER);

if ($host === null || !$config->hostAllowed($host)) {
    $logger->write(Wf\Core\Logger::WARNING, 'inbound.host', 'denied', 'Host fuori dalla allowlist.');
    $refusal(Wf\Core\Response::STATUS_BAD_REQUEST)->send($security);

    return;
}

// La forzatura di HTTPS: si reindirizza al base URL, mai all'header Host.
$baseUrl = $config->text(Wf\Core\ConfigSchema::APP_BASE_URL);

Wf\Core\Url::mount($baseUrl);

$scheme = Wf\Core\Inbound::scheme($_SERVER, $config->items(Wf\Core\ConfigSchema::APP_ALLOWED_PROXIES));

if ($scheme !== Wf\Core\Inbound::declaredScheme($baseUrl)) {
    $target = Wf\Core\Inbound::target($baseUrl, (string) ($_SERVER['REQUEST_URI'] ?? '/'));
    Wf\Core\Response::redirect(Wf\Core\Response::STATUS_MOVED_PERMANENTLY, $target)->send($security);

    return;
}

// La dimensione si controlla prima di leggere il corpo.
$oversize = Wf\Core\Inbound::oversize($_SERVER, $_GET, $_POST, $_FILES);

if ($oversize !== null) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        'input.size',
        'denied',
        'Richiesta oltre i limiti dimensionali dichiarati: ' . $oversize . '.',
    );

    $refused = $refusal(Wf\View\ErrorPage::TOO_LARGE, [], Wf\Core\Failure::TOO_LARGE);

    $refused->send($security);

    return;
}

// Un parametro ripetuto si rifiuta: non decide chi manda quale valore vale.
if (Wf\Core\Inbound::collapsed($_SERVER, $_GET)) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        'input.address',
        'denied',
        'Indirizzo con parametri ripetuti o assorbiti l\'uno nell\'altro.',
    );

    $refusal(Wf\View\ErrorPage::INVALID, [], Wf\Core\Failure::INVALID_INPUT)->send($security);

    return;
}

set_time_limit($config->number(Wf\Core\ConfigSchema::APP_MAX_TIME_SECONDS));

// L'orologio si legge una volta sola.
$now = time();

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = Wf\Core\Url::strip(Wf\Core\Router::path((string) ($_SERVER['REQUEST_URI'] ?? '/')));

if ($path === null) {
    $logger->write(Wf\Core\Logger::WARNING, 'route.base', 'missing', 'Richiesta fuori dal percorso di base dichiarato.');
    $refusal(Wf\Core\Response::STATUS_NOT_FOUND)->send($security);

    return;
}

// La chiusura per manutenzione, prima del resto.
$maintenance = Wf\Core\Maintenance::read($appRoot . '/config');

if (
    $maintenance !== null
    && !Wf\Core\Maintenance::verifying(
        $path,
        static fn (): bool => Wf\Security\Trigger::authorised($_SERVER, $config->text(Wf\Core\ConfigSchema::SECURITY_TRIGGER_SECRET)),
    )
) {
    $remaining = $maintenance->remaining($now);
    $wait = Wf\Core\Maintenance::retryAfter($remaining);

    $logger->write(
        Wf\Core\Logger::WARNING,
        Wf\Core\Maintenance::EVENT,
        'refused',
        'Richiesta non servita: la chiusura annunciata è in vigore.',
    );

    $closed = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\Core\Maintenance::STATUS,
            Wf\Core\Maintenance::REASON,
            [
                'title' => $text[Wf\Core\Maintenance::TITLE_TEXT],
                'text' => Wf\View\ErrorPage::maintenanceText($remaining, $text),
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => $wait],
            ['Retry-After' => (string) $wait],
        )
        : Wf\Core\Response::html(
            Wf\Core\Maintenance::STATUS,
            Wf\Core\Response::view($errorView, Wf\View\ErrorPage::maintenance($remaining, $text, $_COOKIE)),
            ['Retry-After' => (string) $wait],
        );

    $closed->send($security);

    return;
}

// La sola lettura rifiuta gli invii.
if (Wf\Core\Maintenance::readOnly($appRoot . '/config') && Wf\Core\Maintenance::refusesWrite($method)) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        Wf\Core\Maintenance::READ_ONLY_EVENT,
        'refused',
        'Invio non servito: la sola lettura è in vigore.',
    );

    $frozen = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\Core\Maintenance::STATUS,
            Wf\Core\Maintenance::READ_ONLY_REASON,
            [
                'title' => $text[Wf\Core\Maintenance::READ_ONLY_TITLE_TEXT],
                'text' => $text[Wf\Core\Maintenance::READ_ONLY_TEXT],
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => Wf\Core\Maintenance::MIN_RETRY_SECONDS],
            ['Retry-After' => (string) Wf\Core\Maintenance::MIN_RETRY_SECONDS],
        )
        : Wf\Core\Response::html(
            Wf\Core\Maintenance::STATUS,
            Wf\Core\Response::view($errorView, Wf\View\ErrorPage::readOnly($text, $_COOKIE)),
            ['Retry-After' => (string) Wf\Core\Maintenance::MIN_RETRY_SECONDS],
        );

    $frozen->send($security);

    return;
}

$trace->mark('bootstrap');

$switches = Wf\Core\RouteSwitches::fromConfig($config);
$table = Wf\Core\Routes::withoutDisabled(Wf\Core\Routes::table($switches), $switches);

$route = Wf\Core\Router::resolve($table, $method, $path);

// Un percorso fuori tabella non apre connessioni.
if ($route === null) {
    $allowed = Wf\Core\Router::methods($table, $path);

    if ($allowed !== []) {
        $logger->write(Wf\Core\Logger::WARNING, 'route.method', 'denied', 'Metodo non ammesso per il percorso.');
        $refusal(Wf\Core\Response::STATUS_METHOD_NOT_ALLOWED, ['Allow' => implode(', ', $allowed)])->send($security);

        return;
    }

    $logger->write(Wf\Core\Logger::WARNING, 'route.resolve', 'missing', 'Percorso fuori dalla tabella delle rotte.');
    $refusal(Wf\Core\Response::STATUS_NOT_FOUND)->send($security);

    return;
}

// L'innesco delle attività: un segreto al posto della sessione, e un 404 identico se manca.
if (
    Wf\Core\Routes::needsSecret($route['permission'])
    && !Wf\Security\Trigger::authorised($_SERVER, $config->text(Wf\Core\ConfigSchema::SECURITY_TRIGGER_SECRET))
) {
    $logger->write(Wf\Core\Logger::WARNING, 'schedule.trigger', 'denied', 'Innesco senza il segreto atteso.');
    $refusal(Wf\Core\Response::STATUS_NOT_FOUND)->send($security);

    return;
}

$segment = Wf\Core\Router::segment($route, $path);

$trace->mark('route');

$load = new Wf\Core\Load($appRoot . '/var/cache', $logger, $now);

$schemas = Wf\Http\Composition::schemas($appRoot);

$language = Wf\Core\Language::normalise($config->text(Wf\Core\ConfigSchema::APP_LANGUAGE));
$catalogFile = $appRoot . '/src/View/text/' . $language . '.php';

if ($language !== Wf\Core\Language::DEFAULT && is_file($catalogFile)) {
    /** @var array<string, string> $text */
    $text = require $catalogFile;
}

$catalog = new Wf\View\Text($text, strict: false, logger: $logger);

// Il corpo grezzo solo per le rotte di raccolta dei rilievi, con il tetto ripetuto sulla lettura.
$declaredType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
$carriesReport = str_starts_with($declaredType, 'application/csp-report')
    || str_starts_with($declaredType, 'application/reports+json');
$body = $route['permission'] === Wf\Core\Routes::COLLECTION && $carriesReport
    ? (string) file_get_contents('php://input', false, null, 0, Wf\Core\Inbound::MAX_BODY_BYTES)
    : '';

$boot = ['config' => $config, 'secrets' => $secrets, 'logger' => $logger, 'release' => $release, 'text' => $catalog];
$context = Wf\Http\Composition::context($appRoot, $boot, $table, [
    'now' => $now,
    'form' => $_POST,
    'files' => $_FILES,
    'query' => $_GET,
    'cookies' => $_COOKIE,
    'server' => $_SERVER,
    'segment' => $segment,
    'path' => $path,
    'body' => $body,
    'nonce' => $security->nonce(),
    'security' => $security,
]);

$trace->mark('context');

// La traccia si consegna alla chiusura, comunque finisca la richiesta.
/** @var int|null $consigned il codice della risposta consegnata, scritto dalla consegna in fondo al file */
$consigned = null;

/** Le misure di ogni richiesta servita, sonde escluse. */
$measureServed = static function (int $status, float $total, ?int $budget, array $profile) use ($trace, $context, $route, $logger, $load, $now, $method): void {
    if (Wf\Core\Routes::isProbe($route)) {
        return;
    }

    Wf\Http\Metrics::record($context, (string) $route['path'], $status, (int) round($total), $profile['statements']);
    $load->record((int) round($total));

    Wf\Http\Metrics::cache($context, (string) $route['path'], $context->cache()->answers());

    $context->slowest()->consider(Wf\Core\Slowest::record(
        $now,
        [
            'method' => $method,
            'route' => (string) $route['path'],
            'status' => $status,
            'correlation' => $logger->correlation(),
        ],
        [
            'totalMillis' => $total,
            'budgetMillis' => $budget,
            'queryMillis' => $profile['millis'],
            'statements' => $profile['statements'],
        ],
        $trace->phases(),
    ));
};

$traceSampled = static function (int $status, float $total, ?int $budget, array $profile) use ($trace, $logger): void {
    $peak = memory_get_peak_usage(true);

    if (!Wf\Core\Trace::sampled($budget, $total, $status, $peak)) {
        return;
    }

    $logger->write(
        Wf\Core\Logger::WARNING,
        Wf\Core\Trace::EVENT,
        Wf\Core\Trace::outcome($budget, $total, $status),
        Wf\Core\Trace::detail($trace->phases(), $profile['statements'], $profile['millis'], $total, $budget, $peak),
    );
};

register_shutdown_function(static function () use ($trace, $context, $route, $load, $handler, $measureServed, $traceSampled, &$consigned): void {
    $status = $consigned ?? $handler->handledStatus() ?? http_response_code();
    $status = is_int($status) ? $status : Wf\Core\Response::STATUS_OK;
    $budget = Wf\Core\Routes::budgetOf((string) $route['budget']);
    $total = $trace->millis();

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $profile = $context->queryProfile();

    $load->leave();
    $measureServed($status, $total, $budget, $profile);
    $traceSampled($status, $total, $budget, $profile);
});

// Le sonde rispondono prima di sessione e conteggio.
if (Wf\Core\Routes::isProbe($route)) {
    $probe = new Wf\Http\Status($context);
    $answer = $probe->{(string) $route['action']}();

    if (!$answer instanceof Wf\Core\Response) {
        throw new RuntimeException('La sonda non ha restituito una risposta.');
    }

    $answer->send($security);

    return;
}

// Sotto carico le rotte rinviabili ricevono un rifiuto temporaneo.
if ($load->shed($route, Wf\Core\Inbound::prepared($_SERVER))) {
    $retryAfter = ['Retry-After' => (string) Wf\Core\Load::RETRY_AFTER_SECONDS];

    $shed = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\View\ErrorPage::OVERLOADED,
            Wf\Core\Failure::OVERLOADED,
            [
                'title' => $text['error.overloaded.title'],
                'text' => $text['error.overloaded.text'],
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => Wf\Core\Load::RETRY_AFTER_SECONDS],
            $retryAfter,
        )
        : Wf\Core\Response::html(
            Wf\View\ErrorPage::OVERLOADED,
            Wf\Core\Response::view($errorView, Wf\View\ErrorPage::overloaded($text, $_COOKIE)),
            $retryAfter,
        );

    $shed->send($security);

    return;
}

// Una rotta costosa ha un tetto suo di esecuzioni contemporanee.
if (!$load->enter($route, (int) $config->number(Wf\Core\ConfigSchema::APP_WORKERS))) {
    $busyAfter = ['Retry-After' => (string) Wf\Core\Load::RETRY_AFTER_SECONDS];

    $busy = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\View\ErrorPage::OVERLOADED,
            Wf\Core\Failure::OVERLOADED,
            [
                'title' => $text['error.overloaded.title'],
                'text' => $text['error.overloaded.text'],
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => Wf\Core\Load::RETRY_AFTER_SECONDS],
            $busyAfter,
        )
        : Wf\Core\Response::html(
            Wf\View\ErrorPage::OVERLOADED,
            Wf\Core\Response::view($errorView, Wf\View\ErrorPage::overloaded($text, $_COOKIE)),
            $busyAfter,
        );

    $busy->send($security);

    return;
}

// L'identità: chiave dell'API, oppure sessione aperta solo se il cookie ha una forma plausibile.
if (Wf\Core\Routes::isApi($route['permission'])) {
    $gate = new Wf\Http\ApiGate($context);
    $refusal = $gate->admit($route, $now);

    if ($refusal !== null) {
        $refusal->send($security);

        return;
    }

    $apiUser = $context->apiMembership()?->userId;
    $apiWait = $context->throttle()->check(
        (string) $route['limit'],
        Wf\Security\Throttle::subjects(
            $apiUser === null ? null : $context->userPrint($apiUser),
            $context->originPrint(),
            $context->networkPrint(),
        ),
        $now,
        $apiUser,
    );

    if ($apiWait > 0) {
        $logger->write(
            Wf\Core\Logger::WARNING,
            Wf\Security\Throttle::DENY_EVENT,
            'denied',
            'Chiamata dell\'API oltre la frequenza ammessa per questa classe di rotta.',
            $apiUser,
        );

        Wf\Core\Failure::json(
            Wf\Core\Response::STATUS_TOO_MANY_REQUESTS,
            Wf\Core\Failure::TOO_MANY_REQUESTS,
            [
                'title' => $text['error.429.title'],
                'text' => $catalog->t(
                    Wf\Security\Throttle::waitKey($apiWait),
                    [Wf\Security\Throttle::NUMBER => Wf\Security\RateLimit::minutesOf($apiWait)],
                ),
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => $apiWait],
            ['Retry-After' => (string) $apiWait],
        )->send($security);

        return;
    }

    $class = (string) $route['controller'];
    $action = (string) $route['action'];
    $answer = (method_exists($class, 'from') ? $class::from($context) : new $class($context))->{$action}();

    $gate->finish($answer, $route, $now)->send($security);

    return;
}

$presented = Wf\Security\SessionCookie::presented($_COOKIE);
$session = $context->session();

/** Il cookie di sessione si scrive una volta sola per risposta. */
$writeSessionCookie = static function () use ($context, $presented, $session, $now): void {
    if ($presented === null) {
        return;
    }

    $alive = $session !== null && !$context->sessionEnded();

    Wf\Core\Response::cookie(
        Wf\Security\SessionCookie::NAME,
        $alive ? $context->sessionIdentifier($presented) : '',
        $alive
            ? Wf\Security\SessionCookie::options(Wf\Security\SessionCookie::expiry(
                (int) $session['expires'],
                $now + Wf\Security\Session::IDLE_SECONDS,
            ))
            : Wf\Security\SessionCookie::clearingOptions($now),
    );
};

$identity = $context->identity();

// La prova anti-CSRF, poi l'origine: lo stesso rifiuto per tutte e due.
if ($route['csrf'] === true) {
    $ticket = Wf\Security\FormTicket::presented($context->cookies());
    $subject = $route['permission'] === Wf\Core\Routes::OPEN && $ticket !== null
        ? Wf\Security\FormTicket::fingerprint($ticket)
        : $context->csrfSubject();
    $expected = $subject === null
        ? null
        : Wf\Security\Csrf::tokenFor($subject, $config->text(Wf\Core\ConfigSchema::SECURITY_ENCRYPTION_KEY));

    $elsewhere = Wf\Core\Inbound::foreignOrigin($_SERVER, $scheme . '://' . Wf\Core\Inbound::authority($_SERVER));

    if (
        $elsewhere
        || $expected === null
        || !Wf\Security\Csrf::matches($expected, Wf\Security\Csrf::presented($_POST, $_SERVER))
    ) {
        $logger->write(
            Wf\Core\Logger::WARNING,
            $elsewhere ? 'origin.verify' : 'csrf.verify',
            'denied',
            $elsewhere
                ? 'Invio dichiarato in partenza da un altro sito.'
                : 'Invio senza prova di provenienza.',
        );

        if ($session !== null) {
            $context->events()->record(
                $elsewhere ? 'origin.verify' : 'csrf.verify',
                Wf\Data\EventLog::DENIED,
                $identity,
            );
        }

        $readable = Wf\Core\Router::resolve($table, 'GET', $path);
        $landing = $readable !== null && (string) $readable['path'] === $path ? $path : Wf\Security\Destination::FALLBACK;

        $refused = match (true) {
            $route['permission'] === Wf\Core\Routes::OPEN => Wf\Core\Response::redirect(
                Wf\Core\Response::STATUS_SEE_OTHER,
                Wf\Core\Router::link($route, $segment)
                    . '?' . Wf\Core\Routes::OUTCOME . '=' . Wf\Core\Routes::REFUSED,
            ),
            $session === null && !Wf\Core\Inbound::asksData($_SERVER) => Wf\Core\Response::redirect(
                Wf\Core\Response::STATUS_SEE_OTHER,
                Wf\Core\Routes::SIGN_IN
                    . '?' . Wf\Core\Routes::OUTCOME . '=' . Wf\Core\Routes::SESSION_EXPIRED
                    . '&' . Wf\Core\Routes::DESTINATION . '=' . rawurlencode($landing),
            ),
            $session === null => Wf\Core\Failure::json(
                Wf\Core\Response::STATUS_UNAUTHORIZED,
                Wf\Core\Failure::SESSION_REQUIRED,
                [
                    'title' => $text['error.401.title'],
                    'text' => $text['error.401.text'],
                    'reference' => $logger->correlation(),
                ],
            ),
            Wf\Core\Inbound::asksData($_SERVER) => Wf\Core\Failure::json(
                Wf\Core\Response::STATUS_FORBIDDEN,
                Wf\Core\Failure::CSRF_FAILED,
                [
                    'title' => $text['error.csrf.title'],
                    'text' => $text['error.csrf.text'],
                    'reference' => $logger->correlation(),
                ],
            ),
            default => Wf\Core\Response::html(Wf\Core\Response::STATUS_FORBIDDEN, Wf\Core\Response::view($errorView, [
                'title' => $text['error.csrf.title'],
                'text' => $text['error.csrf.text'],
                'actionPath' => Wf\Core\Routes::HOME,
                'actionLabel' => $text['error.action.home'],
            ] + Wf\View\ErrorPage::content(Wf\Core\Response::STATUS_FORBIDDEN, $logger->correlation(), $text, $_COOKIE))),
        };

        $writeSessionCookie();
        $refused->send($security);

        return;
    }

    // Su poche azioni irreversibili la prova deve essere ancora da spendere.
    if (
        Wf\Core\Routes::spendsProof($method, (string) $route['path'])
        && (new Wf\Security\SingleUse($context->counters()))->spent(
            (string) $route['path'],
            (string) Wf\Security\Csrf::presented($_POST, $_SERVER),
            $_POST,
            $now,
        )
    ) {
        $logger->write(
            Wf\Core\Logger::WARNING,
            'csrf.spend',
            'denied',
            'Invio critico ripetuto con una prova già spesa.',
            $identity,
        );
        $context->events()->record('csrf.spend', Wf\Data\EventLog::DENIED, $identity);

        $spent = Wf\Core\Inbound::asksData($_SERVER)
            ? Wf\Core\Failure::json(
                Wf\Core\Response::STATUS_CONFLICT,
                Wf\Core\Failure::PROOF_SPENT,
                [
                    'title' => $text['error.proof.title'],
                    'text' => $text['error.proof.text'],
                    'reference' => $logger->correlation(),
                ],
            )
            : Wf\Core\Response::html(Wf\Core\Response::STATUS_CONFLICT, Wf\Core\Response::view($errorView, [
                'title' => $text['error.proof.title'],
                'text' => $text['error.proof.text'],
                'actionPath' => Wf\Core\Routes::HOME,
                'actionLabel' => $text['error.action.home'],
            ] + Wf\View\ErrorPage::content(Wf\Core\Response::STATUS_CONFLICT, $logger->correlation(), $text, $_COOKIE)));

        $writeSessionCookie();
        $spent->send($security);

        return;
    }
}

// L'autorizzazione, a ogni richiesta.
if (Wf\Core\Routes::needsIdentity($route['permission']) && $identity === null) {
    $logger->write(Wf\Core\Logger::WARNING, 'route.authorize', 'denied', 'Rotta riservata senza identità.');

    $denial = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\Core\Response::STATUS_UNAUTHORIZED,
            Wf\Core\Failure::SESSION_REQUIRED,
            [
                'title' => $text['error.401.title'],
                'text' => $text['error.401.text'],
                'reference' => $logger->correlation(),
            ],
        )
        : Wf\Core\Response::redirect(
            Wf\Core\Response::STATUS_SEE_OTHER,
            Wf\Core\Routes::SIGN_IN . '?' . Wf\Core\Routes::DESTINATION . '=' . rawurlencode($path),
        );

    $writeSessionCookie();
    $denial->send($security);

    return;
}

// Senza secondo fattore in vigore, e senza esenzione, non si va oltre la schermata che lo accende.
if (
    $identity !== null
    && Wf\Core\Routes::needsIdentity($route['permission'])
    && !$context->secondFactorSettled()
    && !Wf\Core\Routes::duringSecondFactorSetup($method, $path)
) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        'route.second_factor',
        'denied',
        'Richiesta di un conto senza secondo fattore in vigore.',
        $identity,
    );

    $missing = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\Core\Response::STATUS_FORBIDDEN,
            Wf\Core\Failure::SECOND_FACTOR_REQUIRED,
            [
                'title' => $text['error.second_factor.title'],
                'text' => $text['error.second_factor.text'],
                'reference' => $logger->correlation(),
            ],
        )
        : Wf\Core\Response::redirect(Wf\Core\Response::STATUS_SEE_OTHER, Wf\Core\Routes::PROFILE_SECOND_FACTOR);

    $writeSessionCookie();
    $missing->send($security);

    return;
}

// Mentre si guarda lo spazio con gli occhi di un altro, niente cambia.
if ($identity !== null && Wf\Core\Routes::needsIdentity($route['permission'])) {
    $observed = $context->impersonation();

    if ($observed !== null && !Wf\Security\Impersonation::permits($method, $path)) {
        $logger->write(
            Wf\Core\Logger::WARNING,
            Wf\Security\Impersonation::REFUSE_EVENT,
            'denied',
            'Invio rifiutato: era in corso un\'osservazione dello spazio con gli occhi di un altro.',
            $identity,
        );
        $context->events()->record(
            Wf\Security\Impersonation::REFUSE_EVENT,
            Wf\Data\EventLog::DENIED,
            $identity,
            $observed['user'],
        );

        $readOnly = Wf\Core\Inbound::asksData($_SERVER)
            ? Wf\Core\Failure::json(
                Wf\Core\Response::STATUS_FORBIDDEN,
                Wf\Core\Failure::IMPERSONATION_READ_ONLY,
                [
                    'title' => $text['error.impersonation.title'],
                    'text' => $text['error.impersonation.text'],
                    'reference' => $logger->correlation(),
                ],
            )
            : Wf\Core\Response::html(Wf\Core\Response::STATUS_FORBIDDEN, Wf\Core\Response::view($errorView, [
                'title' => $text['error.impersonation.title'],
                'text' => $text['error.impersonation.text'],
                'actionPath' => Wf\Core\Routes::HOME,
                'actionLabel' => $text['error.action.home'],
            ] + Wf\View\ErrorPage::content(Wf\Core\Response::STATUS_FORBIDDEN, $logger->correlation(), $text, $_COOKIE)));

        $writeSessionCookie();
        $readOnly->send($security);

        return;
    }
}

// I limiti di frequenza, dopo l'autorizzazione e prima dello schema.
$trace->mark('identity');

$limit = (string) $route['limit'];
$wait = $context->throttle()->check(
    $limit,
    Wf\Security\Throttle::subjects(
        $identity === null ? null : $context->userPrint($identity),
        $context->originPrint(),
        $context->networkPrint(),
    ),
    $now,
    $identity,
);

if ($wait > 0) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        Wf\Security\Throttle::DENY_EVENT,
        'denied',
        'Richiesta oltre la frequenza ammessa per questa classe di rotta.',
        $identity,
    );

    $sentence = $catalog->t(
        Wf\Security\Throttle::waitKey($wait),
        [Wf\Security\Throttle::NUMBER => Wf\Security\RateLimit::minutesOf($wait)],
    );
    $retryAfter = ['Retry-After' => (string) $wait];

    $throttled = Wf\Core\Inbound::wantsData($_SERVER, $method)
        ? Wf\Core\Failure::json(
            Wf\Core\Response::STATUS_TOO_MANY_REQUESTS,
            Wf\Core\Failure::TOO_MANY_REQUESTS,
            [
                'title' => $text['error.429.title'],
                'text' => Wf\View\ErrorPage::throttledText($sentence, $text),
                'reference' => $logger->correlation(),
            ],
            [Wf\Core\Failure::RETRY_AFTER => $wait],
            $retryAfter,
        )
        : Wf\Core\Response::html(
            Wf\Core\Response::STATUS_TOO_MANY_REQUESTS,
            Wf\Core\Response::view($errorView, Wf\View\ErrorPage::throttled($sentence, $text, $_COOKIE)),
            $retryAfter,
        );

    $writeSessionCookie();
    $throttled->send($security);

    return;
}

// Lo schema della rotta, prima del controller.
$trace->mark('throttle');

$checked = Wf\Security\Validator::check(
    Wf\Security\Validator::schemaFor($schemas, (string) $route['controller'], (string) $route['action']),
    [
        Wf\Security\Validator::QUERY => $_GET,
        Wf\Security\Validator::FORM => $_POST,
        Wf\Security\Validator::FILES => $_FILES,
    ],
);

if ($checked['refused'] !== []) {
    $logger->write(
        Wf\Core\Logger::WARNING,
        'input.validate',
        'denied',
        'Invio fuori dallo schema della rotta: ' . implode(' ', $checked['refused']) . '.',
        $identity,
    );

    $writeSessionCookie();

    throw new Wf\Core\ValidationError($checked['refused'], 'Invio fuori dallo schema della rotta.');
}

$context->accept($checked['values']);

$class = (string) $route['controller'];
$action = (string) $route['action'];

$trace->mark('input');

if ($method === 'GET') {
    $writeSessionCookie();
}

$controller = method_exists($class, 'from') ? $class::from($context) : new $class($context);
$response = $controller->{$action}();

if (!$response instanceof Wf\Core\Response) {
    throw new RuntimeException('L\'azione ' . $action . ' non ha restituito una risposta.');
}

$trace->mark('controller');

// La prova di un'azione critica si spende solo se l'azione è avvenuta.
if (Wf\Core\Routes::spendsProof($method, (string) $route['path']) && $context->events()->succeeded()) {
    (new Wf\Security\SingleUse($context->counters()))->record(
        (string) $route['path'],
        (string) Wf\Security\Csrf::presented($_POST, $_SERVER),
        $_POST,
        $now,
    );
}

if ($method !== 'GET') {
    $writeSessionCookie();
}

$consigned = $response->send($security, isset($_SERVER['HTTP_IF_NONE_MATCH']) ? (string) $_SERVER['HTTP_IF_NONE_MATCH'] : null);

$trace->mark('send');
