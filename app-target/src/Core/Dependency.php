<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le dipendenze sorvegliate dall'interruttore, con il nome che portano nel registro. */
enum Dependency: string
{
    case Database = 'database';
    case DatabaseRead = 'database-read';
    case Email = 'email';
    case Cache = 'cache';
    case Shared = 'shared';
    case Names = 'names';
}
