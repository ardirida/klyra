<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;
use Wf\Core\Config;
use Wf\Core\ConfigSchema;
use Wf\Core\Features;
use Wf\Core\InvalidConfig;
use Wf\Core\Language;

/**
 * Come nasce il file di configurazione e che cosa chiede a chi installa.
 *
 * Chi installa dichiara database e indirizzo; i segreti li sorteggia il codice. Le altre scelte nascono chiuse.
 */
final class Setup
{
    /** I campi del modulo, nell'ordine in cui si compilano. */
    public const FIELDS = [
        'code',
        'db_host',
        'db_port',
        'db_name',
        'db_user',
        'db_password',
        'schema_user',
        'schema_password',
        'base_url',
        'allowed_hosts',
        'email_sender',
        'owner_name',
        'owner_email',
        'owner_password',
        'owner_password_repeat',
    ];

    /**
     * I campi che non si ripropongono dopo un rifiuto: le password non tornano nella pagina.
     *
     * @var list<string>
     */
    public const SECRET_FIELDS = ['db_password', 'schema_password', 'owner_password', 'owner_password_repeat'];

    /** Da quale campo viene una chiave di configurazione. */
    private const FIELD_OF = [
        ConfigSchema::DB_HOST => 'db_host',
        ConfigSchema::DB_PORT => 'db_port',
        ConfigSchema::DB_NAME => 'db_name',
        ConfigSchema::DB_USER => 'db_user',
        ConfigSchema::DB_PASSWORD => 'db_password',
        ConfigSchema::APP_BASE_URL => 'base_url',
        ConfigSchema::APP_ALLOWED_HOSTS => 'allowed_hosts',
        ConfigSchema::EMAIL_SENDER => 'email_sender',
        ConfigSchema::PRIVACY_CONTACT => 'owner_email',
    ];

    /** Lunghezza massima del nome di chi possiede l'installazione. */
    public const MAX_NAME_LENGTH = 100;

    /** Lunghezza massima di un indirizzo di posta, come la colonna. */
    public const MAX_EMAIL_LENGTH = Authentication::EMAIL_MAX;

    /** Lunghezza massima di un utente del database. */
    public const MAX_DB_USER_LENGTH = 32;

    /** Lunghezza massima di una parola d'accesso del database. */
    public const MAX_SECRET_LENGTH = 255;

    /** Lunghezza massima dell'indirizzo dell'applicazione. */
    public const MAX_URL_LENGTH = 255;

    /**
     * I valori che chi installa non sceglie: nascono chiusi e si aprono dopo.
     *
     * @var array<string, mixed>
     */
    private const FIXED = [
        ConfigSchema::DB_TIMEOUT_SECONDS => 5,
        ConfigSchema::DB_READ_HOST => '',
        ConfigSchema::DB_READ_PORT => 0,
        ConfigSchema::APP_ALLOWED_PROXIES => [],
        ConfigSchema::APP_MAX_TIME_SECONDS => 30,
        ConfigSchema::APP_WORKERS => 8,
        ConfigSchema::APP_LANGUAGE => Language::DEFAULT,
        Features::REGISTRATIONS => Features::MARKERS[Features::REGISTRATIONS]['safe'],
        Features::DEVELOPMENT => Features::MARKERS[Features::DEVELOPMENT]['safe'],
        Features::RETENTION => Features::MARKERS[Features::RETENTION]['safe'],
        Features::IMPORT => Features::MARKERS[Features::IMPORT]['safe'],
        Features::INVITATIONS => Features::MARKERS[Features::INVITATIONS]['safe'],
        Features::PROJECTIONS => Features::MARKERS[Features::PROJECTIONS]['safe'],
        Features::MAIL => Features::MARKERS[Features::MAIL]['safe'],
        ConfigSchema::CACHE_SHARED_HOST => '',
        ConfigSchema::CACHE_SHARED_PORT => 0,
        ConfigSchema::CACHE_SHARED_TIMEOUT_SECONDS => 1,
        ConfigSchema::CACHE_SHARED_PASSWORD => '',
        ConfigSchema::SECURITY_RETIRED_KEYS => [],
        ConfigSchema::SECURITY_ARGON2_MEMORY_KIB => self::ARGON2_MEMORY_KIB,
        ConfigSchema::SECURITY_ARGON2_ITERATIONS => self::ARGON2_ITERATIONS,
        ConfigSchema::SECURITY_ARGON2_PARALLELISM => self::ARGON2_PARALLELISM,
        // I dati del fornitore restano vuoti finché non si scrivono nella configurazione.
        ConfigSchema::OPERATOR_NAME => '',
        ConfigSchema::OPERATOR_ADDRESS => '',
        ConfigSchema::OPERATOR_VAT_ID => '',
        ConfigSchema::OPERATOR_TAX_CODE => '',
        ConfigSchema::OPERATOR_REA => '',
        ConfigSchema::OPERATOR_SHARE_CAPITAL => '',
        ConfigSchema::OPERATOR_PEC => '',

        ConfigSchema::OPS_ALERT_EMAIL => '',
    ];

    /** La memoria di Argon2id, in kibibyte: sessantaquattro mebibyte. */
    public const ARGON2_MEMORY_KIB = 65536;

    /** I passaggi di Argon2id. */
    public const ARGON2_ITERATIONS = 4;

    /** I fili di Argon2id. */
    public const ARGON2_PARALLELISM = 1;

    /** Byte casuali del pepe. */
    private const PEPPER_BYTES = 32;

    /** Byte della chiave di cifratura. */
    private const ENCRYPTION_KEY_BYTES = 32;

    /** Byte casuali del segreto d'innesco. */
    private const TRIGGER_SECRET_BYTES = 32;

    /** Byte casuali della parola dell'impronta civetta. */
    private const DECOY_PASSWORD_BYTES = 32;

    /** Byte casuali del prefisso della cache. */
    private const CACHE_PREFIX_BYTES = 6;

    /** Byte casuali del suffisso del nome del file. */
    private const FILE_SUFFIX_BYTES = 4;

    /** Byte casuali del codice d'installazione. */
    private const CODE_BYTES = 16;

    /** Il file con il codice d'installazione, accanto ai lucchetti. */
    public const CODE_FILE = 'installazione.txt';

    /** Lunghezza massima del codice scritto nel modulo. */
    public const MAX_CODE_LENGTH = 64;

    /** I permessi del file: scrive chi possiede, legge il gruppo che esegue, anche la rotazione. */
    private const FILE_MODE = 0640;

    /**
     * Prepara il codice che prova l'accesso al server: lo legge solo chi ci può entrare.
     *
     * @return bool falso se il file non si è potuto scrivere
     */
    public static function prepareCode(string $folder): bool
    {
        return is_file($folder . '/' . self::CODE_FILE)
            || self::write($folder, self::CODE_FILE, bin2hex(random_bytes(self::CODE_BYTES)) . "\n");
    }

    /** Se il codice scritto nel modulo è quello del server. Senza il file nessun codice è buono. */
    public static function provesAccess(string $folder, string $written): bool
    {
        $file = $folder . '/' . self::CODE_FILE;
        $code = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $code !== '' && hash_equals($code, strtolower(trim($written)));
    }

    /** Toglie il codice, che a installazione conclusa non serve più a nessuno. */
    public static function forgetCode(string $folder): void
    {
        $file = $folder . '/' . self::CODE_FILE;

        if (is_file($file)) {
            unlink($file);
        }
    }

    /**
     * Tutti i campi da correggere, nell'ordine del modulo. Pura.
     *
     * @param array<string, string> $form
     * @param array<string, string> $secrets
     * @return list<string>
     */
    public static function problems(array $form, array $secrets): array
    {
        $problems = self::configProblems($form, $secrets)
            + self::schemaProblems($form)
            + self::ownerProblems($form);

        return array_values(array_filter(
            self::FIELDS,
            static fn (string $field): bool => isset($problems[$field]),
        ));
    }

    /**
     * I campi che producono una configurazione rifiutata dallo schema.
     *
     * @param array<string, string> $form
     * @param array<string, string> $secrets
     * @return array<string, true>
     */
    private static function configProblems(array $form, array $secrets): array
    {
        $problems = [];

        try {
            Config::load(self::values($form, $secrets));
        } catch (InvalidConfig $refused) {
            foreach ($refused->keys() as $key) {
                if (!isset(self::FIELD_OF[$key])) {
                    throw new RuntimeException('Chiave di configurazione senza campo corrispondente: ' . $key . '.');
                }

                $problems[self::FIELD_OF[$key]] = true;
            }
        }

        return $problems;
    }

    /**
     * I campi dell'identità di schema, dell'indirizzo del sito e del mittente.
     *
     * @param array<string, string> $form
     * @return array<string, true>
     */
    private static function schemaProblems(array $form): array
    {
        $problems = [];

        if (($form['schema_user'] ?? '') === '') {
            $problems['schema_user'] = true;
        } elseif (($form['schema_user'] ?? '') === ($form['db_user'] ?? '')) {
            $problems['schema_user'] = true;
        } elseif (strlen((string) ($form['schema_user'] ?? '')) > self::MAX_DB_USER_LENGTH) {
            $problems['schema_user'] = true;
        }

        if (strlen((string) ($form['schema_password'] ?? '')) > self::MAX_SECRET_LENGTH) {
            $problems['schema_password'] = true;
        }

        if (strlen((string) ($form['base_url'] ?? '')) > self::MAX_URL_LENGTH) {
            $problems['base_url'] = true;
        }

        if (strlen((string) ($form['email_sender'] ?? '')) > self::MAX_EMAIL_LENGTH) {
            $problems['email_sender'] = true;
        }

        return $problems;
    }

    /**
     * I campi del conto di chi possiede l'installazione.
     *
     * @param array<string, string> $form
     * @return array<string, true>
     */
    private static function ownerProblems(array $form): array
    {
        $problems = [];

        $name = trim($form['owner_name'] ?? '');

        $length = preg_match_all('/./us', $name);

        if ($name === '' || ($length === false ? strlen($name) : $length) > self::MAX_NAME_LENGTH) {
            $problems['owner_name'] = true;
        }

        if (Authentication::email($form['owner_email'] ?? '') === null) {
            $problems['owner_email'] = true;
        }

        if (Password::problems($form['owner_password'] ?? '', null, [Authentication::localPart($form['owner_email'] ?? ''), $name, 'klyra']) !== []) {
            $problems['owner_password'] = true;
        }

        if (($form['owner_password_repeat'] ?? '') !== ($form['owner_password'] ?? '')) {
            $problems['owner_password_repeat'] = true;
        }

        return $problems;
    }

    /**
     * I valori di configurazione da risposte e sorteggi; un valore non valido si rifiuta, non si corregge.
     *
     * @param array<string, string> $form
     * @param array<string, string> $secrets
     * @return array<string, mixed>
     */
    public static function values(array $form, array $secrets): array
    {
        $port = trim($form['db_port'] ?? '');

        $answered = [
            ConfigSchema::DB_HOST => trim($form['db_host'] ?? ''),
            ConfigSchema::DB_PORT => ctype_digit($port) ? (int) $port : 0,
            ConfigSchema::DB_NAME => trim($form['db_name'] ?? ''),
            ConfigSchema::DB_USER => trim($form['db_user'] ?? ''),
            ConfigSchema::DB_PASSWORD => (string) ($form['db_password'] ?? ''),
            ConfigSchema::APP_BASE_URL => rtrim(trim($form['base_url'] ?? ''), '/'),
            ConfigSchema::APP_ALLOWED_HOSTS => self::hosts($form['allowed_hosts'] ?? ''),
            ConfigSchema::EMAIL_SENDER => strtolower(trim($form['email_sender'] ?? '')),
            ConfigSchema::PRIVACY_CONTACT => strtolower(trim($form['owner_email'] ?? '')),
            ConfigSchema::SECURITY_ENCRYPTION_KEY => $secrets['encryption_key'] ?? '',
            ConfigSchema::SECURITY_TRIGGER_SECRET => $secrets['trigger_secret'] ?? '',
            ConfigSchema::SECURITY_DECOY_PASSWORD_HASH => $secrets['decoy_password_hash'] ?? '',
            ConfigSchema::SECURITY_PASSWORD_PEPPER => $secrets['password_pepper'] ?? '',
            ConfigSchema::SECURITY_PASSWORD_PEPPER_PREVIOUS => '',
            ConfigSchema::CACHE_SHARED_PREFIX => $secrets['cache_prefix'] ?? '',
        ];

        $values = [];

        foreach (array_keys(ConfigSchema::SCHEMA) as $key) {
            $values[$key] = $answered[$key] ?? self::FIXED[$key] ?? null;
        }

        return $values;
    }

    /**
     * Gli host ammessi, uno per riga o separati da virgola; un elenco vuoto lo rifiuta lo schema.
     *
     * @return list<string>
     */
    public static function hosts(string $written): array
    {
        $pieces = preg_split('/[\s,]+/', strtolower(trim($written)));

        if ($pieces === false) {
            return [];
        }

        return array_values(array_filter($pieces, static fn (string $host): bool => $host !== ''));
    }

    /**
     * I segreti dell'installazione: chiave di cifratura, segreto d'innesco e bersaglio civetta.
     *
     * @return array<string, string>
     */
    public static function secrets(): array
    {
        $cost = Password::cost(
            (int) self::FIXED[ConfigSchema::SECURITY_ARGON2_MEMORY_KIB],
            (int) self::FIXED[ConfigSchema::SECURITY_ARGON2_ITERATIONS],
            (int) self::FIXED[ConfigSchema::SECURITY_ARGON2_PARALLELISM],
        );

        $pepper = bin2hex(random_bytes(self::PEPPER_BYTES));

        return [
            'encryption_key' => base64_encode(random_bytes(self::ENCRYPTION_KEY_BYTES)),
            'trigger_secret' => bin2hex(random_bytes(self::TRIGGER_SECRET_BYTES)),
            'password_pepper' => $pepper,
            'decoy_password_hash' => Password::hash(bin2hex(random_bytes(self::DECOY_PASSWORD_BYTES)), $cost, new Pepper($pepper)),

            'cache_prefix' => 'wf' . bin2hex(random_bytes(self::CACHE_PREFIX_BYTES)),
        ];
    }

    /** Il nome del file, con un suffisso casuale: una protezione in più, non l'unica. */
    public static function fileName(): string
    {
        return 'config-' . bin2hex(random_bytes(self::FILE_SUFFIX_BYTES)) . '.php';
    }

    /**
     * Il testo del file, con i valori nella forma con cui PHP li rilegge. Pura.
     *
     * @param array<string, mixed> $values già convalidati
     */
    public static function render(array $values): string
    {
        $lines = [
            '<?php',
            'declare(strict_types=1);',
            '',
            '/**',
            ' * Configurazione di questa installazione.',
            ' *',
            ' * Contiene le credenziali del database e i segreti dell\'applicazione:',
            ' * non si versiona, non si copia su un\'altra installazione, non si',
            ' * manda a nessuno. Dove il filesystem rispetta i permessi, la leggono',
            ' * solo il suo proprietario e il gruppo che serve le pagine.',
            ' *',
            ' * L\'elenco autorevole delle chiavi, con tipo e intervallo di ciascuna,',
            ' * sta nello schema della configurazione dentro il codice.',
            ' *',
            ' * @return array<string, mixed>',
            ' */',
            '',
            'return [',
        ];

        foreach ($values as $key => $value) {
            $lines[] = '    ' . var_export((string) $key, true) . ' => ' . self::literal($value) . ',';
        }

        $lines[] = '];';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Scrive il file con permessi stretti, da un temporaneo e una rinomina atomica.
     *
     * @return bool falso se il file non si è potuto scrivere
     */
    public static function write(string $folder, string $fileName, string $content): bool
    {
        $temporary = $folder . '/' . $fileName . '.partial';

        if (is_file($temporary) && !unlink($temporary)) {
            return false;
        }

        $previous = umask(0077);

        try {
            $handle = fopen($temporary, 'xb');
        } finally {
            umask($previous);
        }

        if ($handle === false) {
            return false;
        }

        $written = chmod($temporary, self::FILE_MODE)
            && flock($handle, LOCK_EX)
            && fwrite($handle, $content) === strlen($content)
            && fflush($handle)
            && fsync($handle);

        fclose($handle);

        if (!$written || !rename($temporary, $folder . '/' . $fileName)) {
            unlink($temporary);

            return false;
        }

        return true;
    }

    /** Un valore nella forma con cui PHP lo rilegge. */
    private static function literal(mixed $value): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }

        return '[' . implode(', ', array_map(
            static fn (mixed $entry): string => var_export($entry, true),
            $value,
        )) . ']';
    }
}
