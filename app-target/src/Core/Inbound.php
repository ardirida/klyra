<?php
declare(strict_types=1);

namespace Wf\Core;

use Wf\Domain\SafeText;

/** Il controllo d'ingresso: host, schema, dimensioni e redirezione allo schema giusto. Metodi puri. */
final class Inbound
{
    /** Il corpo massimo di una richiesta senza file: un mebibyte. */
    public const MAX_BODY_BYTES = 1048576;

    /** Il corpo massimo di un invio con file: tre mebibyte, lo stesso tetto dichiarato a PHP. */
    public const MAX_UPLOAD_BYTES = 3145728;

    /** Quanti campi al massimo porta una richiesta: duecento. */
    public const MAX_FIELDS = 200;

    /** Quanto può annidarsi una struttura arrivata da fuori: otto livelli. */
    public const MAX_DEPTH = 8;

    /** Quanti byte occupano le due specie di indirizzo, e quanti se ne tengono per nominare la rete. */
    private const SHORT_ADDRESS_BYTES = 4;
    private const LONG_ADDRESS_BYTES = 16;
    private const SHORT_BLOCK_BYTES = 3;
    private const LONG_BLOCK_BYTES = 8;

    /**
     * I contesti di partenza ammessi: la nostra origine e nessuna pagina.
     *
     * @var list<string>
     */
    public const OWN_SITES = ['same-origin', 'none'];

    /** Quello che un browser scrive al posto della propria origine quando non la dichiara. */
    public const OPAQUE_ORIGIN = 'null';

    /** Il corpo dichiara più byte di quanti se ne accettino. */
    public const BODY = OversizeReason::Body->value;

    /** Il corpo è stato annunciato ma non ha dato campi: di solito l'ha tagliato un tetto più basso prima. */
    public const TRUNCATED = OversizeReason::Truncated->value;

    /** I campi sono più di quanti se ne accettino. */
    public const FIELDS = OversizeReason::Fields->value;

    /** Una struttura si annida più a fondo di quanto si accetti. */
    public const DEPTH = OversizeReason::Depth->value;

    /** Il tipo di corpo con cui viaggia un file. */
    private const UPLOAD_TYPE = 'multipart/form-data';

    /** I tipi di corpo che PHP trasforma in campi. */
    private const FORM_TYPES = ['application/x-www-form-urlencoded', self::UPLOAD_TYPE];

    /** I due nomi con cui una richiesta si dichiara preparazione, e la parola che lo dice; decidono solo l'ordine sotto carico. */
    public const PURPOSE_HEADER = 'HTTP_SEC_PURPOSE';
    public const PURPOSE_LEGACY_HEADER = 'HTTP_PURPOSE';
    public const PURPOSE_PREFETCH = 'prefetch';

    /** I bit di un byte, per scrivere la lunghezza del prefisso di rete tenuto. */
    private const BITS_PER_BYTE = 8;

    /** La porta di HTTPS, come il server la scrive nella variabile della porta. */
    private const HTTPS_PORT = '443';

    /**
     * L'host della richiesta nella forma dell'elenco ammesso, oppure null se è malformato.
     *
     * @param array<string, mixed> $server
     */
    public static function host(array $server): ?string
    {
        $raw = $server['HTTP_HOST'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $host = self::withoutPort(strtolower(trim($raw)));
        if ($host === null) {
            return null;
        }

        if (strlen($host) > 1 && str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }

        if (preg_match('/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$|^\[[0-9a-f:]+\]$/', $host) !== 1) {
            return null;
        }

        return $host;
    }

    /**
     * Lo schema con cui la richiesta è arrivata; l'intestazione di inoltro vale solo da un proxy dichiarato.
     *
     * @param array<string, mixed> $server
     * @param list<string> $allowedProxies
     */
    public static function scheme(array $server, array $allowedProxies): string
    {
        $direct = $server['HTTPS'] ?? null;
        if (is_string($direct) && $direct !== '' && strtolower($direct) !== 'off') {
            return 'https';
        }

        if ((string) ($server['SERVER_PORT'] ?? '') === self::HTTPS_PORT) {
            return 'https';
        }

        $origin = (string) ($server['REMOTE_ADDR'] ?? '');
        if ($origin === '' || !in_array($origin, $allowedProxies, true)) {
            return 'http';
        }

        $forwarded = (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '');
        $first = strtolower(trim(explode(',', $forwarded)[0]));

        return $first === 'https' ? 'https' : 'http';
    }

    /** Lo schema dichiarato dal base URL della configurazione. */
    public static function declaredScheme(string $baseUrl): string
    {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

        return is_string($scheme) ? strtolower($scheme) : '';
    }

    /** Dove rimandare una richiesta con lo schema sbagliato, costruito sul base URL e mai sull'header Host. */
    public static function target(string $baseUrl, string $uri): string
    {
        $clean = self::withoutControlCharacters($uri);

        $path = parse_url($clean, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        $query = parse_url($clean, PHP_URL_QUERY);
        $tail = is_string($query) && $query !== '' ? '?' . $query : '';

        return rtrim($baseUrl, '/') . $path . $tail;
    }

    /**
     * Il motivo per cui la richiesta si rifiuta per dimensione prima di guardarla, oppure null.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     * @param array<string, mixed> $files
     */
    public static function oversize(array $server, array $query, array $form, array $files): ?string
    {
        $declared = $server['CONTENT_LENGTH'] ?? null;
        $length = is_string($declared) || is_int($declared) ? (int) $declared : 0;

        if ($length > self::ceiling($server)) {
            return self::BODY;
        }

        if ($length > 0 && $form === [] && $files === [] && self::carriesForm($server)) {
            return self::TRUNCATED;
        }

        if (count($query) + count($form) + count($files) > self::MAX_FIELDS) {
            return self::FIELDS;
        }

        if (self::deeperThan(self::MAX_DEPTH, $query) || self::deeperThan(self::MAX_DEPTH, $form)) {
            return self::DEPTH;
        }

        return null;
    }

    /**
     * Se l'indirizzo porta parametri che l'interprete ha fatto sparire, per nomi ripetuti o confusi.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     */
    public static function collapsed(array $server, array $query): bool
    {
        $written = $server['QUERY_STRING'] ?? null;

        return is_string($written) && count($query) !== self::parameters($written);
    }

    /** Quanti parametri l'indirizzo dichiara, contando le coppie non vuote. */
    private static function parameters(string $written): int
    {
        $declared = 0;

        foreach (explode('&', $written) as $pair) {
            if ($pair !== '') {
                $declared++;
            }
        }

        return $declared;
    }

    /** Se il nome di un file caricato si legge diverso da com'è scritto, con caratteri di direzione o di rottura. */
    public static function misleadingName(string $name): bool
    {
        return SafeText::reversesReading($name) || $name !== self::withoutControlCharacters($name);
    }

    /**
     * Se chi chiede aspetta dati invece di una pagina.
     *
     * @param array<string, mixed> $server
     */
    public static function wantsData(array $server, string $method): bool
    {
        return self::asksData($server);
    }

    /**
     * Se chi chiede ha dichiarato di volere dati: cambia la forma della risposta, non i controlli.
     *
     * @param array<string, mixed> $server
     */
    public static function asksData(array $server): bool
    {
        $accepted = $server['HTTP_ACCEPT'] ?? '';

        return is_string($accepted) && str_contains($accepted, 'application/json');
    }

    /**
     * Se la richiesta è una preparazione del browser; nel dubbio vale come navigazione vera.
     *
     * @param array<string, mixed> $server
     */
    public static function prepared(array $server): bool
    {
        foreach ([self::PURPOSE_HEADER, self::PURPOSE_LEGACY_HEADER] as $header) {
            $declared = $server[$header] ?? '';

            if (is_string($declared) && str_contains(strtolower($declared), self::PURPOSE_PREFETCH)) {
                return true;
            }
        }

        return false;
    }

    /**
     * L'origine della richiesta vista dal web server, solo per l'impronta di aggregazione del registro.
     *
     * @param array<string, mixed> $server
     */
    public static function origin(array $server): string
    {
        return (string) ($server['REMOTE_ADDR'] ?? '');
    }

    /**
     * L'indirizzo da cui la richiesta arriva davvero, su cui si contano i tentativi.
     *
     * @param array<string, mixed> $server
     * @param list<string> $allowedProxies
     */
    public static function client(array $server, array $allowedProxies): string
    {
        $direct = self::origin($server);

        if ($direct === '' || !in_array($direct, $allowedProxies, true)) {
            return $direct;
        }

        $chain = array_map(trim(...), explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')));

        foreach (array_reverse($chain) as $step) {
            if ($step !== '' && !in_array($step, $allowedProxies, true)) {
                return $step;
            }
        }

        return $direct;
    }

    /** La rete di un indirizzo: i primi tre byte dei corti e i primi otto dei lunghi; vuota se non è un indirizzo. */
    public static function network(string $address): string
    {
        $clean = trim($address);

        if (filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        $packed = inet_pton($clean);

        if (!is_string($packed)) {
            return '';
        }

        $length = strlen($packed);

        if ($length !== self::SHORT_ADDRESS_BYTES && $length !== self::LONG_ADDRESS_BYTES) {
            return '';
        }

        $kept = $length === self::SHORT_ADDRESS_BYTES ? self::SHORT_BLOCK_BYTES : self::LONG_BLOCK_BYTES;
        $masked = substr($packed, 0, $kept) . str_repeat("\0", $length - $kept);
        $written = inet_ntop($masked);

        return $written === false ? '' : $written . '/' . ($kept * self::BITS_PER_BYTE);
    }

    /**
     * L'autorità dichiarata dalla richiesta: il nome con la porta, se c'è.
     *
     * @param array<string, mixed> $server
     */
    public static function authority(array $server): string
    {
        $raw = strtolower(trim((string) ($server['HTTP_HOST'] ?? '')));

        return strlen($raw) > 1 && str_ends_with($raw, '.') ? substr($raw, 0, -1) : $raw;
    }

    /**
     * Se la richiesta dichiara di venire da un'altra origine; un'origine nulla è un rifiuto.
     *
     * @param array<string, mixed> $server
     * @param string $origin la nostra origine, schema://host
     */
    public static function foreignOrigin(array $server, string $origin): bool
    {

        $declared = strtolower(trim((string) ($server['HTTP_ORIGIN'] ?? '')));
        $site = strtolower(trim((string) ($server['HTTP_SEC_FETCH_SITE'] ?? '')));
        $referrer = strtolower(trim((string) ($server['HTTP_REFERER'] ?? '')));

        if ($site !== '' && !in_array($site, self::OWN_SITES, true)) {
            return true;
        }

        if ($declared === '' && $site === '') {
            return $referrer === '' || !self::sameOrigin($referrer, $origin);
        }

        if ($declared === '' || $declared === strtolower($origin)) {
            return false;
        }

        return $declared !== self::OPAQUE_ORIGIN || $site === '';
    }

    /** Se un indirizzo comincia con la nostra origine seguita da un confine. */
    private static function sameOrigin(string $address, string $origin): bool
    {
        $ours = strtolower($origin);

        return $address === $ours
            || str_starts_with($address, $ours . '/')
            || str_starts_with($address, $ours . '?')
            || str_starts_with($address, $ours . '#');
    }

    /**
     * Il tetto in byte del corpo di questa richiesta, scelto dal tipo dichiarato.
     *
     * @param array<string, mixed> $server
     */
    private static function ceiling(array $server): int
    {
        return self::declaredType($server, self::UPLOAD_TYPE)
            ? self::MAX_UPLOAD_BYTES
            : self::MAX_BODY_BYTES;
    }

    /**
     * Se il corpo è di quelli che PHP trasforma in campi.
     *
     * @param array<string, mixed> $server
     */
    private static function carriesForm(array $server): bool
    {
        foreach (self::FORM_TYPES as $known) {
            if (self::declaredType($server, $known)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Se la richiesta dichiara il tipo di corpo dato, confrontato come prefisso.
     *
     * @param array<string, mixed> $server
     */
    private static function declaredType(array $server, string $known): bool
    {
        $type = strtolower(trim((string) ($server['CONTENT_TYPE'] ?? '')));

        return str_starts_with($type, $known);
    }

    /**
     * Se una struttura si annida oltre i livelli concessi, con un costo che non dipende da lei.
     *
     * @param array<array-key, mixed> $value
     */
    private static function deeperThan(int $allowance, array $value): bool
    {
        if ($allowance < 1) {
            return true;
        }

        foreach ($value as $item) {
            if (is_array($item) && self::deeperThan($allowance - 1, $item)) {
                return true;
            }
        }

        return false;
    }

    /** Toglie la porta da un host, anche da un indirizzo IPv6 fra parentesi quadre. */
    private static function withoutPort(string $value): ?string
    {
        if (str_starts_with($value, '[')) {
            $end = strpos($value, ']');
            if ($end === false) {
                return null;
            }
            $rest = substr($value, $end + 1);

            return $rest === '' || preg_match('/^:[0-9]{1,5}$/', $rest) === 1
                ? substr($value, 0, $end + 1)
                : null;
        }

        $parts = explode(':', $value);
        if (count($parts) > 2) {
            return null;
        }

        if (isset($parts[1]) && preg_match('/^[0-9]{1,5}$/', $parts[1]) !== 1) {
            return null;
        }

        return $parts[0];
    }

    /** Un testo senza i caratteri di controllo, che in un nome di file o in un registro ingannano chi legge. */
    private static function withoutControlCharacters(string $value): string
    {
        return (string) preg_replace('/[\x00-\x1f\x7f]/', '', $value);
    }
}
