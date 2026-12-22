<?php
declare(strict_types=1);

namespace Wf\Core;

/** L'orologio del sistema: la realizzazione di Clock usata quando nessuno ne passa un'altra. */
final class SystemClock implements Clock
{
    /** L'ora del server, in secondi. */
    public function now(): int
    {
        return time();
    }
}
