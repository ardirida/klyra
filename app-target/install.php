<?php
declare(strict_types=1);

/**
 * La pagina d'installazione: si apre una volta sola e poi si cancella.
 *
 * Controlla la macchina, chiede un codice che si legge solo sul server e i dati che solo chi installa conosce, applica
 * le migrazioni, crea il proprietario e scrive la configurazione. La credenziale che cambia lo schema non si scrive da
 * nessuna parte.
 */

// La radice: un livello sopra se la radice servita è public/, altrimenti qui.
$appRoot = is_file(__DIR__ . '/src/Core/ClassMap.php') ? __DIR__ : dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

/** @var array<string, string> $text */
$text = require $appRoot . '/src/View/text/it.php';

$configFolder = $appRoot . '/config';

// Dentro var il motore del server apre solo queste, quindi la pagina guarda queste e non la cartella che le contiene.
$workFolders = [$appRoot . '/var/log', $appRoot . '/var/cache', $appRoot . '/var/run'];
$codeFolder = $appRoot . '/var/run';
$setupView = $appRoot . '/src/View/setup.php';
$errorView = $appRoot . '/src/View/errors/error.php';

// Il gestore degli errori per primo: le eccezioni qui portano le credenziali del database.
$logger = new Wf\Core\Logger(
    $appRoot . '/var/log',
    Wf\Core\Logger::revisionFrom($appRoot . '/version.txt'),
    Wf\Core\Logger::newCorrelation(),
    Wf\Core\Inbound::origin($_SERVER),
);

$security = Wf\Core\SecurityHeaders::generate(static fn (): string => Wf\View\Asset::inlineStyleSource());

$errorPage = (static fn(Throwable $error, int $status, ?string $reference, array $headers = []): Wf\Core\Response => Wf\Core\Response::html($status, Wf\Core\Response::view($errorView, Wf\View\ErrorPage::content(
    $status,
    $reference,
    $text,
    $_COOKIE,
    ['configKeys' => $error instanceof Wf\Core\InvalidConfig ? $error->keys() : null],
)), $headers));

(new Wf\Core\ErrorHandler($logger, $appRoot, $errorPage, $security))->activate();

/** Manda la schermata con gli header di protezione e finisce. */
$send = static function (
    string $stage,
    array $report,
    array $form = [],
    array $problems = [],
    ?string $notice = null,
    ?string $configFile = null,
    string $token = '',
) use ($setupView, $text, $security): void {
    Wf\Core\Response::html(Wf\Core\Response::STATUS_OK, Wf\Core\Response::view($setupView, Wf\View\SetupPage::content(
        $stage,
        $report,
        [
            'form' => $form,
            'problems' => $problems,
            'notice' => $notice,
            'configFile' => $configFile,
            'token' => $token,
        ],
        $text,
        $_COOKIE,
    )))->send($security);
};

// Una configurazione già scritta non si sovrascrive né si mostra.
if (Wf\Core\Secrets::locate($configFolder) !== null) {
    $send(Wf\View\SetupPage::ALREADY, []);

    return;
}

const ARGON2_SAMPLE_BYTES = 16;

const SETUP_TOKEN_BYTES = 32;

$cost = Wf\Security\Password::cost(
    Wf\Security\Setup::ARGON2_MEMORY_KIB,
    Wf\Security\Setup::ARGON2_ITERATIONS,
    Wf\Security\Setup::ARGON2_PARALLELISM,
);

$argon2 = static function (array $cost): array {
    if (!defined('PASSWORD_ARGON2ID')) {
        return ['works' => false, 'milliseconds' => null];
    }

    $sample = bin2hex(random_bytes(ARGON2_SAMPLE_BYTES));
    $started = hrtime(true);

    try {
        $hash = password_hash($sample, PASSWORD_ARGON2ID, $cost);
    } catch (Throwable) {
        return ['works' => false, 'milliseconds' => null];
    }

    return [
        'works' => is_string($hash) && password_verify($sample, $hash),
        'milliseconds' => intdiv(hrtime(true) - $started, Wf\Core\Trace::NANOSECONDS_PER_MILLISECOND),
    ];
};

$modules = function_exists('apache_get_modules')
    ? array_map(
        static fn (string $module): bool => in_array($module, (array) apache_get_modules(), true),
        ['rewrite' => 'mod_rewrite', 'headers' => 'mod_headers'],
    )
    : ['rewrite' => null, 'headers' => null];

/** Se in una cartella si può scrivere. */
$writable = static fn (string $folder): bool => is_dir($folder) && is_writable($folder);

$report = Wf\Core\Environment::report([
    'php' => PHP_VERSION,
    'extensions' => [
        'pdo_mysql' => extension_loaded('pdo_mysql'),
        'mbstring' => extension_loaded('mbstring'),
        'sodium' => Wf\Security\SecretBox::available(),
        'openssl' => extension_loaded('openssl'),
        'ctype' => extension_loaded('ctype'),
    ],
    'writable' => [
        'config' => $writable($configFolder),
        'var' => array_all($workFolders, $writable),
    ],
    'argon2' => $argon2($cost),
    'modules' => $modules,
]);

if (Wf\Core\Environment::blocked($report)) {
    $send(Wf\View\SetupPage::BLOCKED, $report);

    return;
}

// Il codice sta in un file del server: chi trova la pagina senza poter entrare nel server non può installare.
if (!Wf\Security\Setup::prepareCode($codeFolder)) {
    $logger->write(Wf\Core\Logger::ERROR, 'setup.code', 'failure', 'Codice d\'installazione non scritto.');
}

// Il gettone nel cookie prova che l'invio viene da questa pagina.
$presentedToken = $_COOKIE['wf_setup'] ?? null;
$token = is_string($presentedToken) && preg_match(Wf\Security\Csrf::SHAPE, $presentedToken) === 1
    ? $presentedToken
    : bin2hex(random_bytes(SETUP_TOKEN_BYTES));

if ($token !== $presentedToken) {
    Wf\Core\Response::cookie('wf_setup', $token, [
        'expires' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => Wf\Core\Inbound::scheme($_SERVER, []) === 'https',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $send(Wf\View\SetupPage::READY, $report, [], [], null, null, $token);

    return;
}

$form = [];

foreach (Wf\Security\Setup::FIELDS as $field) {
    $value = $_POST[$field] ?? '';
    $form[$field] = is_string($value) ? $value : '';
}

if (
    $token !== $presentedToken
    || !Wf\Security\Csrf::matches($token, Wf\Security\Csrf::presented($_POST, $_SERVER))
) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.verify', 'denied', 'Invio senza prova di provenienza.');
    $send(Wf\View\SetupPage::READY, $report, $form, [], $text['setup.refused.provenance'], null, $token);

    return;
}

if (!Wf\Security\Setup::provesAccess($codeFolder, $form['code'])) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.code', 'denied', 'Codice d\'installazione sbagliato.');
    $send(Wf\View\SetupPage::READY, $report, $form, ['code'], $text['setup.refused.code'], null, $token);

    return;
}

$secrets = Wf\Security\Setup::secrets();
$problems = Wf\Security\Setup::problems($form, $secrets);

if ($problems !== []) {
    $refusal = in_array(
        Wf\Security\Password::TOO_COMMON,
        Wf\Security\Password::problems($form['owner_password'] ?? ''),
        true,
    ) ? $text['password.too_common'] : $text['setup.refused.fields'];

    $send(Wf\View\SetupPage::READY, $report, $form, $problems, $refusal, null, $token);

    return;
}

$values = Wf\Security\Setup::values($form, $secrets);

try {
    $application = Wf\Data\Database::open(
        Wf\Data\Database::dsn($values[Wf\Core\ConfigSchema::DB_HOST], $values[Wf\Core\ConfigSchema::DB_PORT], $values[Wf\Core\ConfigSchema::DB_NAME]),
        $values[Wf\Core\ConfigSchema::DB_USER],
        $values[Wf\Core\ConfigSchema::DB_PASSWORD],
        $values[Wf\Core\ConfigSchema::DB_TIMEOUT_SECONDS],
    );
} catch (Wf\Core\DependencyError $refused) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.database', 'failure', $refused->getMessage());
    $send(Wf\View\SetupPage::READY, $report, $form, [], $text['setup.refused.database'], null, $token);

    return;
}

$installation = new Wf\Data\Installation($application, new Wf\Data\EventLog(
    $application,
    $logger,
    Wf\Security\Fingerprint::of(
        Wf\Core\Inbound::client($_SERVER, []),
        Wf\Security\Fingerprint::ORIGIN,
        $values[Wf\Core\ConfigSchema::SECURITY_ENCRYPTION_KEY],
    ),
));

// Si chiede al database che l'utente dell'applicazione sia davvero limitato.
$granted = $installation->grants();

if ($granted === null) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.privileges', 'skipped', 'Concessioni dell utente applicativo non leggibili: verifica dei privilegi e del registro non eseguita.');
}

$excessive = $granted === null ? [] : Wf\Security\Grants::excessive($granted);

if ($excessive !== []) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.privileges', 'denied', 'Utente applicativo con privilegi eccessivi.');
    $send(
        Wf\View\SetupPage::READY,
        $report,
        $form,
        ['db_user'],
        Wf\View\Text::fill($text['setup.refused.privileges'], ['privileges' => implode(', ', $excessive)]),
        null,
        $token,
    );

    return;
}

$mutations = $granted === null ? [] : Wf\Security\Grants::mutations($granted, $values[Wf\Core\ConfigSchema::DB_NAME]);

if ($mutations !== []) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.audit', 'denied', 'Registro delle azioni modificabile dall applicazione.');
    $send(
        Wf\View\SetupPage::READY,
        $report,
        $form,
        ['db_user'],
        Wf\View\Text::fill($text['setup.refused.audit'], ['privileges' => implode(', ', $mutations)]),
        null,
        $token,
    );

    return;
}

// Lo schema lo cambia una credenziale che vive solo per questa richiesta.
try {
    $schema = Wf\Data\Database::open(
        Wf\Data\Database::dsn($values[Wf\Core\ConfigSchema::DB_HOST], $values[Wf\Core\ConfigSchema::DB_PORT], $values[Wf\Core\ConfigSchema::DB_NAME]),
        $form['schema_user'],
        $form['schema_password'],
        $values[Wf\Core\ConfigSchema::DB_TIMEOUT_SECONDS],
    );

    (new Wf\Data\Migrator($schema, $appRoot . '/migrations'))->run();
} catch (Wf\Core\DependencyError $refused) {
    $logger->write(Wf\Core\Logger::WARNING, 'setup.migrate', 'failure', $refused->getMessage());
    $send(Wf\View\SetupPage::READY, $report, $form, [], $text['setup.refused.migrations'], null, $token);

    return;
}

// Un database con dei conti non ne riceve un altro.
$existingAccounts = $installation->accounts();

if ($existingAccounts === 0) {
    $installation->createOwner(
        strtolower(trim($form['owner_email'])),
        trim($form['owner_name']),
        Wf\Security\Password::hash(
            $form['owner_password'],
            Wf\Security\Password::cost(
                $values[Wf\Core\ConfigSchema::SECURITY_ARGON2_MEMORY_KIB],
                $values[Wf\Core\ConfigSchema::SECURITY_ARGON2_ITERATIONS],
                $values[Wf\Core\ConfigSchema::SECURITY_ARGON2_PARALLELISM],
            ),
            new Wf\Security\Pepper($values[Wf\Core\ConfigSchema::SECURITY_PASSWORD_PEPPER]),
        ),
        time(),
    );
}

// La configurazione per ultima: è lei che accende l'applicazione.
$fileName = Wf\Security\Setup::fileName();

if (!Wf\Security\Setup::write($configFolder, $fileName, Wf\Security\Setup::render($values))) {
    $logger->write(Wf\Core\Logger::ERROR, 'setup.write', 'failure', 'Configurazione non scritta.');
    $send(Wf\View\SetupPage::READY, $report, $form, [], $text['setup.refused.write'], null, $token);

    return;
}

Wf\Security\Setup::forgetCode($codeFolder);

$logger->write(Wf\Core\Logger::INFO, 'setup.complete', 'success', 'Installazione conclusa.');

Wf\Core\Response::cookie('wf_setup', '', [
    'expires' => time() - 1,
    'path' => '/',
    'domain' => '',
    'secure' => Wf\Core\Inbound::scheme($_SERVER, []) === 'https',
    'httponly' => true,
    'samesite' => 'Strict',
]);

$notices = [];

if ($granted === null) {
    $notices[] = $text['setup.done.privileges_unknown'];
}

if ($existingAccounts > 0) {
    $notices[] = $text['setup.done.accounts_kept'];
}

$send(
    Wf\View\SetupPage::DONE,
    $report,
    [],
    [],
    $notices === [] ? null : implode(' ', $notices),
    $fileName,
);
