<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Da che parte un valore si è scostato dall'abitudine. */
enum AnomalyDirection: string
{
    case Above = 'above';
    case Below = 'below';
}
