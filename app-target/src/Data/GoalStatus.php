<?php
declare(strict_types=1);

namespace Wf\Data;

/** Gli stati ammessi per un obiettivo. */
enum GoalStatus: string
{
    case Active = 'active';
    case Reached = 'reached';
    case Abandoned = 'abandoned';
}
