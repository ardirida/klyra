<?php
declare(strict_types=1);

namespace Wf\Security;

/** Gli stati in cui la lettura di una sessione la può trovare. */
enum SessionState: string
{
    case Valid = 'valid';
    case Missing = 'missing';
    case Idle = 'idle';
    case Expired = 'expired';
    case Disabled = 'disabled';
}
