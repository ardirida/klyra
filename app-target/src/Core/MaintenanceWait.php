<?php
declare(strict_types=1);

namespace Wf\Core;

/** Come si dice l'attesa di una manutenzione: un minuto, più minuti, oltre il previsto. */
enum MaintenanceWait: string
{
    case Minute = 'minute';
    case Minutes = 'minutes';
    case Overdue = 'overdue';
}
