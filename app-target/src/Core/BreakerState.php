<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le tre condizioni in cui un interruttore si può trovare.
 */
enum BreakerState: string
{
    case Closed = 'closed';
    case Open = 'open';
    case Probing = 'probing';
}
