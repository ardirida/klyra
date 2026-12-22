<?php
declare(strict_types=1);

namespace Wf\Data;

/** Le colonne per cui si ordinano i movimenti. */
enum RecurringSortKey: string
{
    case Amount = 'amount';
    case Share = 'share';
}
