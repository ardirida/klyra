<?php
declare(strict_types=1);

namespace Wf\Security;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Che cosa è una sessione: le due scadenze, lo stato del conto, la forma dei dati.
 *
 * Il momento arriva come argomento. La scadenza assoluta non si sposta mai in avanti; i dati sono in JSON.
 */
final class Session
{
    /** Scadenza per inattività: un'ora. */
    public const IDLE_SECONDS = 3600;

    /** Scadenza assoluta: dodici ore dall'accesso. */
    public const ABSOLUTE_SECONDS = 43200;

    /** Sotto questo intervallo l'ultima attività non si riscrive. */
    public const TOUCH_SECONDS = 60;

    /** L'intestazione di una richiesta che non conta come attività, e la sua chiave in PHP. */
    public const PASSIVE_HEADER = 'X-Klyra-Passive';
    public const PASSIVE_KEY = 'HTTP_X_KLYRA_PASSIVE';

    /** Profondità massima dei dati di sessione. */
    public const DATA_DEPTH = 8;

    public const VALID = SessionState::Valid->value;
    public const MISSING = SessionState::Missing->value;
    public const IDLE = SessionState::Idle->value;
    public const EXPIRED = SessionState::Expired->value;
    public const DISABLED = SessionState::Disabled->value;

    /** Il riassunto con cui l'identificativo entra nella tabella. */
    public static function fingerprint(string $identifier): string
    {
        return hash('sha256', $identifier);
    }

    /** Un istante nella forma in cui il database lo conserva, in tempo universale. */
    public static function stamp(int $moment): string
    {
        return gmdate('Y-m-d H:i:s', $moment);
    }

    /**
     * L'istante scritto in una riga del database, in secondi.
     *
     * @throws RuntimeException se la colonna non contiene un istante leggibile
     */
    public static function moment(string $stamp): int
    {
        static $utc = null;
        $utc ??= new DateTimeZone('UTC');

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, $utc);

        if ($parsed === false) {
            throw new RuntimeException('Istante non leggibile in una riga del database.');
        }

        return $parsed->getTimestamp();
    }

    /**
     * L'esito della presentazione di un identificativo; il conto chiuso viene prima di tutto.
     *
     * @param array<string, mixed>|null $row
     */
    public static function verdict(?array $row, int $now): string
    {
        if ($row === null) {
            return self::MISSING;
        }

        if ((int) $row['active'] !== 1) {
            return self::DISABLED;
        }

        if ($now >= self::moment((string) $row['expires_at'])) {
            return self::EXPIRED;
        }

        if ($now - self::moment((string) $row['last_activity_at']) >= self::IDLE_SECONDS) {
            return self::IDLE;
        }

        return self::VALID;
    }

    /** Se è passato abbastanza tempo da riscrivere l'ultima attività. */
    public static function needsTouch(int $lastActivity, int $now): bool
    {
        return $now - $lastActivity >= self::TOUCH_SECONDS;
    }

    /**
     * Se la richiesta ha dichiarato di non contare come attività.
     *
     * @param array<string, mixed> $server
     */
    public static function passive(array $server): bool
    {
        return ($server[self::PASSIVE_KEY] ?? null) === '1';
    }

    /** Secondi che restano prima della scadenza più vicina, mai meno di zero. */
    public static function secondsLeft(int $expires, int $idlesAt, int $now): int
    {
        return max(0, min($expires, $idlesAt) - $now);
    }

    /**
     * L'evento della chiusura nel registro delle azioni.
     *
     * @throws RuntimeException se il verdetto non è una chiusura
     */
    public static function closingEvent(string $verdict): string
    {
        return match ($verdict) {
            self::EXPIRED => 'session.expire',
            self::IDLE => 'session.timeout',
            self::DISABLED => 'session.disable',
            default => throw new RuntimeException('Verdetto senza evento di chiusura: ' . $verdict . '.'),
        };
    }

    /**
     * I dati di sessione in memoria; una colonna vuota o illeggibile non dà nessun dato.
     *
     * @return array<string, mixed>
     */
    public static function readData(mixed $stored): array
    {
        if (!is_string($stored) || $stored === '') {
            return [];
        }

        $decoded = json_decode($stored, true, self::DATA_DEPTH);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * I dati della sessione nella forma in cui si conservano.
     *
     * @param array<string, mixed> $data
     */
    public static function writeData(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR, self::DATA_DEPTH);
    }
}
