<?php
declare(strict_types=1);

namespace Wf\Core;

/** Come una richiesta entra nella traccia: servita oltre il tetto, oppure non servita. */
enum TraceOutcome: string
{
    case Slow = 'slow';
    case Failed = 'failed';
    case Heavy = 'heavy';
}
