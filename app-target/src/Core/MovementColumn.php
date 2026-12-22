<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le colonne dell'elenco dei movimenti che l'indirizzo può nominare.
 */
enum MovementColumn: string
{
    case Category = 'categoria';
    case Frequency = 'periodicita';
    case When = 'quando';
    case Share = 'quota';
}
