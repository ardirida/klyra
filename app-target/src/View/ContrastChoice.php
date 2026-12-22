<?php
declare(strict_types=1);

namespace Wf\View;

/** I due stati del contrasto. */
enum ContrastChoice: string
{
    case Normal = 'normal';
    case High = 'high';
}
