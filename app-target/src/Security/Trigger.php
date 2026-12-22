<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * La prova che una richiesta di innesco viene da chi ne ha il diritto.
 *
 * Il segreto viaggia in un header proprio e si confronta a tempo costante. Pura.
 */
final class Trigger
{
    /** Il nome dell'header e la sua chiave in PHP, tenuti vicini. */
    public const HEADER = 'X-Klyra-Trigger';
    public const SERVER_KEY = 'HTTP_X_KLYRA_TRIGGER';

    /**
     * Se la richiesta porta il segreto atteso; un segreto vuoto non autorizza nessuno.
     *
     * @param array<string, mixed> $server
     */
    public static function authorised(array $server, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $presented = $server[self::SERVER_KEY] ?? null;

        if (!is_string($presented) || $presented === '') {
            return false;
        }

        return hash_equals($secret, $presented);
    }
}
