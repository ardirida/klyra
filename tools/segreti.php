<?php
declare(strict_types=1);

/**
 * Cerca le credenziali nei file che entrano nel repository.
 *
 * Uso, dalla radice del repository:
 *
 *     php tools/segreti.php            i file versionati, come stanno su disco
 *     php tools/segreti.php --staged   il contenuto che sta per entrare nel commit
 *
 * I percorsi esclusi si esaminano lo stesso e le loro righe sospette escono come avviso.
 *
 * Uscita: 0 nessuna riga sospetta fuori dalle esclusioni, 1 almeno una, 2 argomento sconosciuto o nessun repository.
 */

final class SecretScanner
{
    /** Il nome della costante si compone, altrimenti questo file troverebbe se stesso. */
    private const KEY = 'DB_' . 'PASS';

    /** I percorsi che non fanno fallire il controllo, ciascuno con la sua ragione. */
    public const EXCLUDED = [
        'docs/' => 'i documenti descrivono la forma di una credenziale, non il suo valore',
    ];

    /**
     * Le forme riconosciute, ciascuna con il nome che finisce nel messaggio.
     *
     * @return array<string, string>
     */
    public static function patterns(): array
    {
        return [
            'costante della password del database' => "/define\\(\\s*'" . self::KEY . "'/",
            'assegnazione della password del database' => '/' . self::KEY . '=[^\s"\'.]{6,}/',
            'stringa di connessione con le credenziali dentro' => '#mysql://[^ ]*:[^ ]*@#',
            'chiave privata in chiaro' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        ];
    }

    /**
     * Le righe di un testo che sembrano una credenziale; il contenuto binario si salta.
     *
     * @return list<array{line: int, form: string, excerpt: string}>
     */
    public static function scan(string $text): array
    {
        if (str_contains($text, "\0")) {
            return [];
        }

        $found = [];
        $lines = preg_split('/\r\n|\n|\r/', $text);

        if ($lines === false) {
            return [];
        }

        foreach ($lines as $index => $line) {
            foreach (self::patterns() as $form => $pattern) {
                if (preg_match($pattern, $line) === 1) {
                    $found[] = [
                        'line' => $index + 1,
                        'form' => $form,
                        'excerpt' => self::excerpt($line),
                    ];
                }
            }
        }

        return $found;
    }

    /** La riga da mostrare: senza bianchi ai bordi e troncata, per non ristampare il segreto intero. */
    public static function excerpt(string $line): string
    {
        $clean = trim($line);

        if (mb_strlen($clean) <= 60) {
            return $clean;
        }

        return mb_substr($clean, 0, 57) . '...';
    }

    /** La ragione per cui un percorso non fa fallire il controllo, oppure null. */
    public static function exclusionOf(string $path): ?string
    {
        foreach (self::EXCLUDED as $prefix => $reason) {
            if (str_starts_with($path, $prefix)) {
                return $reason;
            }
        }

        return null;
    }
}

// Il comando: da qui si guardano il repository e il disco.

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

/**
 * Esegue un comando senza la shell, così nessun nome di file diventa sintassi.
 *
 * @param list<string> $command
 *
 * @return array{out: string, code: int}
 */
function runCommand(array $command): array
{
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes);

    if (!is_resource($process)) {
        return ['out' => '', 'code' => 127];
    }

    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['out' => is_string($out) ? $out : '', 'code' => proc_close($process)];
}

/**
 * I percorsi aggiunti, modificati, copiati o rinominati nell'indice; i cancellati no.
 *
 * @return list<string>
 */
function stagedPaths(): array
{
    $hasHead = runCommand(['git', 'rev-parse', '--verify', '--quiet', 'HEAD'])['code'] === 0;

    $command = $hasHead
        ? ['git', 'diff', '--cached', '--name-only', '--diff-filter=ACMR', '-z']
        : ['git', 'ls-files', '--cached', '-z'];

    $result = runCommand($command);

    return array_values(array_filter(explode("\0", $result['out']), static fn (string $p): bool => $p !== ''));
}

/**
 * I file versionati.
 *
 * @return list<string>
 */
function versionedPaths(): array
{
    $result = runCommand(['git', 'ls-files', '-z']);

    return array_values(array_filter(explode("\0", $result['out']), static fn (string $p): bool => $p !== ''));
}

$argument = $argv[1] ?? null;

if ($argument !== null && $argument !== '--staged') {
    fwrite(STDERR, "Argomento sconosciuto: " . $argument . ". Uso: php tools/segreti.php [--staged]\n");

    exit(2);
}

if (runCommand(['git', 'rev-parse', '--is-inside-work-tree'])['code'] !== 0) {
    fwrite(STDERR, "Non è un repository git: non c'è nessun insieme di file versionati da esaminare.\n");

    exit(2);
}

$staged = $argument === '--staged';
$paths = $staged ? stagedPaths() : versionedPaths();

$examined = 0;
$secrets = 0;
$warnings = 0;

foreach ($paths as $path) {
    if ($staged) {
        $blob = runCommand(['git', 'show', ':' . $path]);

        // Un percorso che l'indice non ha più così, per esempio dopo una rinomina.
        if ($blob['code'] !== 0) {
            continue;
        }

        $text = $blob['out'];
    } else {
        if (!is_file($path)) {
            continue;
        }

        $content = file_get_contents($path);

        if ($content === false) {
            continue;
        }

        $text = $content;
    }

    $examined++;
    $reason = SecretScanner::exclusionOf($path);

    foreach (SecretScanner::scan($text) as $hit) {
        if ($reason !== null) {
            $warnings++;
            printf("[avviso]  %s:%d  %s\n", $path, $hit['line'], $hit['form']);
            printf("          %s\n", $hit['excerpt']);
            printf("          non fa fallire il controllo: %s\n", $reason);

            continue;
        }

        $secrets++;
        printf("[trovato] %s:%d  %s\n", $path, $hit['line'], $hit['form']);
        printf("          %s\n", $hit['excerpt']);
    }
}

printf(
    "%s: %d, segreti: %d, esclusioni dichiarate: %d, avvisi dagli esclusi: %d\n",
    $staged ? 'File in consegna esaminati' : 'File versionati esaminati',
    $examined,
    $secrets,
    count(SecretScanner::EXCLUDED),
    $warnings,
);

exit($secrets === 0 ? 0 : 1);
