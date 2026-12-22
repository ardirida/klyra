<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I valori che il filtro di un elenco porta nell'indirizzo.
 */
enum ListFilter: string
{
    case Archived = 'archiviati';
    case Paused = 'sospesi';
    case Reached = 'raggiunti';
    case Abandoned = 'abbandonati';
}
