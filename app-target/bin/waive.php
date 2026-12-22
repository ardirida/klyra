<?php
declare(strict_types=1);

/**
 * Esenta un conto dal secondo fattore, senza mandare posta. Il conto che c'è già con quell'indirizzo
 * riceve la password nuova, l'indirizzo confermato e l'esenzione, e tiene i propri dati; quello che
 * non c'è nasce vuoto. La password arriva dalla pipe, così non resta nella cronologia della shell.
 *
 * Uso, dalla cartella dell'applicazione, con l'utente del motore:
 *
 *     printf '%s' "$PASSWORD" | php bin/waive.php INDIRIZZO "NOME"
 *
 * Il conto di chi riceve gli allarmi non si esenta, e nemmeno uno con il secondo fattore già in vigore.
 * Uscite: 0 conto esente, 1 esenzione rifiutata o fallita, 2 argomenti fuori forma o applicazione non installata.
 */

const WEB_STATUS = 404;

// Dal web risponde come una pagina che non c'è.
if (PHP_SAPI !== 'cli') {
    http_response_code(WEB_STATUS);

    exit(1);
}

$appRoot = dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

date_default_timezone_set('UTC');

$text = require $appRoot . '/src/View/text/' . Wf\Core\Language::DEFAULT . '.php';

use Wf\Core\ConfigSchema;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Data\WaiverOutcome;
use Wf\Domain\SafeText;
use Wf\Http\Registration;
use Wf\Security\Authentication;
use Wf\Security\Password;
use Wf\View\Text;

ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $failure) use ($appRoot, $text): void {
    fwrite(STDERR, Text::fill($text['command.waive.unexpected'], ['detail' => Wf\Core\ErrorHandler::detailOf($failure, $appRoot)]) . "\n");

    exit(1);
});

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 3) {
    fwrite(STDERR, $text['command.waive.usage'] . "\n");

    exit(2);
}

$email = Authentication::email($arguments[1]);
$name = trim($arguments[2]);

if ($email === null || !SafeText::isClean($email)) {
    fwrite(STDERR, $text['command.waive.email'] . "\n");

    exit(2);
}

if ($name === '' || SafeText::length($name) > Registration::NAME_MAX || !SafeText::isClean($name)) {
    fwrite(STDERR, Text::fill($text['command.waive.name'], ['max' => (string) Registration::NAME_MAX]) . "\n");

    exit(2);
}

// Dal terminale la password resterebbe a schermo: si accetta solo dalla pipe.
if (stream_isatty(STDIN)) {
    fwrite(STDERR, $text['command.waive.terminal'] . "\n");

    exit(2);
}

$password = rtrim((string) stream_get_contents(STDIN), "\r\n");

if (Password::problems($password, null, [Authentication::localPart($email), $name, 'klyra']) !== []) {
    fwrite(STDERR, Text::fill($text['command.waive.password'], [
        'min' => (string) Password::MIN_LENGTH,
        'max' => (string) Password::MAX_LENGTH,
    ]) . "\n");

    exit(2);
}

$served = is_file($appRoot . '/public/index.php') ? $appRoot . '/public' : $appRoot;
$release = Wf\Core\Release::read($served . '/version.txt');

$logger = new Wf\Core\Logger(
    $appRoot . '/var/log',
    $release?->revision ?? Wf\Core\Logger::UNKNOWN_REVISION,
    Wf\Core\Logger::newCorrelation(),
    Wf\Core\Logger::COMMAND_ORIGIN,
);

$secrets = Wf\Core\Secrets::locate($appRoot . '/config');

if ($secrets === null) {
    fwrite(STDERR, $text['command.waive.not_installed'] . "\n");

    exit(2);
}

$config = $secrets->configuration();
$catalog = new Text($text, strict: false, logger: $logger);
$now = time();

$context = Wf\Http\Composition::context(
    $appRoot,
    ['config' => $config, 'secrets' => $secrets, 'logger' => $logger, 'release' => $release, 'text' => $catalog],
    [],
    [
        'now' => $now,
        'form' => [],
        'files' => [],
        'query' => [],
        'cookies' => [],
        'server' => [],
        'segment' => null,
        'path' => '',
    ],
);

$context->accept([]);

// Chi riceve gli allarmi amministra l'installazione, e per lui l'obbligo non si toglie.
$operator = strtolower(trim($config->text(ConfigSchema::OPS_ALERT_EMAIL)));

if ($operator !== '' && hash_equals($operator, $email)) {
    $logger->write(Wf\Core\Logger::WARNING, Signup::WAIVE_EVENT, 'denied', 'Esenzione rifiutata: è il conto di chi riceve gli allarmi.');
    fwrite(STDERR, $text['command.waive.operator'] . "\n");

    exit(1);
}

$hash = Password::hash(
    $password,
    Password::cost(
        $config->number(ConfigSchema::SECURITY_ARGON2_MEMORY_KIB),
        $config->number(ConfigSchema::SECURITY_ARGON2_ITERATIONS),
        $config->number(ConfigSchema::SECURITY_ARGON2_PARALLELISM),
    ),
    $context->pepper(),
);

$database = $context->database();
$done = (new Signup($database, new Tokens($database), $context->events()))
    ->waive(['email' => $email, 'name' => $name, 'hash' => $hash], $now);

if ($done['outcome'] === WaiverOutcome::Armed) {
    $logger->write(Wf\Core\Logger::WARNING, Signup::WAIVE_EVENT, 'denied', 'Esenzione rifiutata: il secondo fattore è già in vigore.', $done['user']);
    fwrite(STDERR, $text['command.waive.armed'] . "\n");

    exit(1);
}

// La password l'ha scritta qualcun altro: le sessioni aperte con quella di prima si chiudono.
$closed = $context->sessions()->revokeAll((int) $done['user']);

$logger->write(
    Wf\Core\Logger::INFO,
    Signup::WAIVE_EVENT,
    'success',
    $done['outcome'] === WaiverOutcome::Created ? 'Conto creato esente dal secondo fattore.' : 'Conto esistente esentato dal secondo fattore.',
    $done['user'],
);

fwrite(STDOUT, Text::fill($text['command.waive.' . $done['outcome']->value], [
    'email' => $email,
    'sessions' => (string) $closed,
]) . "\n");

exit(0);
