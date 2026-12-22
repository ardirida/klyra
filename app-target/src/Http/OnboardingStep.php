<?php
declare(strict_types=1);

namespace Wf\Http;

/** I tre passi dell'avvio guidato, con il nome che portano nell'indirizzo. */
enum OnboardingStep: string
{
    case Income = '1';
    case Account = '2';
    case Expense = '3';
}
