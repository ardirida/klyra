<?php
declare(strict_types=1);

/**
 * Sigilla la configurazione alla macchina, e la riapre quando va cambiata.
 *
 * Uso, dalla cartella dell'applicazione:
 *
 *     php bin/seal.php stato       quale forma è in vigore, e se il sigillo è possibile
 *     php bin/seal.php sigilla     cifra la configurazione e toglie il file in chiaro
 *     php bin/seal.php apri        riscrive il file in chiaro e toglie quello cifrato
 *
 * La chiave unisce un valore sorteggiato e l'identità della macchina: una copia portata altrove non si apre.
 * Le due forme non restano mai insieme. Uscite: 0 riuscita o niente da fare, 1 fallita,
 * 2 argomento non riconosciuto, applicazione non installata o materiale del sigillo mancante.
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

$text = require $appRoot . '/src/View/text/it.php';

use Wf\Core\Config;
use Wf\Core\Secrets;
use Wf\Security\Setup;

ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $failure) use ($appRoot, $text): void {
    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.unexpected'], ['detail' => Wf\Core\ErrorHandler::detailOf($failure, $appRoot)]) . "\n");

    exit(1);
});

$configFolder = $appRoot . '/config';

const FILE_MODE = 0640;

/** Come il file sigillato: chi riapre è di solito l'utente delle versioni, e il motore deve poter leggere. */
const PLAIN_MODE = 0640;

const STATUS_OPERATION = 'stato';
const SEAL_OPERATION = 'sigilla';
const OPEN_OPERATION = 'apri';
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
$operation = $arguments[1] ?? '';
$keyFile = $configFolder . '/' . Secrets::KEY_NAME;

foreach (array_slice($arguments, 2) as $argument) {
    if (str_starts_with($argument, '--chiave=')) {
        $chosen = substr($argument, strlen('--chiave='));

        if (preg_match('#^/[A-Za-z0-9_./-]{1,4095}$#D', $chosen) !== 1
            || str_contains($chosen, '..')
            || !is_dir(dirname($chosen))) {
            fwrite(STDERR, $text['command.seal.key.shape'] . "\n");

            exit(2);
        }

        $keyFile = $chosen;

        continue;
    }

    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.argument.unknown'], ['argument' => $argument]) . "\n");

    exit(2);
}

if (!in_array($operation, [STATUS_OPERATION, SEAL_OPERATION, OPEN_OPERATION], true)) {
    fwrite(STDERR, $text['command.seal.usage'] . "\n");

    exit(2);
}

$missing = static function (string $keyFile, bool $wantKey): array {
    $reasons = [];

    if (!Secrets::available()) {
        $reasons[] = 'la libreria di cifratura non è disponibile';
    }

    if (Secrets::machine() === null) {
        $reasons[] = 'l identità della macchina non si legge in ' . Secrets::MACHINE_FILE;
    }

    if ($wantKey && Secrets::key($keyFile) === null) {
        $reasons[] = 'la chiave non si legge in ' . $keyFile;
    }

    return $reasons;
};

try {
    $secrets = Secrets::locate($configFolder);
} catch (Throwable $refused) {
    fwrite(STDERR, $refused->getMessage() . "\n");

    exit(1);
}

if ($secrets === null) {
    fwrite(STDERR, $text['command.seal.not_installed'] . "\n");

    exit(2);
}

if ($operation === STATUS_OPERATION) {
    $sealed = $secrets->source === Secrets::SEALED;

    fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.status.source'], ['source' => $secrets->source]) . "\n");
    fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.status.file'], ['file' => $secrets->file]) . "\n");

    if ($sealed) {
        $recorded = Secrets::keyFile((string) file_get_contents($secrets->file));
        fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.status.key'], ['key' => $recorded ?? $text['command.seal.status.key.unknown']]) . "\n");
        $keyFile = $recorded ?? $keyFile;
    }

    $reasons = $missing($keyFile, $sealed);

    fwrite(STDOUT, Wf\View\Text::fill($text[$sealed ? 'command.seal.status.openable' : 'command.seal.status.sealable'], [
        'answer' => $reasons === [] ? $text['command.seal.status.yes'] : Wf\View\Text::fill($text['command.seal.status.no'], ['reasons' => implode('; ', $reasons)]),
    ]) . "\n");

    exit(0);
}

if ($operation === SEAL_OPERATION) {
    if ($secrets->source === Secrets::SEALED) {
        fwrite(STDOUT, $text['command.seal.already_sealed'] . "\n");

        exit(0);
    }

    $reasons = $missing($keyFile, false);

    if ($reasons !== []) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.impossible'], ['reasons' => implode('; ', $reasons)]) . "\n");

        exit(2);
    }

    try {
        $values = $secrets->values();
        Config::load($values);
    } catch (Throwable $refused) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.seal.failed'], ['cause' => $refused->getMessage()]) . "\n");

        exit(1);
    }

    $plainFile = $secrets->file;
    $sealedFile = $configFolder . '/' . Secrets::sealedName($plainFile);
    $key = random_bytes(Secrets::KEY_BYTES);

    if (!Secrets::store($keyFile, $key, FILE_MODE)) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.key.unwritten'], ['file' => $keyFile]) . "\n");

        exit(1);
    }

    if (!Secrets::store($sealedFile, Secrets::seal($values, $key, (string) Secrets::machine(), $keyFile), FILE_MODE)) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.sealed.unwritten'], ['file' => $sealedFile]) . "\n");

        exit(1);
    }

    try {
        $reopened = Secrets::open(
            (string) file_get_contents($sealedFile),
            (string) Secrets::key($keyFile),
            (string) Secrets::machine(),
        );

        if ($reopened !== $values) {
            throw new RuntimeException('il file riletto non contiene la stessa configurazione');
        }
    } catch (Throwable $refused) {
        unlink($sealedFile);
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.seal.cancelled'], ['cause' => $refused->getMessage()]) . "\n");

        exit(1);
    }

    if (!unlink($plainFile)) {
        fwrite(STDERR, Wf\View\Text::fill($text['command.seal.plain.left'], ['file' => $plainFile]) . "\n");

        exit(1);
    }

    fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.sealed'], ['file' => $sealedFile]) . "\n");
    fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.key.written'], ['file' => $keyFile]) . "\n");
    fwrite(STDOUT, $text['command.seal.reload'] . "\n");
    fwrite(STDOUT, $text['command.seal.copy'] . "\n");
    fwrite(STDOUT, $text['command.seal.copy.how'] . "\n");

    exit(0);
}

if ($secrets->source === Secrets::PLAIN) {
    fwrite(STDOUT, $text['command.seal.already_plain'] . "\n");

    exit(0);
}

try {
    $values = $secrets->values();
    Config::load($values);
} catch (Throwable $refused) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.open.failed'], ['cause' => $refused->getMessage()]) . "\n");

    exit(1);
}

$sealedFile = $secrets->file;
$recorded = Secrets::keyFile((string) file_get_contents($sealedFile));
$plainFile = $configFolder . '/' . preg_replace('/\.sealed$/', '.php', basename($sealedFile));

if (!Secrets::store($plainFile, Setup::render($values), PLAIN_MODE)) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.plain.unwritten'], ['file' => $plainFile]) . "\n");

    exit(1);
}

try {
    Config::fromFile($plainFile);
} catch (Throwable $refused) {
    unlink($plainFile);
    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.open.cancelled'], ['cause' => $refused->getMessage()]) . "\n");

    exit(1);
}

if (!unlink($sealedFile)) {
    fwrite(STDERR, Wf\View\Text::fill($text['command.seal.sealed.left'], ['file' => $sealedFile]) . "\n");

    exit(1);
}

if ($recorded !== null && is_file($recorded)) {
    unlink($recorded);
}

fwrite(STDOUT, Wf\View\Text::fill($text['command.seal.opened'], ['file' => $plainFile]) . "\n");
fwrite(STDOUT, $text['command.seal.reseal'] . "\n");

exit(0);
