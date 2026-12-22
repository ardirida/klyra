<?php
declare(strict_types=1);

namespace Wf\Data;

/** Dove sta un database, con le credenziali e le due attese: connessione e risposta. */
final class Destination
{
    /** L'attesa predefinita di una risposta: oltre mezzo minuto il database è da considerare fermo. */
    public const DEFAULT_READ_TIMEOUT_SECONDS = 30;

    /** Un database a cui collegarsi: indirizzo, credenziali e tempi massimi. */
    public function __construct(
        public readonly string $dsn,
        public readonly string $user,
        public readonly string $password,
        public readonly int $timeoutSeconds,
        public readonly int $readTimeoutSeconds = self::DEFAULT_READ_TIMEOUT_SECONDS,
    ) {
    }
}
