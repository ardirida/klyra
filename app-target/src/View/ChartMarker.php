<?php
declare(strict_types=1);

namespace Wf\View;

/** Il segno di ciascuna posizione cromatica. */
enum ChartMarker: string
{
    case Circle = 'circle';
    case Square = 'square';
    case Triangle = 'triangle';
    case Diamond = 'diamond';
    case Cross = 'cross';
}
