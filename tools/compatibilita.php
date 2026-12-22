<?php
declare(strict_types=1);

/**
 * Cerca nel codice la sintassi che il minimo di PHP dichiarato non sa leggere.
 *
 * Uso, dalla radice del repository:
 *
 *     php tools/compatibilita.php            il codice dell'applicazione
 *     php tools/compatibilita.php --elenco   che cosa lo strumento sa riconoscere
 *
 * Il minimo si legge dalla costante dell'applicazione. La tabella elenca le forme e le funzioni posteriori al minimo che
 * il progetto può incontrare: non è completa, ma non deve mai accusare una forma che il minimo accetta. Il confronto si
 * fa sui token. La prima metà del file è pura; chi lo include ottiene solo quella.
 *
 * Esiti: 0 nessun file supera il minimo, 1 almeno uno lo supera, 2 cartella assente, minimo illeggibile o argomento
 * sconosciuto.
 */

final class LanguageLevel
{
    /**
     * Le forme del linguaggio, con la versione che le ha introdotte e un nome comprensibile.
     *
     * @var array<string, array{version: string, label: string}>
     */
    public const FEATURES = [
        'typed_class_constant' => [
            'version' => '8.3',
            'label' => 'costante di classe con il tipo dichiarato',
        ],
        'dynamic_class_constant' => [
            'version' => '8.3',
            'label' => 'costante di classe letta da un nome calcolato',
        ],
        'readonly_anonymous_class' => [
            'version' => '8.3',
            'label' => 'classe anonima dichiarata di sola lettura',
        ],
        'override_attribute' => [
            'version' => '8.3',
            'label' => 'attributo che dichiara la sovrascrittura di un metodo',
        ],
        'property_hook' => [
            'version' => '8.4',
            'label' => 'proprietà con un corpo di lettura o di scrittura',
        ],
        'asymmetric_visibility' => [
            'version' => '8.4',
            'label' => 'proprietà con la scrittura più chiusa della lettura',
        ],
        'new_without_parentheses' => [
            'version' => '8.4',
            'label' => 'accesso attaccato a una costruzione senza parentesi intorno',
        ],
        'deprecated_attribute' => [
            'version' => '8.4',
            'label' => 'attributo che dichiara qualcosa di sconsigliato',
        ],
        'pipe_operator' => [
            'version' => '8.5',
            'label' => 'operatore che passa una espressione alla funzione seguente',
        ],
        'void_cast' => [
            'version' => '8.5',
            'label' => 'conversione che dichiara di buttare via il risultato',
        ],
        'nodiscard_attribute' => [
            'version' => '8.5',
            'label' => 'attributo che vieta di ignorare il risultato',
        ],
    ];

    /**
     * Le funzioni della libreria standard, con la versione che le ha portate.
     *
     * @var array<string, string>
     */
    public const FUNCTIONS = [
        'json_validate' => '8.3',
        'mb_str_pad' => '8.3',
        'str_increment' => '8.3',
        'str_decrement' => '8.3',
        'stream_context_set_options' => '8.3',
        'array_find' => '8.4',
        'array_find_key' => '8.4',
        'array_any' => '8.4',
        'array_all' => '8.4',
        'mb_trim' => '8.4',
        'mb_ltrim' => '8.4',
        'mb_rtrim' => '8.4',
        'mb_ucfirst' => '8.4',
        'mb_lcfirst' => '8.4',
        'bcdivmod' => '8.4',
        'request_parse_body' => '8.4',
        'http_get_last_response_headers' => '8.4',
        'http_clear_last_response_headers' => '8.4',
        'array_first' => '8.5',
        'array_last' => '8.5',
        'get_error_handler' => '8.5',
        'get_exception_handler' => '8.5',
        'locale_is_right_to_left' => '8.5',
    ];

    /**
     * Gli attributi che una versione ha portato con sé.
     *
     * @var array<string, string>
     */
    private const ATTRIBUTES = [
        'override' => 'override_attribute',
        'deprecated' => 'deprecated_attribute',
        'nodiscard' => 'nodiscard_attribute',
    ];

    /** Il minimo dichiarato, letto dal file che lo dichiara; null se la costante manca. */
    public static function minimumFrom(string $source): ?string
    {
        $matched = preg_match(
            '/\bMINIMUM_PHP\s*=\s*[\'"]([0-9]+\.[0-9]+(?:\.[0-9]+)?)[\'"]/',
            $source,
            $captured,
        );

        return $matched === 1 ? $captured[1] : null;
    }

    /** Se una versione sta sopra il minimo. */
    public static function above(string $version, string $minimum): bool
    {
        return version_compare($version, $minimum, '>');
    }

    /**
     * Le forme posteriori al minimo nel testo, in ordine di riga.
     *
     * @return list<array{line: int, version: string, what: string}>
     */
    public static function findings(string $code, string $minimum): array
    {
        $found = array_values(array_filter(
            self::scan($code),
            static fn (array $one): bool => self::above($one['version'], $minimum),
        ));

        usort($found, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return $found;
    }

    /**
     * Tutte le forme riconosciute nel testo, senza confronto con il minimo.
     *
     * @return list<array{line: int, version: string, what: string}>
     */
    public static function scan(string $code): array
    {
        $tokens = self::significant($code);
        $total = count($tokens);
        $found = [];

        for ($index = 0; $index < $total; $index++) {
            foreach (self::at($tokens, $index) as $name) {
                $found[] = [
                    'line' => $tokens[$index]['line'],
                    'version' => self::FEATURES[$name]['version'],
                    'what' => self::FEATURES[$name]['label'],
                ];
            }

            $function = self::functionAt($tokens, $index);

            if ($function !== null) {
                $found[] = [
                    'line' => $tokens[$index]['line'],
                    'version' => self::FUNCTIONS[$function],
                    'what' => 'la funzione ' . $function . '()',
                ];
            }
        }

        return $found;
    }

    /**
     * Le forme che cominciano sul token dato; più di una solo per gli attributi.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     *
     * @return list<string>
     */
    private static function at(array $tokens, int $index): array
    {
        $token = $tokens[$index];
        $id = $token['id'];
        $text = $token['text'];

        if ($id === T_ATTRIBUTE) {
            return self::attributesAt($tokens, $index);
        }

        if (preg_match('/^(public|private|protected)\s*\(\s*set\s*\)$/i', $text) === 1) {
            return ['asymmetric_visibility'];
        }

        if ($text === '|>') {
            return ['pipe_operator'];
        }

        if ($text === '|' && ($tokens[$index + 1]['text'] ?? '') === '>') {
            return ['pipe_operator'];
        }

        if (preg_match('/^\(\s*void\s*\)$/i', $text) === 1) {
            return ['void_cast'];
        }

        if ($text === '('
            && strcasecmp((string) ($tokens[$index + 1]['text'] ?? ''), 'void') === 0
            && ($tokens[$index + 2]['text'] ?? '') === ')'
        ) {
            return ['void_cast'];
        }

        if ($id === T_CONST && self::isTypedConstant($tokens, $index)) {
            return ['typed_class_constant'];
        }

        if ($id === T_DOUBLE_COLON && self::isDynamicConstant($tokens, $index)) {
            return ['dynamic_class_constant'];
        }

        if ($id === T_NEW) {
            $names = [];

            if (self::follows($tokens, $index, [T_READONLY, T_CLASS])) {
                $names[] = 'readonly_anonymous_class';
            }

            if (self::isNewWithoutParentheses($tokens, $index)) {
                $names[] = 'new_without_parentheses';
            }

            return $names;
        }

        if ($id === T_VARIABLE && self::isPropertyHook($tokens, $index)) {
            return ['property_hook'];
        }

        return [];
    }

    /**
     * Il nome di una funzione posteriore chiamata qui, oppure null. Un metodo o una dichiarazione non contano.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     */
    private static function functionAt(array $tokens, int $index): ?string
    {
        $token = $tokens[$index];

        if ($token['id'] !== T_STRING && $token['id'] !== T_NAME_FULLY_QUALIFIED) {
            return null;
        }

        if (($tokens[$index + 1]['text'] ?? '') !== '(') {
            return null;
        }

        $previous = $tokens[$index - 1]['id'] ?? 0;

        if (in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
            return null;
        }

        $name = strtolower(ltrim($token['text'], '\\'));

        return isset(self::FUNCTIONS[$name]) ? $name : null;
    }

    /**
     * Gli attributi del gruppo che si apre qui, letti solo dove un attributo può stare.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     *
     * @return list<string>
     */
    private static function attributesAt(array $tokens, int $index): array
    {
        $total = count($tokens);
        $depth = 1;
        $expected = true;
        $names = [];

        for ($cursor = $index + 1; $cursor < $total && $depth > 0; $cursor++) {
            $text = $tokens[$cursor]['text'];
            $id = $tokens[$cursor]['id'];

            if ($id === T_ATTRIBUTE || $text === '[' || $text === '(') {
                $depth++;
                $expected = false;

                continue;
            }

            if ($text === ']' || $text === ')') {
                $depth--;
                $expected = $depth === 1;

                continue;
            }

            if ($text === ',' && $depth === 1) {
                $expected = true;

                continue;
            }

            if ($expected && in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED], true)) {
                $name = strtolower(ltrim($text, '\\'));

                if (isset(self::ATTRIBUTES[$name])) {
                    $names[] = self::ATTRIBUTES[$name];
                }
            }

            $expected = false;
        }

        return $names;
    }

    /**
     * Se la dichiarazione che comincia qui dà un tipo alla costante.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     */
    private static function isTypedConstant(array $tokens, int $index): bool
    {
        $total = count($tokens);
        $between = 0;

        for ($cursor = $index + 1; $cursor < $total; $cursor++) {
            $text = $tokens[$cursor]['text'];

            if ($text === '=') {
                return $between > 1;
            }

            if ($text === ';' || $text === '{' || $text === '}') {
                return false;
            }

            $between++;
        }

        return false;
    }

    /**
     * Se i due punti doppi leggono una costante con il nome calcolato.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     */
    private static function isDynamicConstant(array $tokens, int $index): bool
    {
        if (($tokens[$index + 1]['text'] ?? '') !== '{') {
            return false;
        }

        $total = count($tokens);
        $depth = 0;

        for ($cursor = $index + 1; $cursor < $total; $cursor++) {
            $text = $tokens[$cursor]['text'];

            if ($text === '{') {
                $depth++;

                continue;
            }

            if ($text === '}') {
                $depth--;

                if ($depth === 0) {
                    return ($tokens[$cursor + 1]['text'] ?? '') !== '(';
                }
            }
        }

        return false;
    }

    /**
     * Se qui si accede a un oggetto appena costruito senza parentesi intorno alla costruzione.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     */
    private static function isNewWithoutParentheses(array $tokens, int $index): bool
    {
        $total = count($tokens);
        $depth = 0;

        for ($cursor = $index + 1; $cursor < $total; $cursor++) {
            $text = $tokens[$cursor]['text'];

            if ($tokens[$cursor]['id'] === T_CLASS) {
                return false;
            }

            if ($text === '(') {
                $depth++;

                continue;
            }

            if ($text === ')') {
                $depth--;

                if ($depth === 0) {
                    $next = $tokens[$cursor + 1] ?? null;

                    if ($next === null) {
                        return false;
                    }

                    return in_array($next['id'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)
                        || $next['text'] === '[';
                }

                continue;
            }

            if ($depth === 0 && in_array($text, [';', ',', '{', '}', ']'], true)) {
                return false;
            }
        }

        return false;
    }

    /**
     * Se la variabile che sta qui è una proprietà con un corpo.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     */
    private static function isPropertyHook(array $tokens, int $index): bool
    {
        if (($tokens[$index + 1]['text'] ?? '') !== '{') {
            return false;
        }

        $modifiers = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR];
        $crossable = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_STATIC, T_READONLY, T_CALLABLE];

        for ($cursor = $index - 1; $cursor >= 0; $cursor--) {
            $id = $tokens[$cursor]['id'];
            $text = $tokens[$cursor]['text'];

            if (in_array($id, $modifiers, true)) {
                return true;
            }

            if (preg_match('/^(public|private|protected)\s*\(\s*set\s*\)$/i', $text) === 1) {
                return true;
            }

            if (in_array($id, $crossable, true) || in_array($text, ['?', '|', '&'], true)) {
                continue;
            }

            return false;
        }

        return false;
    }

    /**
     * Se i token che seguono sono, nell'ordine, quelli dati.
     *
     * @param list<array{id: int, text: string, line: int}> $tokens
     * @param list<int> $wanted
     */
    private static function follows(array $tokens, int $index, array $wanted): bool
    {
        foreach ($wanted as $offset => $id) {
            if (($tokens[$index + $offset + 1]['id'] ?? 0) !== $id) {
                return false;
            }
        }

        return true;
    }

    /**
     * I token senza spazi e commenti, ciascuno con la sua riga.
     *
     * @return list<array{id: int, text: string, line: int}>
     */
    private static function significant(string $code): array
    {
        $out = [];
        $line = 1;

        foreach (token_get_all($code) as $token) {
            if (!is_array($token)) {
                $out[] = ['id' => 0, 'text' => $token, 'line' => $line];

                continue;
            }

            $skip = in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);

            if (!$skip) {
                $out[] = ['id' => $token[0], 'text' => $token[1], 'line' => $token[2]];
            }

            $line = $token[2] + substr_count($token[1], "\n");
        }

        return $out;
    }
}

// Il comando: da qui si guardano i file.

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$argument = $argv[1] ?? null;

if ($argument !== null && $argument !== '--elenco') {
    fwrite(STDERR, 'Argomento sconosciuto: ' . $argument . ". Uso: php tools/compatibilita.php [--elenco]\n");

    exit(2);
}

if ($argument === '--elenco') {
    $rows = [];

    foreach (LanguageLevel::FEATURES as $feature) {
        $rows[] = [$feature['version'], $feature['label']];
    }

    foreach (LanguageLevel::FUNCTIONS as $name => $version) {
        $rows[] = [$version, 'la funzione ' . $name . '()'];
    }

    usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

    printf("Le forme riconosciute, %d in tutto, ciascuna con la versione che l'ha introdotta.\n\n", count($rows));

    foreach ($rows as $row) {
        printf("  %-4s %s\n", $row[0], $row[1]);
    }

    exit(0);
}

$root = dirname(__DIR__);
$app = $root . '/app-target';
$declaring = $app . '/src/Core/Environment.php';

if (!is_dir($app)) {
    fwrite(STDERR, "La cartella dell'applicazione non esiste: " . $app . "\n");

    exit(2);
}

if (!is_file($declaring)) {
    fwrite(STDERR, 'Il file che dichiara il minimo non esiste: ' . $declaring . "\n");

    exit(2);
}

$minimum = LanguageLevel::minimumFrom((string) file_get_contents($declaring));

if ($minimum === null) {
    fwrite(STDERR, 'Il minimo supportato non si legge da ' . $declaring . ", e non si deduce.\n");

    exit(2);
}

// La cartella di stato dell'applicazione resta fuori: non è codice consegnato.
$excluded = 'app-target' . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR;
$files = [];
$walk = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS),
);

foreach ($walk as $entry) {
    $path = (string) $entry;
    $relative = substr($path, strlen($root) + 1);

    if (!str_ends_with($path, '.php') || str_starts_with($relative, $excluded)) {
        continue;
    }

    $files[$relative] = $path;
}

ksort($files);

$offending = [];
$total = 0;

foreach ($files as $relative => $path) {
    $found = LanguageLevel::findings((string) file_get_contents($path), $minimum);

    if ($found === []) {
        continue;
    }

    $offending[$relative] = $found;
    $total += count($found);
}

printf(
    "Minimo dichiarato: PHP %s, letto da %s.\nForme riconosciute: %d.\n\n",
    $minimum,
    substr($declaring, strlen($root) + 1),
    count(LanguageLevel::FEATURES) + count(LanguageLevel::FUNCTIONS),
);

if ($offending === []) {
    printf("%d file esaminati: nessuno chiede più della %s dichiarata.\n", count($files), $minimum);

    exit(0);
}

foreach ($offending as $relative => $found) {
    foreach ($found as $one) {
        printf("  [--] %s:%d chiede la %s: %s\n", $relative, $one['line'], $one['version'], $one['what']);
    }
}

printf(
    "\nRighe che chiedono più della %s dichiarata: %d, in %d file su %d esaminati. O si riscrivono, o si alza il minimo.\n",
    $minimum,
    $total,
    count($offending),
    count($files),
);

exit(1);
