<?php
declare(strict_types=1);

namespace Wf\Domain;

/** La disponibilità del denaro di un conto. */
enum LiquidityChoice: string
{
    case Available = 'available';
    case Locked = 'locked';
}
