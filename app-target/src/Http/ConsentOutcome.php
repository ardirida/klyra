<?php
declare(strict_types=1);

namespace Wf\Http;

/** Gli esiti della richiesta di partire con un'operazione distruttiva. */
enum ConsentOutcome: string
{
    case Cleared = 'cleared';
    case ConsentMissing = 'consent_missing';
    case Mismatch = 'mismatch';
    case Invalid = 'invalid';
    case Blocked = 'blocked';
}
