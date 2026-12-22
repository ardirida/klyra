<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Dove sta la spesa di un gruppo rispetto al riferimento. */
enum BudgetPosition: string
{
    case Above = 'above';
    case OnTarget = 'onTarget';
    case Below = 'below';
}
