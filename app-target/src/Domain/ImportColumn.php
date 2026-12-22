<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le colonne di un file caricato. */
enum ImportColumn: string
{
    case Name = 'name';
    case Amount = 'amount';
    case Direction = 'direction';
    case Frequency = 'frequency';
    case ChargeDay = 'charge_day';
    case ChargeMonth = 'charge_month';
    case Category = 'category';
    case Essential = 'essential';
    case Account = 'account';
    case StartsOn = 'starts_on';
    case EndsOn = 'ends_on';
}
