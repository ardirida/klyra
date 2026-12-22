<?php
declare(strict_types=1);

namespace Wf\Data;

/** Gli stati di un movimento: attivo o sospeso. */
enum RecurringStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}
