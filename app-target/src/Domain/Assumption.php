<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le ipotesi su cui poggia un calcolo, dichiarate accanto al risultato. */
enum Assumption: string
{
    case WeeklyRhythm = 'weeklyRhythm';
    case CurrentValues = 'currentValues';
    case RegularSeries = 'regularSeries';
    case ConstantSaving = 'constantSaving';
    case RandomReturns = 'randomReturns';
    case AnnualCycle = 'annualCycle';
    case StableAmount = 'stableAmount';
}
