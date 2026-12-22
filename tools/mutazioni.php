<?php
declare(strict_types=1);

/**
 * Mutazioni sul dominio e sulla sicurezza pura: rompe il codice apposta e guarda se un caso di prova se ne accorge.
 *
 * Uso, dalla radice del repository:
 *
 *     php tools/mutazioni.php              il giro breve, un paio di minuti
 *     php tools/mutazioni.php --tutte      ogni sito di ogni trasformazione
 *     php tools/mutazioni.php --giri=40    un altro numero di mutazioni
 *
 * Una mutazione sopravvissuta non vuol dire codice sbagliato: vuol dire che un errore lì non lo vedrebbe nessuno.
 * Ogni file mutato torna com'era, anche se il processo muore; la suite deve essere verde prima di cominciare.
 *
 * Uscita: 0 ogni mutazione uccisa, 1 almeno una sopravvissuta, 2 suite non verde o argomento sconosciuto.
 */

final class Mutations
{
    /** Scambio di un confronto stretto con quello largo, e viceversa. */
    public const COMPARISON = 'confronto';

    /** Inversione di una condizione. */
    public const CONDITION = 'condizione';

    /** Sostituzione di una costante numerica con zero. */
    public const CONSTANT = 'costante';

    /** Rimozione di una chiamata a una funzione pura. */
    public const CALL = 'chiamata';

    /** Scambio del più con il meno. */
    public const SIGN = 'segno';

    /** Le cinque trasformazioni, nell'ordine in cui si alternano. */
    public const TRANSFORMS = [self::COMPARISON, self::CONDITION, self::CONSTANT, self::CALL, self::SIGN];

    /** Le funzioni pure a un argomento che si tolgono lasciando l'argomento al suo posto. */
    public const PURE_CALLS = ['abs', 'floor', 'ceil', 'sqrt', 'intval', 'trim'];

    /** Quante mutazioni prova il giro breve. */
    public const SHORT_ROUND = 20;

    /**
     * I siti mutabili di un file, uno per riga e per trasformazione. Funzione pura.
     *
     * @return list<array{transform: string, line: int, before: string, after: string}>
     */
    public static function sites(string $text): array
    {
        $sites = [];

        foreach (explode("\n", $text) as $index => $line) {
            if (self::skipped($line)) {
                continue;
            }

            foreach (self::TRANSFORMS as $transform) {
                $mutated = self::mutate($transform, $line);

                if ($mutated === null) {
                    continue;
                }

                $sites[] = [
                    'transform' => $transform,
                    'line' => $index + 1,
                    'before' => $line,
                    'after' => $mutated,
                ];
            }
        }

        return $sites;
    }

    /** Se una riga non si muta: commenti, dichiarazioni del linguaggio e righe vuote. Funzione pura. */
    public static function skipped(string $line): bool
    {
        $trimmed = trim($line);

        if ($trimmed === '') {
            return true;
        }

        foreach (['//', '#', '*', '/*', 'declare(', 'namespace ', 'use '] as $start) {
            if (str_starts_with($trimmed, $start)) {
                return true;
            }
        }

        return false;
    }

    /** La riga con la prima occorrenza mutata, oppure null se la trasformazione non ha niente da fare. Funzione pura. */
    public static function mutate(string $transform, string $line): ?string
    {
        return match ($transform) {
            self::COMPARISON => self::once('/ (<=|>=|<|>) /', $line, static function (array $found): string {
                $swap = ['<' => '<=', '>' => '>=', '<=' => '<', '>=' => '>'];

                return ' ' . $swap[$found[1]] . ' ';
            }),
            self::CONDITION => self::once('/^(\s*)if \((.+)\) \{$/', $line, static function (array $found): string {
                return $found[1] . 'if (!(' . $found[2] . ')) {';
            }),
            self::CONSTANT => self::once('/(?<![\w.$>\'"])([2-9]|\d{2,})(?![\w.\'"])/', $line, static fn (): string => '0'),
            self::CALL => self::once(
                '/\b(' . implode('|', self::PURE_CALLS) . ')\(/',
                $line,
                static fn (): string => '(',
            ),
            self::SIGN => self::once('/ (\+|-) /', $line, static function (array $found): string {
                return $found[1] === '+' ? ' - ' : ' + ';
            }),
            default => null,
        };
    }

    /**
     * Applica la sostituzione alla prima occorrenza; null se la riga non cambia. Funzione pura.
     *
     * @param callable(array<int, string>): string $replacement
     */
    private static function once(string $pattern, string $line, callable $replacement): ?string
    {
        if (!preg_match($pattern, $line, $found, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $whole = $found[0][0];
        $at = (int) $found[0][1];
        $groups = array_map(static fn (array $piece): string => $piece[0], $found);
        $mutated = substr($line, 0, $at) . $replacement($groups) . substr($line, $at + strlen($whole));

        return $mutated === $line ? null : $mutated;
    }

    /**
     * Il testo con la riga del sito riscritta. Funzione pura.
     *
     * @param array{transform: string, line: int, before: string, after: string} $site
     */
    public static function apply(string $text, array $site): string
    {
        $lines = explode("\n", $text);
        $index = $site['line'] - 1;

        if (($lines[$index] ?? null) !== $site['before']) {
            throw new RuntimeException('La riga ' . $site['line'] . ' non è quella su cui il sito era stato trovato.');
        }

        $lines[$index] = $site['after'];

        return implode("\n", $lines);
    }

    /**
     * I siti presi a giro, un file e una trasformazione per volta, fino al numero concesso. Funzione pura.
     *
     * @param array<string, list<array{transform: string, line: int, before: string, after: string}>> $byFile
     *
     * @return list<array{file: string, transform: string, line: int, before: string, after: string}>
     */
    public static function ration(array $byFile, ?int $budget): array
    {
        $queues = [];

        foreach ($byFile as $file => $sites) {
            $queues[$file] = $sites;
        }

        $taken = [];

        while ($queues !== []) {
            foreach (array_keys($queues) as $file) {
                if ($budget !== null && count($taken) >= $budget) {
                    return $taken;
                }

                $site = array_shift($queues[$file]);

                if ($site === null) {
                    unset($queues[$file]);

                    continue;
                }

                $taken[] = ['file' => $file] + $site;
            }
        }

        return $taken;
    }
}

// Da qui il comando, che non parte quando il file viene incluso.

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$repositoryRoot = dirname(__DIR__);
$domain = $repositoryRoot . '/app-target/src/Domain';

// Della sicurezza si mutano i file che decidono per funzione pura: permessi, campi, appartenenza, convalida.
$security = $repositoryRoot . '/app-target/src/Security';
$guarded = ['Permissions.php', 'Fields.php', 'Membership.php', 'Grants.php', 'Csrf.php', 'Validator.php'];

$budget = Mutations::SHORT_ROUND;

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--tutte') {
        $budget = null;

        continue;
    }

    if (preg_match('/^--giri=(\d+)$/', $argument, $found)) {
        $budget = (int) $found[1];

        if ($budget < 1) {
            fwrite(STDERR, "Il numero di mutazioni non può essere zero.\n");
            exit(2);
        }

        continue;
    }

    fwrite(STDERR, 'Argomento non riconosciuto: ' . $argument . "\n");
    exit(2);
}

if (!is_dir($domain)) {
    fwrite(STDERR, "Manca app-target/src/Domain: non c'è niente da mutare.\n");
    exit(2);
}

foreach ($guarded as $file) {
    if (!is_file($security . '/' . $file)) {
        fwrite(STDERR, 'Manca app-target/src/Security/' . $file . ": il perimetro nomina un file che non c'è.\n");
        exit(2);
    }
}

/** Il numero di casi falliti con il nome accordato. */
function casesSaid(int $number): string
{
    return $number === 1 ? 'un caso fallito' : $number . ' casi falliti';
}

/** Fa girare la suite e restituisce i casi falliti letti dal suo riepilogo, oppure null se non li conta. */
function failedCases(string $root): ?int
{
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/test.php') . ' 2>&1', $output);

    foreach (array_reverse($output) as $line) {
        if (preg_match('/Casi falliti: (\d+)\./', $line, $found)) {
            return (int) $found[1];
        }
    }

    return null;
}

$files = glob($domain . '/*.php') ?: [];

foreach ($guarded as $file) {
    $files[] = $security . '/' . $file;
}

sort($files);

$byFile = [];
$originals = [];
$paths = [];
$total = 0;

foreach ($files as $path) {
    $name = basename($path);
    $paths[$name] = $path;
    $originals[$name] = (string) file_get_contents($path);
    $sites = Mutations::sites($originals[$name]);

    if ($sites === []) {
        continue;
    }

    $byFile[$name] = $sites;
    $total += count($sites);
}

$chosen = Mutations::ration($byFile, $budget);

printf(
    "Mutazioni sul dominio e sulle decisioni della sicurezza: %d siti in %d file, %d provati.\n\n",
    $total,
    count($byFile),
    count($chosen),
);

// Il contenuto di partenza torna al suo posto anche se il processo muore a metà.
$restore = static function () use ($paths, $originals): void {
    foreach ($originals as $name => $content) {
        $path = $paths[$name];

        if (is_file($path) && file_get_contents($path) !== $content) {
            file_put_contents($path, $content);
        }
    }
};

register_shutdown_function($restore);

echo "La suite gira intatta, per sapere da dove si parte.\n";
$baseline = failedCases($repositoryRoot);

if ($baseline === null) {
    fwrite(STDERR, "La suite non è arrivata a contare i casi: non c'è un punto di partenza.\n");
    exit(2);
}

if ($baseline !== 0) {
    fwrite(STDERR, 'La suite parte con ' . casesSaid($baseline) . ": ogni mutazione risulterebbe uccisa senza esserlo.\n");
    exit(2);
}

printf("  [ok]      nessun caso fallito prima di toccare niente.\n\n");

printf("  %-18s %-12s %6s  %s\n", 'file', 'trasformazione', 'riga', 'esito');

$killed = 0;
$survived = 0;
$broken = 0;
$score = [];
$notes = [];

foreach ($chosen as $site) {
    $name = $site['file'];
    $path = $paths[$name];
    $mutated = Mutations::apply($originals[$name], $site);
    file_put_contents($path, $mutated);

    // Una mutazione che non compila non si conta come uccisa.
    $lint = [];
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $lint, $lintStatus);

    if ($lintStatus !== 0) {
        file_put_contents($path, $originals[$name]);
        $broken++;
        printf("  %-18s %-12s %6d  non compila, scartata\n", $name, $site['transform'], $site['line']);

        continue;
    }

    $failed = failedCases($repositoryRoot);
    file_put_contents($path, $originals[$name]);

    if (file_get_contents($path) !== $originals[$name]) {
        fwrite(STDERR, 'Il file ' . $name . " non è tornato quello di prima: fermarsi qui è meno peggio che continuare.\n");
        exit(2);
    }

    $score[$name] ??= ['killed' => 0, 'applied' => 0];
    $score[$name]['applied']++;

    if ($failed === null || $failed > 0) {
        $killed++;
        $score[$name]['killed']++;
        printf(
            "  %-18s %-12s %6d  uccisa, %s\n",
            $name,
            $site['transform'],
            $site['line'],
            $failed === null ? 'la suite non è arrivata in fondo' : casesSaid($failed),
        );

        continue;
    }

    $survived++;
    printf("  %-18s %-12s %6d  SOPRAVVISSUTA\n", $name, $site['transform'], $site['line']);
    $notes[] = sprintf(
        '%s:%d %s, la riga diventa %s e nessun caso se ne accorge',
        $name,
        $site['line'],
        $site['transform'],
        trim($site['after']),
    );
}

echo "\nIndice per modulo, mutazioni uccise su applicate:\n";

ksort($score);

foreach ($score as $name => $counts) {
    printf(
        "  %-18s %d/%d\n",
        $name,
        $counts['killed'],
        $counts['applied'],
    );
}

printf(
    "\nApplicate %d, uccise %d, sopravvissute %d, scartate perché non compilavano %d.\n",
    $killed + $survived,
    $killed,
    $survived,
    $broken,
);

if ($survived === 0) {
    echo "Ogni mutazione applicata al dominio e alla sicurezza ha fatto fallire almeno un caso.\n";
    exit(0);
}

echo "\nDa coprire:\n";

foreach ($notes as $note) {
    echo '  [--] ' . $note . "\n";
}

echo "\nUna mutazione sopravvissuta non dice che quel codice è sbagliato: dice che se lo diventasse, qui non se ne accorgerebbe nessuno.\n";
exit(1);
