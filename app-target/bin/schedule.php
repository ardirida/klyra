<?php
declare(strict_types=1);

/**
 * Esegue le attività periodiche scadute. Si può chiamare quante volte si vuole: lucchetto, intervalli
 * e idempotenza evitano il lavoro doppio.
 *
 * Uso, dalla cartella dell'applicazione:
 *
 *     php bin/schedule.php
 *
 * Uscite: 0 giro finito o fermato in modo ordinato, 1 almeno un'attività fallita, 2 applicazione non montata.
 */

const WEB_STATUS = 404;

// Dal web risponde come una pagina che non c'è.
if (PHP_SAPI !== 'cli') {
    http_response_code(WEB_STATUS);

    exit(1);
}

$text = require dirname(__DIR__) . '/src/View/text/it.php';

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) > 1) {
    fwrite(STDERR, $text['command.schedule.arguments'] . "\n");

    exit(2);
}

ini_set('memory_limit', '128M');

$appRoot = dirname(__DIR__);

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

date_default_timezone_set('UTC');

// Nessun errore stampato: porterebbe percorsi nel diario dei servizi.
ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $failure) use ($appRoot, $text): void {
    fwrite(STDERR, Wf\View\Text::fill($text['command.schedule.unexpected'], ['detail' => Wf\Core\ErrorHandler::detailOf($failure, $appRoot)]) . "\n");

    exit(1);
});

// L'ascolto dei segnali per primo.
$signals = new Wf\Core\Signals();
$listening = $signals->arm();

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
    fwrite(STDERR, $text['command.schedule.not_installed'] . "\n");

    exit(2);
}

$config = $secrets->configuration();

Wf\Core\Logger::verbose($config->flag(Wf\Core\ConfigSchema::APP_DEVELOPMENT));

$now = time();

$text = require $appRoot . '/src/View/text/' . Wf\Core\Language::DEFAULT . '.php';
$catalog = new Wf\View\Text($text, strict: false, logger: $logger);

$boot = ['config' => $config, 'secrets' => $secrets, 'logger' => $logger, 'release' => $release, 'text' => $catalog];
$context = Wf\Http\Composition::context($appRoot, $boot, [], [
    'now' => $now,
    'form' => [],
    'files' => [],
    'query' => [],
    'cookies' => [],
    'server' => [],
    'segment' => null,
    'path' => '',
]);

$context->accept([]);

try {
    $done = (new Wf\Http\Trigger($context))->execute(static fn (): bool => $signals->stopping());
} catch (Throwable $failure) {
    $logger->write(
        Wf\Core\Logger::ERROR,
        'error.' . Wf\Core\ErrorHandler::categoryOf($failure),
        'failure',
        Wf\Core\ErrorHandler::detailOf($failure, $appRoot),
    );

    fwrite(STDERR, Wf\View\Text::fill($text['command.schedule.failed'], ['reference' => $logger->correlation()]) . "\n");

    exit(1);
}

if ($done['locked']) {
    fwrite(STDOUT, $text['command.schedule.locked'] . "\n");

    exit(0);
}

$failed = 0;
$volume = 0;
$spent = 0;

foreach ($done['tasks'] as $task => $outcome) {
    $failed += $outcome['outcome'] === Wf\Core\Scheduled::FAILURE ? 1 : 0;
    $volume += $outcome['volume'];
    $spent += $outcome['duration_ms'];

    fwrite(STDOUT, sprintf(
        "%-20s %-8s %6d %s %6d ms\n",
        $task,
        $outcome['outcome'],
        $outcome['volume'],
        mb_str_pad($catalog->tp('command.schedule.rows', $outcome['volume']), 6),
        $outcome['duration_ms'],
    ));
}

fwrite(STDOUT, $catalog->tp('command.schedule.summary', count($done['tasks']), [
    'declared' => count(Wf\Core\Scheduled::TASKS),
    'shutdown' => $text[$listening ? 'command.schedule.shutdown.listening' : 'command.schedule.shutdown.missing'],
    'stopped' => $done['stopped'] ? ' ' . $text['command.schedule.stopped'] : '',
]) . "\n");

$logger->write(
    $failed > 0 ? Wf\Core\Logger::ERROR : Wf\Core\Logger::INFO,
    'schedule.run',
    $failed > 0 ? 'failure' : 'success',
    sprintf(
        'Giro delle attività periodiche finito in %d ms: %d attività su %d dichiarate, %d fallite, %d righe toccate.%s',
        $spent,
        count($done['tasks']),
        count(Wf\Core\Scheduled::TASKS),
        $failed,
        $volume,
        $done['stopped'] ? ' Giro interrotto su richiesta, il resto al prossimo.' : '',
    ),
);

// Attività in ritardo e coda ferma escono a priorità critica.
$late = Wf\Core\Scheduled::late(
    (new Wf\Data\ScheduledRuns($context->database()))->succeeded(),
    $now,
);

if ($late !== []) {
    fwrite(STDERR, '<2>' . Wf\View\Text::fill($text['command.schedule.late'], [
        'factor' => Wf\Core\Scheduled::LATE_FACTOR,
        'tasks' => implode(', ', $late),
    ]) . "\n");
}

$oldest = $context->mailQueue()->oldestWait($now);

if (Wf\Core\Queue::stalled($oldest)) {
    fwrite(STDERR, '<2>' . Wf\View\Text::fill($text['command.schedule.mail_stalled'], [
        'minutes' => intdiv((int) $oldest, 60),
        'limit' => intdiv(Wf\Core\Queue::AGE_LIMIT_SECONDS, 60),
    ]) . "\n");
}

$connections = (new Wf\Data\Metrics($context->database(), $logger))->connections();

fwrite(STDOUT, $connections === null
    ? "Connessioni al database: il server non le dichiara a questa utenza.\n"
    : sprintf(
        "Connessioni al database: %d sulle %d ammesse, %d per mille, soglia %d.\n",
        $connections['open'],
        $connections['limit'],
        $connections['per_mille'],
        Wf\Data\Metrics::CONNECTIONS_ALARM_PER_MILLE,
    ));
exit($failed > 0 ? 1 : 0);
