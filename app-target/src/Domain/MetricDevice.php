<?php
declare(strict_types=1);

namespace Wf\Domain;

/** La fascia di schermo di chi ha fatto la richiesta. */
enum MetricDevice: string
{
    case Unknown = 'unknown';
    case Narrow = 'narrow';
    case Medium = 'medium';
    case Wide = 'wide';
}
