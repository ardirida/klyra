<?php
declare(strict_types=1);

namespace Wf\Data;

/** I tipi di riga che possono finire nel cestino. */
enum TrashKind: string
{
    case Recurring = 'recurring';
    case Goal = 'goal';
    case Scenario = 'scenario';
    case Loan = 'loan';
}
