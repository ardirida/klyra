<?php
declare(strict_types=1);

namespace Wf\Data;

/** Le colonne per cui si ordinano i conti. */
enum AccountSortKey: string
{
    case Position = 'position';
    case Balance = 'balance';
}
