<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le colonne dell'elenco dei conti che l'indirizzo può nominare.
 */
enum AccountColumn: string
{
    case Type = 'tipo';
    case Liquidity = 'disponibilita';
    case Position = 'posizione';
}
