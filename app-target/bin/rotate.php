<?php
declare(strict_types=1);

/**
 * Cambia la parola d'accesso del database senza che nessuna richiesta cada: aggiunge la nuova, scrive
 * la configurazione, verifica che entri, poi scarta la vecchia.
 *
 * Uso, dalla cartella dell'applicazione:
 *
 *     php bin/rotate.php --admin=NOME
 *     php bin/rotate.php --admin=NOME --config=PERCORSO
 *
 * Ambiente: ROTAZIONE_RICARICA, il comando che ricarica il motore; ROTAZIONE_ATTESA, i secondi prima dello scarto.
 * Uscite: 0 finita, 1 non finita, 2 argomenti o configurazione insufficienti, 3 non si entra come chi cambia le parole.
 */

const WEB_STATUS = 404;

const EXIT_ADMIN = 3;

// Dal web risponde come una pagina che non c'è.
if (PHP_SAPI !== 'cli') {
    http_response_code(WEB_STATUS);

    exit(1);
}

ini_set('memory_limit', '128M');

$appRoot = dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

$text = require $appRoot . '/src/View/text/it.php';

use Wf\Core\AppError;
use Wf\Core\Config;
use Wf\Core\ConfigSchema;
use Wf\Core\InvalidConfig;
use Wf\Core\Secrets;
use Wf\Data\CredentialRotation;
use Wf\Data\Database;
use Wf\Data\SchemaCredential;
use Wf\Security\Setup;

ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $failure) use ($appRoot, $text): void {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.unexpected'], ['detail' => Wf\Core\ErrorHandler::detailOf($failure, $appRoot)]) . "\n");

    exit(1);
});

/** Chi possiede scrive, il gruppo del motore legge. */
const SEALED_MODE = 0640;
const PLAIN_MODE = 0640;

/** L'attesa prima dello scarto: il tetto di una richiesta nel pool. */
const DEFAULT_WAIT_SECONDS = 60;

$options = ['admin' => '', 'config' => ''];

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];

foreach (array_slice($arguments, 1) as $argument) {
    $split = explode('=', $argument, 2);
    $name = ltrim($split[0], '-');

    if (!array_key_exists($name, $options) || count($split) !== 2) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.argument.unknown'], ['argument' => $argument]) . "\n");

        exit(2);
    }

    $options[$name] = $split[1];
}

if ($options['admin'] === '') {
    fwrite(STDERR, $text['command.rotate.admin.missing'] . "\n");

    exit(2);
}

if (preg_match('/^[A-Za-z0-9_.-]{1,32}$/D', $options['admin']) !== 1) {
    fwrite(STDERR, $text['command.rotate.admin.shape'] . "\n");

    exit(2);
}

// Un percorso assoluto, senza segmenti che risalgono.
if ($options['config'] !== ''
    && (preg_match('#^/[A-Za-z0-9_./-]{1,4095}$#D', $options['config']) !== 1
        || str_contains($options['config'], '..')
        || !is_dir($options['config']))) {
    fwrite(STDERR, $text['command.rotate.config.shape'] . "\n");

    exit(2);
}

$configFolder = $options['config'] === '' ? $appRoot . '/config' : $options['config'];

try {
    $reload = Wf\Core\Config::environmentText(Wf\Core\ConfigSchema::ROTATION_RELOAD) ?? 'systemctl reload php8.5-fpm';
    $wait = Wf\Core\Config::environmentNumber(Wf\Core\ConfigSchema::ROTATION_WAIT) ?? DEFAULT_WAIT_SECONDS;
} catch (Wf\Core\InvalidConfig $refused) {
    fwrite(STDERR, $refused->getMessage() . "\n");

    exit(2);
}

$served = is_file($appRoot . '/public/index.php') ? $appRoot . '/public' : $appRoot;
$logger = new Wf\Core\Logger(
    $appRoot . '/var/log',
    Wf\Core\Logger::revisionFrom($served . '/version.txt'),
    Wf\Core\Logger::newCorrelation(),
    Wf\Core\Logger::COMMAND_ORIGIN,
);
$started = hrtime(true);
$rotated = false;

$logger->write(
    Wf\Core\Logger::INFO,
    'credential.rotate',
    'started',
    'Rotazione della parola d\'accesso del database cominciata.',
);

// La riga di fine si scrive da qualunque uscita, anche nel diario dei servizi.
register_shutdown_function(static function () use ($logger, $started, &$rotated): void {
    $summary = sprintf(
        'Rotazione della parola d\'accesso del database finita in %d ms: %s.',
        (int) round((hrtime(true) - $started) / 1000000),
        $rotated ? 'ne resta valida una sola' : 'non portata a termine',
    );

    $logger->write(
        $rotated ? Wf\Core\Logger::INFO : Wf\Core\Logger::ERROR,
        'credential.rotate',
        $rotated ? 'success' : 'failure',
        $summary,
    );

    fwrite($rotated ? STDOUT : STDERR, $summary . "\n");
});

try {
    $secrets = Secrets::locate($configFolder);
} catch (Throwable $refused) {
    fwrite(STDERR, $refused->getMessage() . "\n");

    exit(2);
}

if ($secrets === null) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.not_installed'], ['folder' => $configFolder]) . "\n");

    exit(2);
}

try {
    $values = $secrets->values();
} catch (Throwable $refused) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.config.unreadable'], ['cause' => $refused->getMessage()]) . "\n");

    exit(2);
}

try {
    $config = Config::only($values, [ConfigSchema::DB_HOST, ConfigSchema::DB_PORT, ConfigSchema::DB_NAME, ConfigSchema::DB_USER, ConfigSchema::DB_PASSWORD]);
} catch (InvalidConfig $refused) {
    fwrite(STDERR, $refused->getMessage() . "\n");

    exit(2);
}

$host = $config->text(ConfigSchema::DB_HOST);
$port = $config->number(ConfigSchema::DB_PORT);
$database = $config->text(ConfigSchema::DB_NAME);
$user = $config->text(ConfigSchema::DB_USER);
$current = $config->text(ConfigSchema::DB_PASSWORD);

if ($current === '') {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.config.undeclared'], ['key' => ConfigSchema::DB_PASSWORD]) . "\n");

    exit(2);
}

$dsn = Database::dsn($host, $port, $database);
$adminSecret = stream_isatty(STDIN) ? '' : rtrim((string) stream_get_contents(STDIN), "\r\n");

try {
    $minter = Database::open($dsn, $options['admin'], $adminSecret, Database::DEFAULT_TIMEOUT_SECONDS);
    $account = SchemaCredential::accountOf($user, SchemaCredential::hostSeenBy($minter));
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");

    exit(EXIT_ADMIN);
}

$next = SchemaCredential::secret();

try {
    $minter->exec(CredentialRotation::additionOf($account, $next));
} catch (Throwable $failure) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.added.failed'], ['cause' => $failure->getMessage()]) . "\n");

    exit(1);
}

fwrite(STDOUT, $text['command.rotate.added'] . "\n");

// Da qui il database accetta due parole: ogni uscita deve lasciare una configurazione che apre.
$file = $secrets->file;
$previous = (string) file_get_contents($file);
$sealedKeyFile = $secrets->source === Secrets::SEALED
    ? Secrets::keyFile($previous)
    : null;

$restore = static function () use ($file, $previous, $secrets, $minter, $account, $current, $text): void {
    Secrets::store($file, $previous, $secrets->source === Secrets::SEALED ? SEALED_MODE : PLAIN_MODE);

    try {
        $minter->exec(CredentialRotation::additionOf($account, $current));
        $minter->exec(CredentialRotation::discardOf($account));
    } catch (Throwable $failure) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.restore.failed'], ['cause' => $failure->getMessage()]) . "\n");
        fwrite(STDERR, $text['command.rotate.restore.manual'] . "\n");
    }
};

$values[ConfigSchema::DB_PASSWORD] = $next;

try {
    if ($secrets->source === Secrets::SEALED) {
        if ($sealedKeyFile === null) {
            throw new RuntimeException('il file sigillato non dichiara dove sta la propria chiave');
        }

        $key = Secrets::key($sealedKeyFile);
        $machine = Secrets::machine();

        if ($key === null || $machine === null) {
            throw new RuntimeException('la chiave o l\'identità della macchina non si leggono');
        }

        $written = Secrets::store($file, Secrets::seal($values, $key, $machine, $sealedKeyFile), SEALED_MODE);
    } else {
        $written = Secrets::store($file, Setup::render($values), PLAIN_MODE);
    }

    if (!$written) {
        throw new RuntimeException('il file ' . $file . ' non si è potuto scrivere');
    }

    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($file, true);
    }

    clearstatcache(true, $file);

    $reread = (Secrets::locate($configFolder)?->values() ?? [])[ConfigSchema::DB_PASSWORD] ?? '';

    if ($reread !== $next) {
        throw new RuntimeException('il file riletto non dichiara la parola d\'accesso nuova');
    }
} catch (Throwable $failure) {
    $restore();
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.config.kept'], ['cause' => $failure->getMessage()]) . "\n");
    fwrite(STDERR, $text['command.rotate.two_passwords'] . "\n");

    exit(1);
}

fwrite(STDOUT, Wf\View\Text::fill($text['command.rotate.config.written'], ['file' => $file]) . "\n");

// La verifica precede la ricarica.
$verified = false;

try {
    $probe = Database::open($dsn, $user, $next, Database::DEFAULT_TIMEOUT_SECONDS);
    $probe->query('SELECT 1');
    unset($probe);
    $verified = true;
} catch (Throwable $failure) {
    $restore();
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.probe.failed'], ['cause' => $failure->getMessage()]) . "\n");
    fwrite(STDERR, $text['command.rotate.two_passwords'] . "\n");
}

if (!$verified) {
    exit(1);
}

fwrite(STDOUT, $text['command.rotate.probe.passed'] . "\n");

if ($secrets->source === Secrets::PLAIN && $reload !== '') {
    exec($reload . ' 2>&1', $said, $code);

    if ($code !== 0) {
        $restore();
        fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.reload.failed'], ['output' => implode(' ', $said)]) . "\n");
        fwrite(STDERR, $text['command.rotate.two_passwords'] . "\n");

        exit(1);
    }

    fwrite(STDOUT, $text['command.rotate.reload.done'] . "\n");
}

if ($wait > 0) {
    fwrite(STDOUT, Wf\View\Text::fill($text['command.rotate.wait' . ($wait === 1 ? Wf\View\Text::ONE : Wf\View\Text::MANY)], ['count' => $wait]) . "\n");
    sleep($wait);
}

try {
    $minter->exec(CredentialRotation::discardOf($account));
} catch (Throwable $failure) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.rotate.discard.failed'], ['cause' => $failure->getMessage()]) . "\n");
    fwrite(STDERR, $text['command.rotate.discard.two_left'] . "\n");

    exit(1);
}

try {
    if (!CredentialRotation::refuses($dsn, $user, $current, Database::DEFAULT_TIMEOUT_SECONDS)) {
        fwrite(STDERR, $text['command.rotate.discard.still_open'] . "\n");

        exit(1);
    }
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");

    exit(1);
}

fwrite(STDOUT, $text['command.rotate.discard.done'] . "\n");

$rotated = true;

exit(0);
