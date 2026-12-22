<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I nomi con cui l'elenco dei conti si lascia ordinare nell'indirizzo.
 */
enum AccountSort: string
{
    case Position = 'posizione';
    case Balance = 'saldo';
}
