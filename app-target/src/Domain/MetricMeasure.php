<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le misure che la raccolta conosce. */
enum MetricMeasure: string
{
    case Request = 'request';
    case Paint = 'paint';
    case Degrade = 'degrade';
    case Cache = 'cache';
    case LongTask = 'longtask';
}
