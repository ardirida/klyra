<?php
declare(strict_types=1);

namespace Wf\Core;

use InvalidArgumentException;
use RuntimeException;
use Stringable;
use Throwable;

/**
 * Il registro degli eventi: una riga JSON per evento, su file.
 * Maschera il dettaglio, toglie i caratteri di controllo, aggrega le righe ripetute e ruota il file.
 */
final class Logger
{
    public const DEBUG = LogLevel::Debug->value;
    public const INFO = LogLevel::Info->value;
    public const WARNING = LogLevel::Warning->value;
    public const ERROR = LogLevel::Error->value;

    /** I livelli ammessi, dal meno grave; i valori sono in italiano perché il proprietario li legge. */
    public const LEVELS = [self::DEBUG, self::INFO, self::WARNING, self::ERROR];

    /** L'evento delle righe che arrivano da PSR-3 senza un evento nel contesto. */
    public const PSR_EVENT = 'app.message';

    public const FILE_NAME = 'application.log';

    /** Lo stato della finestra di aggregazione, accanto al log e con la stessa protezione. */
    public const STATE_NAME = 'aggregation.txt';

    /** Rotazione a 5 MiB conservando cinque file ruotati: l'orizzonte oltre cui i log si perdono. */
    public const MAX_BYTES = 5242880;
    public const KEPT_FILES = 5;

    /** Per quanti giorni si conserva il registro; deve coincidere con l'inventario dei dati e l'informativa. */
    public const RETENTION_DAYS = 90;

    /** Quanto tempo copre al più il file in corso: la finestra divisa per i file conservati. */
    public const SPAN_SECONDS = self::RETENTION_DAYS * 86400 / self::KEPT_FILES;

    /** La finestra entro cui due righe identiche diventano una riga con un contatore. */
    public const WINDOW_SECONDS = 60;

    /** Quante impronte distinte la finestra segue insieme, per tenere piccolo il file di stato. */
    public const TRACKED_PRINTS = 32;

    /** Il valore del campo revision finché il manifesto di rilascio non esiste. */
    public const UNKNOWN_REVISION = 'sconosciuta';

    /** Il campo user di una richiesta non autenticata, scritto invece di essere omesso. */
    public const NO_USER = '-';

    /** I byte casuali dell'identificatore di correlazione: le otto cifre esadecimali di CORRELATION_SHAPE. */
    private const CORRELATION_BYTES = 4;

    /** Quante cifre esadecimali dell'impronta di una riga si tengono per riconoscerne le ripetizioni. */
    private const FINGERPRINT_LENGTH = 16;

    /** La forma di un'impronta nel file dello stato dell'aggregazione. */
    private const FINGERPRINT_SHAPE = '/^[0-9a-f]{' . self::FINGERPRINT_LENGTH . '}$/';

    /** I campi di una riga del file dello stato: impronta, inizio della finestra, ripetizioni. */
    private const STATE_FIELDS = 3;

    /** I byte casuali del suffisso del file temporaneo che si scrive e poi si rinomina. */
    private const TEMPORARY_SUFFIX_BYTES = 4;

    /** L'origine di ciò che parte da una riga di comando, distinta da quella di una richiesta. */
    public const COMMAND_ORIGIN = 'command';

    public const PLACEHOLDER = '[omesso]';

    /** Le chiavi il cui valore non entra mai nel registro, confrontate per sottostringa. */
    public const SENSITIVE_KEYS = [
        'password', 'token', 'email', 'csrf', 'segreto', 'secret', 'chiave', 'key', 'cookie', 'authorization',
    ];

    /** Oltre questa lunghezza il dettaglio viene troncato: una riga di log non è un archivio. */
    public const MAX_DETAIL = 500;

    /** La forma di un nome di evento: risorsa punto azione, con i trattini bassi. */
    public const EVENT_SHAPE = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/';

    public const CORRELATION_SHAPE = '/^[0-9a-f]{8}$/';

    /** La chiave e la forma dell'identificatore che il web server assegna alla richiesta. */
    public const SERVER_ID_KEY = 'HTTP_X_REQUEST_ID';
    public const SERVER_ID_SHAPE = '/^[0-9a-f]{32}$/D';
    public const NO_SERVER_ID = '-';

    /**
     * Riceve la cartella dei registri e ciò che ogni riga porta: revisione, correlazione e impronta di chi chiede.
     *
     * @param string $folder      dove vivono il registro e il suo stato
     * @param string $revision    dal manifesto di rilascio, o UNKNOWN_REVISION
     * @param string $correlation l'identificatore di questa richiesta
     * @param string $origin      entra solo nell'impronta di aggregazione
     * @param string $serverId    l'identificatore del web server, o NO_SERVER_ID
     */
    public function __construct(
        private readonly string $folder,
        private readonly string $revision,
        private readonly string $correlation,
        private readonly string $origin,
        private readonly string $serverId = self::NO_SERVER_ID,
    ) {
    }

    /**
     * L'identificatore del web server se ha la forma attesa, altrimenti NO_SERVER_ID. Pura.
     *
     * @param array<string, mixed> $server
     */
    public static function serverIdFrom(array $server): string
    {
        $candidate = $server[self::SERVER_ID_KEY] ?? null;

        return is_string($candidate) && preg_match(self::SERVER_ID_SHAPE, $candidate) === 1
            ? $candidate
            : self::NO_SERVER_ID;
    }

    /** Un identificatore di correlazione nuovo: otto cifre esadecimali, mai preso dal client. */
    public static function newCorrelation(): string
    {
        return bin2hex(random_bytes(self::CORRELATION_BYTES));
    }

    /** La revisione dal manifesto di rilascio, oppure UNKNOWN_REVISION. */
    public static function revisionFrom(string $manifest): string
    {
        return Release::read($manifest)?->revision ?? self::UNKNOWN_REVISION;
    }

    /** Il codice che lega fra loro tutte le righe di questa richiesta. */
    public function correlation(): string
    {
        return $this->correlation;
    }

    /**
     * Le otto porte di PSR-3, ognuna con il suo livello.
     *
     * @param array<string, mixed> $context
     */
    public function emergency(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Qualcosa da guardare subito.
     *
     * @param array<string, mixed> $context
     */
    public function alert(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Un guasto grave.
     *
     * @param array<string, mixed> $context
     */
    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Un errore che ha interrotto un'operazione.
     *
     * @param array<string, mixed> $context
     */
    public function error(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Qualcosa di strano che non ha interrotto niente.
     *
     * @param array<string, mixed> $context
     */
    public function warning(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Un fatto normale ma degno di nota.
     *
     * @param array<string, mixed> $context
     */
    public function notice(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Un fatto normale.
     *
     * @param array<string, mixed> $context
     */
    public function info(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Un dettaglio utile solo mentre si sviluppa.
     *
     * @param array<string, mixed> $context
     */
    public function debug(string|Stringable $message, array $context = []): void
    {
        $this->log(__FUNCTION__, $message, $context);
    }

    /**
     * Scrive una riga da PSR-3: gli otto livelli diventano i quattro del file.
     *
     * @param array<string, mixed> $context
     * @throws InvalidArgumentException se il livello non è uno degli otto di PSR-3
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $mapped = match ($level) {
            'emergency', 'alert', 'critical', 'error' => self::ERROR,
            'warning', 'notice' => self::WARNING,
            'info' => self::INFO,
            'debug' => self::DEBUG,
            default => throw new InvalidArgumentException(
                'Livello di PSR-3 sconosciuto: ' . (is_scalar($level) ? (string) $level : get_debug_type($level)) . '.',
            ),
        };

        $event = $context['event'] ?? null;
        $user = $context['user'] ?? null;
        $exception = $context['exception'] ?? null;
        $detail = self::interpolate((string) $message, $context);

        if ($exception instanceof Throwable) {
            $detail .= ' ' . $exception::class . ': ' . $exception->getMessage();
        }

        $this->write(
            $mapped,
            is_string($event) && preg_match(self::EVENT_SHAPE, $event) === 1 ? $event : self::PSR_EVENT,
            (string) $level,
            $detail,
            is_int($user) ? $user : null,
        );
    }

    /**
     * Il messaggio di PSR-3 con i segnaposto sostituiti dai valori del contesto.
     *
     * @param array<string, mixed> $context
     */
    public static function interpolate(string $message, array $context): string
    {
        $replace = [];

        foreach ($context as $key => $value) {
            if (is_bool($value)) {
                $replace['{' . $key . '}'] = $value ? 'true' : 'false';
            } elseif (is_scalar($value) || $value === null || $value instanceof Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replace);
    }

    /** Lo stesso registro con l'identificatore di un'altra richiesta, per il lavoro differito. */
    public function inherited(string $correlation): self
    {
        return new self($this->folder, $this->revision, $correlation, $this->origin, $this->serverId);
    }

    /** Se il processo scrive anche il dettaglio; statica perché il registro nasce prima della configurazione. */
    private static bool $verbose = false;

    /** Accende o spegne le righe DEBUG per questa installazione. */
    public static function verbose(bool $wanted): void
    {
        self::$verbose = $wanted;
    }

    /**
     * Scrive un evento, o conta una ripetizione. Non solleva mai: un guasto va in error_log.
     *
     * @param int|null $user l'identificativo dell'utente, mai il nome o l'email
     */
    public function write(string $level, string $event, string $outcome, string $detail, ?int $user = null): void
    {
        if ($level === self::DEBUG && !self::$verbose) {
            return;
        }

        try {
            $this->append($level, $event, $outcome, $detail, $user);
        } catch (\Throwable $failure) {
            error_log('wf: registro non scrivibile: ' . $failure->getMessage());
        }
    }

    /**
     * Compone una riga nel formato dichiarato. Pura.
     *
     * @param array{revision: string, correlation: string, user: ?int, serverId?: string} $request
     * @param array{name: string, outcome: string, repeats: int, detail: string} $event
     * @throws RuntimeException se livello, correlazione o evento non hanno la forma richiesta
     */
    public static function line(string $instant, string $level, array $request, array $event): string
    {
        $serverId = $request['serverId'] ?? self::NO_SERVER_ID;
        self::checkShape($level, $request['correlation'], $serverId, $event);

        $line = json_encode(
            [
                'time' => $instant,
                'level' => $level,
                'revision' => self::flatten($request['revision']),
                'correlation' => $request['correlation'],
                'request' => $serverId,
                'user' => $request['user'] === null ? self::NO_USER : (string) $request['user'],
                'event' => $event['name'],
                'outcome' => $event['outcome'],
                'repeats' => $event['repeats'],
                'message' => self::flatten(self::mask($event['detail'])),
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if (!is_string($line)) {
            throw new RuntimeException('Riga di registro non serializzabile: ' . json_last_error_msg() . '.');
        }

        return $line;
    }

    /**
     * Solleva se livello, correlazione, server o evento non hanno la forma richiesta.
     *
     * @param array{name: string, outcome: string, repeats: int, detail: string} $event
     * @throws RuntimeException
     */
    private static function checkShape(string $level, string $correlation, string $serverId, array $event): void
    {
        if (!in_array($level, self::LEVELS, true)) {
            throw new RuntimeException('Livello di log non ammesso: ' . $level . '.');
        }

        if (preg_match(self::CORRELATION_SHAPE, $correlation) !== 1) {
            throw new RuntimeException('Identificatore di correlazione malformato.');
        }

        if ($serverId !== self::NO_SERVER_ID && preg_match(self::SERVER_ID_SHAPE, $serverId) !== 1) {
            throw new RuntimeException('Identificatore del server web malformato.');
        }

        if (preg_match(self::EVENT_SHAPE, $event['name']) !== 1) {
            throw new RuntimeException('Nome di evento non in forma risorsa.azione: ' . $event['name'] . '.');
        }

        if (preg_match('/^[a-z]+$/', $event['outcome']) !== 1) {
            throw new RuntimeException('Esito non in forma di parola sola: ' . $event['outcome'] . '.');
        }

        if ($event['repeats'] < 1) {
            throw new RuntimeException('Il contatore delle ripetizioni parte da uno.');
        }
    }

    /** Maschera i valori vietati nel registro: per chiave, per forma di email e per esadecimale lungo. */
    public static function mask(string $text): string
    {
        static $keys = null;
        $keys ??= implode('|', array_map(
            static fn (string $key): string => preg_quote($key, '/'),
            self::SENSITIVE_KEYS,
        ));

        $masked = preg_replace(
            '/([A-Za-z0-9_.\-]*(?:' . $keys . ')[A-Za-z0-9_.\-]*)(?<!\.php)\s*[=:]\s*("[^"]*"|\'[^\']*\'|[^\s,;)\]}]+)/i',
            '$1=' . self::PLACEHOLDER,
            $text,
        );
        $masked = is_string($masked) ? $masked : $text;

        $withoutEmail = preg_replace(
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
            self::PLACEHOLDER,
            $masked,
        );
        $withoutEmail = is_string($withoutEmail) ? $withoutEmail : $masked;

        $withoutHex = preg_replace('/\b[0-9a-fA-F]{32,}\b/', self::PLACEHOLDER, $withoutEmail);

        return is_string($withoutHex) ? $withoutHex : $withoutEmail;
    }

    /** Riduce un valore a una riga: niente caratteri di controllo né virgolette doppie, e tronca. Pura. */
    public static function flatten(string $value): string
    {
        $withoutControls = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
        $flat = is_string($withoutControls) ? $withoutControls : '';

        $flat = str_replace('"', "'", $flat);

        $compact = preg_replace('/\s+/', ' ', $flat);
        $compact = trim(is_string($compact) ? $compact : $flat);

        if (strlen($compact) > self::MAX_DETAIL) {
            $compact = rtrim(substr($compact, 0, self::MAX_DETAIL)) . '...';
        }

        return $compact;
    }

    /** L'impronta che rende due eventi lo stesso evento ripetuto, origine compresa. Pura. */
    public static function fingerprint(string $level, string $event, string $outcome, string $detail, string $origin): string
    {
        return substr(hash('sha256', implode("\0", [$level, $event, $outcome, $detail, $origin])), 0, self::FINGERPRINT_LENGTH);
    }

    /**
     * La finestra di aggregazione: la prima occorrenza subito, poi un contatore, poi la riga con il totale.
     * Le ERROR restano fuori, e una finestra tolta dalla pulizia non perde il suo totale.
     *
     * @param array<string, array{start: int, count: int, meta?: array{level: string, event: string, outcome: string, detail: string}|null}> $state
     * @param array{level: string, event: string, outcome: string, detail: string}|null $meta
     * @return array{state: array<string, array{start: int, count: int, meta?: array{level: string, event: string, outcome: string, detail: string}|null}>, repeats: int|null, closed: int|null, expired: list<array{count: int, meta: array{level: string, event: string, outcome: string, detail: string}}>}
     */
    public static function window(array $state, string $fingerprint, string $level, int $now, ?array $meta = null): array
    {
        if ($level === self::ERROR) {
            return ['state' => $state, 'repeats' => 1, 'closed' => null, 'expired' => []];
        }

        $current = $state[$fingerprint] ?? null;

        if ($current === null) {
            $state[$fingerprint] = ['start' => $now, 'count' => 1, 'meta' => $meta];

            return self::pruned($state, $now, 1, null);
        }

        if ($now - $current['start'] < self::WINDOW_SECONDS) {
            $state[$fingerprint] = ['start' => $current['start'], 'count' => $current['count'] + 1, 'meta' => $current['meta'] ?? $meta];

            return self::pruned($state, $now, null, null);
        }

        $state[$fingerprint] = ['start' => $now, 'count' => 1, 'meta' => $meta];

        return self::pruned($state, $now, null, $current['count']);
    }

    /**
     * Lo stato dopo la pulizia, con le finestre tolte che hanno ancora un totale da scrivere.
     *
     * @param array<string, array{start: int, count: int, meta?: array{level: string, event: string, outcome: string, detail: string}|null}> $state
     * @return array{state: array<string, array{start: int, count: int, meta?: array{level: string, event: string, outcome: string, detail: string}|null}>, repeats: int|null, closed: int|null, expired: list<array{count: int, meta: array{level: string, event: string, outcome: string, detail: string}}>}
     */
    private static function pruned(array $state, int $now, ?int $repeats, ?int $closed): array
    {
        $alive = self::prune($state, $now);
        $expired = [];

        foreach (array_diff_key($state, $alive) as $entry) {
            if ($entry['count'] > 1 && ($entry['meta'] ?? null) !== null) {
                $expired[] = ['count' => $entry['count'], 'meta' => $entry['meta']];
            }
        }

        return ['state' => $alive, 'repeats' => $repeats, 'closed' => $closed, 'expired' => $expired];
    }

    /**
     * La scrittura vera.
     *
     * @throws RuntimeException se la cartella o il file non sono utilizzabili
     */
    private function append(string $level, string $event, string $outcome, string $detail, ?int $user): void
    {
        if (!is_dir($this->folder)) {
            throw new RuntimeException('Cartella dei log assente: ' . $this->folder . '.');
        }

        $readyDetail = self::flatten(self::mask($detail));
        $fingerprint = self::fingerprint($level, $event, $outcome, $readyDetail, $this->origin);
        $now = time();
        $handle = $this->openLog();

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Blocco sul file di log non ottenuto.');
            }

            $outcomeWindow = self::window(
                $this->readState(),
                $fingerprint,
                $level,
                $now,
                ['level' => $level, 'event' => $event, 'outcome' => $outcome, 'detail' => $readyDetail],
            );
            $this->writeState($outcomeWindow['state']);

            $instant = date(DATE_ATOM, $now);
            $lines = [];

            foreach ($outcomeWindow['expired'] as $total) {
                $lines[] = self::line(
                    $instant,
                    $total['meta']['level'],
                    [
                        'revision' => $this->revision,
                        'correlation' => $this->correlation,
                        'user' => null,
                        'serverId' => $this->serverId,
                    ],
                    ['name' => $total['meta']['event'], 'outcome' => $total['meta']['outcome'], 'repeats' => $total['count'], 'detail' => $total['meta']['detail']],
                );
            }

            foreach ([$outcomeWindow['closed'], $outcomeWindow['repeats']] as $count) {
                if ($count !== null) {
                    $lines[] = self::line(
                        $instant,
                        $level,
                        [
                            'revision' => $this->revision,
                            'correlation' => $this->correlation,
                            'user' => $user,
                            'serverId' => $this->serverId,
                        ],
                        ['name' => $event, 'outcome' => $outcome, 'repeats' => $count, 'detail' => $readyDetail],
                    );
                }
            }

            if ($lines !== [] && fwrite($handle, implode("\n", $lines) . "\n") === false) {
                throw new RuntimeException('Scrittura sul file di log fallita.');
            }

            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Ruota il file se serve e lo apre in aggiunta.
     *
     * @return resource
     * @throws RuntimeException se il file non si apre
     */
    private function openLog()
    {
        $file = $this->folder . '/' . self::FILE_NAME;
        $this->rotate($file);

        $handle = fopen($file, 'ab');
        if ($handle === false) {
            throw new RuntimeException('File di log non apribile: ' . $file . '.');
        }

        return $handle;
    }

    /** Ruota il file in corso quando è troppo grande, troppo vecchio o fermo da troppo, e tiene KEPT_FILES file. */
    private function rotate(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $size = filesize($file);

        if (!self::stale($file) && !self::spanned($file) && ($size === false || $size < self::MAX_BYTES)) {
            return;
        }

        $target = $this->folder . '/' . date('Y-m-d-His') . '-' . self::FILE_NAME;
        if (!rename($file, $target)) {
            throw new RuntimeException('Rotazione del log fallita verso ' . $target . '.');
        }

        $rotated = glob($this->folder . '/*-' . self::FILE_NAME);
        if (!is_array($rotated)) {
            return;
        }

        sort($rotated);
        $extra = array_slice($rotated, 0, max(0, count($rotated) - self::KEPT_FILES));

        foreach ($rotated as $candidate) {
            if (!in_array($candidate, $extra, true) && self::stale($candidate)) {
                $extra[] = $candidate;
            }
        }

        foreach ($extra as $old) {
            if (!unlink($old)) {
                throw new RuntimeException('File di log ruotato non eliminabile: ' . $old . '.');
            }
        }
    }

    /** Se un file ruotato va tolto perché la sua ultima scrittura è oltre la finestra di conservazione. */
    private static function stale(string $file): bool
    {
        $moment = filemtime($file);

        return $moment !== false && time() - $moment > self::RETENTION_DAYS * 86400 - 2 * self::SPAN_SECONDS;
    }

    /** Se la prima riga del file ha più di SPAN_SECONDS; una riga illeggibile non decide. */
    private static function spanned(string $file): bool
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return false;
        }

        $first = fgets($handle);
        fclose($handle);
        if ($first === false) {
            return false;
        }

        $line = json_decode($first, true);
        $moment = is_array($line) && is_string($line['time'] ?? null) ? strtotime($line['time']) : false;

        return $moment !== false && time() - $moment > self::SPAN_SECONDS;
    }

    /**
     * Legge dal disco le finestre di ripetizione in corso, per non riscrivere mille volte la stessa riga.
     *
     * @return array<string, array{start: int, count: int}>
     */
    private function readState(): array
    {
        $file = $this->folder . '/' . self::STATE_NAME;
        if (!is_file($file)) {
            return [];
        }

        $content = file_get_contents($file);
        if (!is_string($content)) {
            return [];
        }

        $state = [];

        foreach (explode("\n", $content) as $line) {
            $parts = explode("\t", trim($line));
            if (!in_array(count($parts), [self::STATE_FIELDS, self::STATE_FIELDS + 1], true) || preg_match(self::FINGERPRINT_SHAPE, $parts[0]) !== 1) {
                continue;
            }
            if (!ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
                continue;
            }
            $state[$parts[0]] = ['start' => (int) $parts[1], 'count' => (int) $parts[2], 'meta' => self::metaOf($parts[3] ?? '')];
        }

        return $state;
    }

    /**
     * Riscrive sul disco le finestre di ripetizione in corso.
     *
     * @param array<string, array{start: int, count: int}> $state
     */
    private function writeState(array $state): void
    {
        $lines = [];

        foreach ($state as $fingerprint => $entry) {
            $meta = $entry['meta'] ?? null;
            $lines[] = $fingerprint . "\t" . $entry['start'] . "\t" . $entry['count']
                . ($meta === null ? '' : "\t" . base64_encode((string) json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)));
        }

        $file = $this->folder . '/' . self::STATE_NAME;
        $temporary = $file . '.' . bin2hex(random_bytes(self::TEMPORARY_SUFFIX_BYTES));

        if (file_put_contents($temporary, implode("\n", $lines) . "\n") === false) {
            throw new RuntimeException('Stato dell aggregazione non scrivibile.');
        }

        if (!rename($temporary, $file)) {
            unlink($temporary);

            throw new RuntimeException('Stato dell aggregazione non sostituibile.');
        }
    }

    /**
     * La riga contata da una finestra, letta dal quarto campo dello stato, oppure null.
     *
     * @return array{level: string, event: string, outcome: string, detail: string}|null
     */
    private static function metaOf(string $field): ?array
    {
        $json = $field === '' ? false : base64_decode($field, true);
        $meta = $json === false ? null : json_decode($json, true);

        if (!is_array($meta)) {
            return null;
        }

        foreach (['level', 'event', 'outcome', 'detail'] as $key) {
            if (!is_string($meta[$key] ?? null)) {
                return null;
            }
        }

        return ['level' => $meta['level'], 'event' => $meta['event'], 'outcome' => $meta['outcome'], 'detail' => $meta['detail']];
    }

    /**
     * Toglie dallo stato le finestre vecchie e, se sono troppe, le più vecchie.
     *
     * @param array<string, array{start: int, count: int}> $state
     * @return array<string, array{start: int, count: int}>
     */
    private static function prune(array $state, int $now): array
    {
        $alive = array_filter(
            $state,
            static fn (array $entry): bool => $now - $entry['start'] < self::WINDOW_SECONDS,
        );

        if (count($alive) <= self::TRACKED_PRINTS) {
            return $alive;
        }

        uasort($alive, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

        return array_slice($alive, 0, self::TRACKED_PRINTS, true);
    }
}
