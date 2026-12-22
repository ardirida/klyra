<?php
declare(strict_types=1);

namespace Wf\Data;

/** Gli esiti di un invio del modulo di registrazione. */
enum SignupOutcome: string
{
    case Created = 'created';
    case Renewed = 'renewed';
    case Taken = 'taken';
}
