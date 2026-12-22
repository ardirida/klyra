<?php
declare(strict_types=1);

namespace Wf\Security;

/** Gli esiti del controllo di un modulo pubblico, che restano sul server. */
enum GateOutcome: string
{
    case Passed = 'passed';
    case DecoyFilled = 'decoy_filled';
    case TooSoon = 'too_soon';
    case StampInvalid = 'stamp_invalid';
}
