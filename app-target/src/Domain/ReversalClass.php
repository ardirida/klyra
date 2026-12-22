<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le tre classi di ritorno da un'azione. */
enum ReversalClass: string
{
    case Undo = 'undo';
    case Trash = 'trash';
    case Other = 'other';
}
