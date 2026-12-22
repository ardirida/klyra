<?php
declare(strict_types=1);

namespace Wf\Data;

/** Raccoglie il tempo speso dalle istruzioni preparate. */
interface Timekeeper
{
    /**
     * Aggiunge il tempo di un'esecuzione, in nanosecondi.
     *
     * @param string $sql l'istruzione, per il registro quando è lenta
     */
    public function spent(int $nanoseconds, string $sql = ''): void;
}
