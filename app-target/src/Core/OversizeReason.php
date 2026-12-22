<?php
declare(strict_types=1);

namespace Wf\Core;

/** Perché un invio si rifiuta prima di leggerlo: corpo troppo grande o troncato, troppi campi, troppa profondità. */
enum OversizeReason: string
{
    case Body = 'body';
    case Truncated = 'truncated';
    case Fields = 'fields';
    case Depth = 'depth';
}
