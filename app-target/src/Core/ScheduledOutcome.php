<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli esiti che un'esecuzione di un'attività periodica può avere.
 */
enum ScheduledOutcome: string
{
    case Success = 'success';
    case Failure = 'failure';
    case Counted = 'counted';
}
