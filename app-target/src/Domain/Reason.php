<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I motivi per cui un calcolo non dà una risposta. */
enum Reason: string
{
    case NoIncome = 'noIncome';
    case HorizonOutOfRange = 'horizonOutOfRange';
    case NoHistory = 'noHistory';
    case FewPoints = 'fewPoints';
    case OutOfRange = 'outOfRange';
    case NoTarget = 'noTarget';
    case NoSaving = 'noSaving';
    case Unreachable = 'unreachable';
    case BeyondHorizon = 'beyondHorizon';
    case SpanOutOfRange = 'spanOutOfRange';
    case NoPrincipal = 'noPrincipal';
    case TermOutOfRange = 'termOutOfRange';
    case RateOutOfRange = 'rateOutOfRange';
    case FeesOutOfRange = 'feesOutOfRange';
    case InstalmentTooSmall = 'instalmentTooSmall';
    case InstalmentZero = 'instalmentZero';
    case PathsOutOfRange = 'pathsOutOfRange';
    case NoLevel = 'noLevel';
}
