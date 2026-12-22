<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le sole priorità di carico che una rotta può dichiarare.
 */
enum RoutePriority: string
{
    case Critical = 'critical';
    case Sheddable = 'sheddable';
}
