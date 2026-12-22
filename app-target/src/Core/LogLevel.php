<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I livelli ammessi nel registro, in ordine di gravità crescente.
 */
enum LogLevel: string
{
    case Debug = 'DEBUG';
    case Info = 'INFO';
    case Warning = 'ATTENZIONE';
    case Error = 'ERRORE';
}
