<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I tre gruppi del riferimento di spesa: necessità, desideri, risparmio. */
enum BudgetBucket: string
{
    case Needs = 'needs';
    case Wants = 'wants';
    case Savings = 'savings';
}
