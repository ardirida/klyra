<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le durate di un ruolo concesso, nell'ordine del modulo. */
enum AccessDuration: string
{
    case Always = 'always';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
}
