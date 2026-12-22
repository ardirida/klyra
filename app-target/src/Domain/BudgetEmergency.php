<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Lo stato del fondo di emergenza. */
enum BudgetEmergency: string
{
    case Unknown = 'unknown';
    case Complete = 'complete';
    case Filling = 'filling';
    case Stalled = 'stalled';
}
