<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le periodicità ammesse, dalla più fitta alla più rada. */
enum FrequencyChoice: string
{
    case Monthly = 'monthly';
    case Bimonthly = 'bimonthly';
    case Quarterly = 'quarterly';
    case Biannual = 'biannual';
    case Annual = 'annual';
    case Biennial = 'biennial';
}
