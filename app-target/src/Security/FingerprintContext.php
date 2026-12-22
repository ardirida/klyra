<?php
declare(strict_types=1);

namespace Wf\Security;

/** I contesti delle impronte, uno per natura del valore. */
enum FingerprintContext: string
{
    case Origin = 'origin';
    case Network = 'network';
    case UserAgent = 'user-agent';
    case Identity = 'identity';
    case User = 'user';
}
