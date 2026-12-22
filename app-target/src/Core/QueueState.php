<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I due stati che una riga della coda della posta può avere.
 */
enum QueueState: string
{
    case Pending = 'pending';
    case Suspended = 'suspended';
}
