<?php
declare(strict_types=1);

namespace Wf\Data;

/**
 * Una connessione che sa dichiarare al database lo spazio in cui si lavora.
 *
 * Le viste confinate leggono questo valore: senza dichiarazione non vedono righe.
 */
interface WorkspaceAware
{
    /** Dichiara lo spazio delle prossime istruzioni; ripeterla con lo stesso valore non costa niente. */
    public function useWorkspace(int $workspaceId): void;
}
