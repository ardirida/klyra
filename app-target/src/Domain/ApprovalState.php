<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Gli stati di una richiesta di consenso. */
enum ApprovalState: string
{
    case Pending = 'pending';
    case Granted = 'granted';
    case Expired = 'expired';
}
