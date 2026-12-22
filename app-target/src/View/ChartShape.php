<?php
declare(strict_types=1);

namespace Wf\View;

/** Le forme di grafico ammesse. */
enum ChartShape: string
{
    case Line = 'line';
    case Bars = 'bars';
    case Donut = 'donut';
    case Band = 'band';
}
