<?php
declare(strict_types=1);

namespace Wf\View;

/** Le due scelte di un campo in conflitto: il valore scritto o quello di adesso. */
enum ConflictChoice: string
{
    case Mine = 'mine';
    case Theirs = 'theirs';
}
