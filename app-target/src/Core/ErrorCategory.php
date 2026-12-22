<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le categorie di errore, ognuna con il suo codice di risposta e il suo livello di registro. */
enum ErrorCategory: string
{
    case App = 'app';
    case Validation = 'validation';
    case Conflict = 'conflict';
    case Forbidden = 'forbidden';
    case Permission = 'permission';
    case Missing = 'missing';
    case Dependency = 'dependency';
    case Defect = 'defect';
    case Config = 'config';
}
