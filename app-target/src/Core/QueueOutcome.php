<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I quattro esiti che l'ingresso in coda di un messaggio può avere.
 */
enum QueueOutcome: string
{
    case Accepted = 'accepted';
    case Full = 'full';
    case Flooded = 'flooded';
    case Unusable = 'unusable';
}
