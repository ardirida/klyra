<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le finestre delle variazioni del quadro, con il valore dell'indirizzo. */
enum VariationPeriod: string
{
    case Month = 'mese';
    case Year = 'anno';
    case All = 'sempre';
}
