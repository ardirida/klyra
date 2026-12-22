<?php
declare(strict_types=1);

namespace Wf\Http;

/**
 * I due esiti di una dipendenza nella sonda di prontezza.
 */
enum ProbeOutcome: string
{
    case Up = 'up';
    case Down = 'down';
    case Late = 'late';
}
