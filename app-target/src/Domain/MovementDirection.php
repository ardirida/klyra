<?php
declare(strict_types=1);

namespace Wf\Domain;

/** La direzione di un movimento. */
enum MovementDirection: string
{
    case Outgoing = 'out';
    case Incoming = 'in';
}
