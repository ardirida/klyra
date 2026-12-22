<?php
declare(strict_types=1);

namespace Wf\View;

/** Le due forme di quantità di una frase. */
enum PluralForm: string
{
    case One = '.one';
    case Many = '.many';
}
