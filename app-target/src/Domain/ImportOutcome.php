<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Che cosa succede a una riga di un file caricato. */
enum ImportOutcome: string
{
    case Added = 'added';
    case Updated = 'updated';
    case Discarded = 'discarded';
}
