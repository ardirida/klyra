<?php
declare(strict_types=1);

namespace Wf\Domain;

/** L'esito di una richiesta servita, in tre valori. */
enum MetricOutcome: string
{
    case Served = 'served';
    case Refused = 'refused';
    case Failed = 'failed';
}
