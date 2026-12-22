<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/**
 * La configurazione: caricamento, convalida e lettura.
 * Nessun valore predefinito e nessun valore che spenga una difesa: senza file valido non si serve niente.
 */
final class Config
{
    /** Le forme ammesse per il nome del file, con e senza il suffisso casuale. */
    private const FILE_NAME = '/^config(-[0-9a-f]{8})?\.php$/';

    /**
     * Riceve i valori già convalidati: una configurazione sbagliata non arriva fin qui.
     *
     * @param array<string, mixed> $values già convalidati contro lo schema
     */
    private function __construct(private readonly array $values)
    {
    }

    /**
     * Cerca il file di configurazione nella cartella; due file sono un'ambiguità e fermano la richiesta.
     *
     * @return string|null il percorso, oppure null se l'applicazione non è installata
     * @throws RuntimeException se la cartella contiene più di un file di configurazione
     */
    public static function path(string $folder): ?string
    {
        $found = [];

        foreach ((array) glob($folder . '/config*.php') as $candidate) {
            if (is_string($candidate) && preg_match(self::FILE_NAME, basename($candidate)) === 1) {
                $found[] = $candidate;
            }
        }

        if (count($found) > 1) {
            throw new RuntimeException('Più di un file di configurazione in ' . $folder . '.');
        }

        return $found[0] ?? null;
    }

    /**
     * Il valore di una variabile d'ambiente testuale dichiarata, oppure null.
     *
     * @throws InvalidConfig se la variabile non è dichiarata come testo o il valore non è valido
     */
    public static function environmentText(string $name): ?string
    {
        $value = self::environment($name, 'string');

        return is_string($value) ? $value : null;
    }

    /**
     * Il valore di una variabile d'ambiente intera dichiarata, oppure null. Solo cifre decimali.
     *
     * @throws InvalidConfig se la variabile non è dichiarata come intero o il valore non è valido
     */
    public static function environmentNumber(string $name): ?int
    {
        $value = self::environment($name, 'int');

        return is_int($value) ? $value : null;
    }

    /**
     * L'unico punto che legge l'ambiente del processo.
     *
     * @throws InvalidConfig
     */
    private static function environment(string $name, string $type): string|int|null
    {
        $rule = ConfigSchema::ENVIRONMENT_VARIABLES[$name] ?? null;

        if ($rule === null || $rule['type'] !== $type) {
            throw new InvalidConfig([$name]);
        }

        $raw = getenv($name);

        if ($raw === false) {
            return null;
        }

        $value = $type === 'int' && preg_match('/^[0-9]{1,9}$/D', $raw) === 1 ? (int) $raw : $raw;

        if (!self::matches($rule, $value)) {
            throw new InvalidConfig([$name]);
        }

        return $value;
    }

    /**
     * Legge il file e lo convalida.
     *
     * @throws InvalidConfig se il contenuto non rispetta lo schema
     */
    public static function fromFile(string $file): self
    {
        $values = require $file;

        if (!is_array($values)) {
            throw new InvalidConfig([InvalidConfig::ROOT]);
        }

        return self::load($values);
    }

    /**
     * Applica lo schema ai valori, raccogliendo tutte le chiavi sbagliate prima di fermarsi. Pura.
     *
     * @param array<string, mixed> $values
     * @throws InvalidConfig
     */
    public static function load(array $values): self
    {
        $problems = [];

        foreach (ConfigSchema::SCHEMA as $key => $rule) {
            if (!array_key_exists($key, $values) || !self::matches($rule, $values[$key])) {
                $problems[] = $key;
            }
        }

        foreach (array_keys($values) as $key) {
            if (!array_key_exists($key, ConfigSchema::SCHEMA)) {
                $problems[] = (string) $key;
            }
        }

        if ($problems !== []) {
            throw new InvalidConfig($problems);
        }

        return new self($values);
    }

    /**
     * Applica lo schema alle sole chiavi chieste, per gli strumenti da riga di comando.
     *
     * @param array<string, mixed> $values
     * @param list<string> $keys
     * @throws InvalidConfig se una chiave chiesta manca, non è nello schema o non è valida
     */
    public static function only(array $values, array $keys): self
    {
        $problems = [];
        $picked = [];

        foreach ($keys as $key) {
            $rule = ConfigSchema::SCHEMA[$key] ?? null;

            if ($rule === null || !array_key_exists($key, $values) || !self::matches($rule, $values[$key])) {
                $problems[] = $key;

                continue;
            }

            $picked[$key] = $values[$key];
        }

        if ($problems !== []) {
            throw new InvalidConfig($problems);
        }

        return new self($picked);
    }

    /** Un valore di testo della configurazione. Una chiave sbagliata ferma tutto invece di dare un vuoto. */
    public function text(string $key): string
    {
        $value = $this->values[$key] ?? null;
        if (!is_string($value)) {
            throw new RuntimeException('Chiave di configurazione inesistente o non testuale: ' . $key . '.');
        }

        return $value;
    }

    /** Un numero intero della configurazione. Una chiave sbagliata ferma tutto. */
    public function number(string $key): int
    {
        $value = $this->values[$key] ?? null;
        if (!is_int($value)) {
            throw new RuntimeException('Chiave di configurazione inesistente o non intera: ' . $key . '.');
        }

        return $value;
    }

    /** Un sì o un no della configurazione. Una chiave sbagliata ferma tutto. */
    public function flag(string $key): bool
    {
        $value = $this->values[$key] ?? null;
        if (!is_bool($value)) {
            throw new RuntimeException('Chiave di configurazione inesistente o non booleana: ' . $key . '.');
        }

        return $value;
    }

    /**
     * Un elenco di testi della configurazione. Una chiave sbagliata ferma tutto.
     *
     * @return list<string>
     */
    public function items(string $key): array
    {
        $value = $this->values[$key] ?? null;
        if (!is_array($value)) {
            throw new RuntimeException('Chiave di configurazione inesistente o non elenco: ' . $key . '.');
        }

        return array_values(array_map(static fn (mixed $entry): string => (string) $entry, $value));
    }

    /** Confronto esatto fra l'host della richiesta e l'elenco ammesso, mai per suffisso. */
    public function hostAllowed(string $host): bool
    {
        return in_array($host, $this->items(ConfigSchema::APP_ALLOWED_HOSTS), true);
    }

    /**
     * Se un valore rispetta la sua regola: tipo, lunghezza, intervallo o forma.
     *
     * @param array<string, mixed> $rule
     */
    private static function matches(array $rule, mixed $value): bool
    {
        return match ($rule['type']) {
            ConfigSchema::TYPE_STRING => is_string($value)
                && strlen($value) >= $rule['min']
                && strlen($value) <= $rule['max']
                && self::matchesShape($rule, $value),
            ConfigSchema::TYPE_INT => is_int($value) && $value >= $rule['min'] && $value <= $rule['max'],
            ConfigSchema::TYPE_BOOL => is_bool($value),
            ConfigSchema::TYPE_LIST => self::matchesList($rule, $value),
            ConfigSchema::TYPE_URL => is_string($value) && self::validBaseUrl($value),
            ConfigSchema::TYPE_EMAIL => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
        };
    }

    /**
     * Se un elenco ha il numero giusto di voci e ogni voce rispetta la forma chiesta.
     *
     * @param array<string, mixed> $rule
     */
    private static function matchesList(array $rule, mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        if (count($value) < $rule['min'] || count($value) > $rule['max']) {
            return false;
        }

        foreach ($value as $entry) {
            if (!is_string($entry) || $entry === '' || strlen($entry) > $rule['length']) {
                return false;
            }
            if (!self::matchesShape($rule, $entry)) {
                return false;
            }
        }

        return true;
    }

    /** Il percorso da cui si serve l'applicazione: un solo segmento. */
    private const BASE_PATH_SHAPE = '#^/[A-Za-z0-9_-]{1,40}$#';

    /**
     * Se un testo ha la forma chiesta dalla sua regola; senza una forma dichiarata va sempre bene.
     *
     * @param array<string, mixed> $rule
     */
    private static function matchesShape(array $rule, string $value): bool
    {
        $shape = $rule['shape'] ?? null;

        return !is_string($shape) || preg_match($shape, $value) === 1;
    }

    /** Il base URL: assoluto, senza credenziali né ricerca, in https salvo l'anello locale, con un solo segmento. */
    private static function validBaseUrl(string $value): bool
    {
        $parts = parse_url($value);
        if (!is_array($parts)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if ($host === '' || ($path !== '' && $path !== '/' && preg_match(self::BASE_PATH_SHAPE, $path) !== 1)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        $scheme = (string) ($parts['scheme'] ?? '');

        return $scheme === 'https'
            || ($scheme === 'http' && in_array($host, ConfigSchema::HOSTS_WITHOUT_TLS, true));
    }
}
