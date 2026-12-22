<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Gli scostamenti di uno scenario, nell'ordine di lettura. */
enum ScenarioShift: string
{
    case Income = 'income';
    case Expense = 'expense';
    case ExpenseShare = 'expenseShare';
    case ReturnRate = 'returnRate';
}
