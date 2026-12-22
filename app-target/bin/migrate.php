<?php
declare(strict_types=1);

/**
 * Applica le migrazioni con una credenziale di schema che vive quanto il comando.
 *
 * Uso, dalla cartella di una versione:
 *
 *     php bin/migrate.php --admin=NOME
 *     php bin/migrate.php --admin=NOME --host=HOST --port=NUMERO --database=NOME
 *
 * La parola d'accesso di chi conia, se c'è, arriva sull'ingresso standard.
 * Uscite: 0 a posto, 1 una migrazione fallisce, 2 argomenti o configurazione insufficienti,
 * 3 la credenziale di schema non si conia o non si toglie.
 */

const WEB_STATUS = 404;

const EXIT_CREDENTIAL = 3;

// Dal web risponde come una pagina che non c'è.
if (PHP_SAPI !== 'cli') {
    http_response_code(WEB_STATUS);

    exit(1);
}

$appRoot = dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

$text = require $appRoot . '/src/View/text/it.php';

use Wf\Core\AppError;
use Wf\Core\Secrets;
use Wf\Core\ConfigSchema;
use Wf\Data\Database;
use Wf\Data\Migrator;
use Wf\Data\SchemaCredential;

ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $failure) use ($appRoot, $text): void {
    fwrite(STDERR, Wf\View\Text::fill($text['command.migrate.unexpected'], ['detail' => Wf\Core\ErrorHandler::detailOf($failure, $appRoot)]) . "\n");

    exit(1);
});

$options = ['admin' => '', 'host' => '', 'port' => '', 'database' => '', 'dry-run' => '', 'allow-destructive' => ''];

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];

foreach (array_slice($arguments, 1) as $argument) {
    if ($argument === '--dry-run') {
        $options['dry-run'] = '1';

        continue;
    }

    $split = explode('=', $argument, 2);
    $name = ltrim($split[0], '-');

    if (!array_key_exists($name, $options) || count($split) !== 2) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.migrate.argument.unknown'], ['argument' => $argument]) . "\n");

        exit(2);
    }

    $options[$name] = $split[1];
}

if ($options['admin'] === '') {
    fwrite(STDERR, $text['command.migrate.admin.missing'] . "\n");

    exit(2);
}

$shapes = [
    'admin' => '/^[A-Za-z0-9_.-]{1,32}$/D',
    'host' => '/^[A-Za-z0-9_.:%-]{1,255}$/D',
    'port' => '/^[1-9][0-9]{0,4}$/D',
    'database' => '/^[A-Za-z0-9_]{1,64}$/D',
];

foreach ($shapes as $name => $shape) {
    if ($options[$name] !== '' && preg_match($shape, $options[$name]) !== 1) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.migrate.argument.shape'], ['name' => $name]) . "\n");

        exit(2);
    }
}

if ($options['port'] !== '' && (int) $options['port'] > 65535) {
    fwrite(STDERR, $text['command.migrate.port.range'] . "\n");

    exit(2);
}

$host = $options['host'];
$port = $options['port'] === '' ? 0 : (int) $options['port'];
$database = $options['database'];

if ($host === '' || $database === '' || $port === 0) {
    $secrets = Secrets::locate($appRoot . '/config');

    if ($secrets === null) {
        fwrite(STDERR, $text['command.migrate.not_installed'] . "\n");

        exit(2);
    }

    $config = $secrets->configuration();
    $host = $host === '' ? $config->text(ConfigSchema::DB_HOST) : $host;
    $port = $port === 0 ? $config->number(ConfigSchema::DB_PORT) : $port;
    $database = $database === '' ? $config->text(ConfigSchema::DB_NAME) : $database;
}

// Su un terminale non si aspetta niente dall'ingresso standard.
$adminSecret = stream_isatty(STDIN) ? '' : rtrim((string) stream_get_contents(STDIN), "\r\n");

$dsn = Database::dsn($host, $port, $database);

try {
    $minter = Database::open($dsn, $options['admin'], $adminSecret, Database::DEFAULT_TIMEOUT_SECONDS);
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");

    exit(EXIT_CREDENTIAL);
}

if ($options['dry-run'] !== '') {
    try {
        $preview = (new Migrator($minter, $appRoot . '/migrations'))->preview();
    } catch (AppError $failure) {
        fwrite(STDERR, $failure->getMessage() . "\n");

        exit(1);
    }

    $pendingCount = 0;

    foreach ($preview as $migration) {
        $pendingCount += $migration['applied'] ? 0 : 1;

        fwrite(STDOUT, sprintf(
            "%03d-%s: %s\n",
            $migration['number'],
            $migration['name'],
            $migration['applied'] ? $text['command.migrate.preview.applied'] : $text['command.migrate.preview.pending'],
        ));
    }

    fwrite(STDOUT, Wf\View\Text::fill($text['command.migrate.preview.summary'], ['present' => count($preview), 'pending' => $pendingCount]) . "\n");

    exit(0);
}

try {
    $minted = SchemaCredential::mint($minter, $database);
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");

    exit(EXIT_CREDENTIAL);
}

if ($minted['swept']) {
    fwrite(STDOUT, $text['command.migrate.identity.leftover'] . "\n");
}

fwrite(STDOUT, $text['command.migrate.identity.minted'] . "\n");

$code = 0;
$schema = null;

try {
    $schema = Database::open($dsn, SchemaCredential::USER, $minted['secret'], Database::DEFAULT_TIMEOUT_SECONDS);
    // I passi distruttivi solo con --allow-destructive=1.
    $report = (new Migrator($schema, $appRoot . '/migrations', $options['allow-destructive'] === '1'))->run();
    $appliedNow = 0;

    foreach ($report as $migration) {
        $appliedNow += $migration['applied'] ? 1 : 0;

        fwrite(STDOUT, sprintf(
            "%03d-%s: %s\n",
            $migration['number'],
            $migration['name'],
            $migration['applied'] ? Wf\View\Text::fill($text['command.migrate.run.applied'], ['milliseconds' => $migration['milliseconds']]) : $text['command.migrate.run.skipped'],
        ));
    }

    fwrite(STDOUT, Wf\View\Text::fill($text['command.migrate.run.summary'], ['present' => count($report), 'applied' => $appliedNow]) . "\n");
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    $code = 1;
} finally {
    // Le viste si consegnano prima della revoca, anche dopo un fallimento.
    $schema = null;

    try {
        $handed = SchemaCredential::handOver($minter, $minted['account'], $database);

        if ($handed !== []) {
            fwrite(STDOUT, Wf\View\Text::fill($text['command.migrate.handed'], ['names' => implode(', ', $handed)]) . "\n");
        }
    } catch (AppError|PDOException $failure) {
        fwrite(STDERR, $failure->getMessage() . "\n");
        $code = EXIT_CREDENTIAL;
    }

    try {
        SchemaCredential::sweep($minter, $minted['account']);
        fwrite(STDOUT, $text['command.migrate.identity.revoked'] . "\n");
    } catch (AppError $failure) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.migrate.identity.kept'], ['cause' => $failure->getMessage()]) . "\n");
        $code = EXIT_CREDENTIAL;
    }
}

exit($code);
