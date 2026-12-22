<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I nomi con cui l'elenco dei movimenti si lascia ordinare nell'indirizzo.
 */
enum MovementSort: string
{
    case Amount = 'importo';
    case Share = 'quota';
}
