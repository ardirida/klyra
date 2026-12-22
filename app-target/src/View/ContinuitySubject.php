<?php
declare(strict_types=1);

namespace Wf\View;

/** I tipi di un nome di continuità, in ordine alfabetico. */
enum ContinuitySubject: string
{
    case Account = 'account';
    case Movement = 'movement';
    case Goal = 'goal';
    case Loan = 'loan';
    case Scenario = 'scenario';
}
