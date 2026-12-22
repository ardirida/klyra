<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I due modi di trattare un file con righe non valide. */
enum ImportInvalid: string
{
    case AllOrNothing = 'all';
    case ValidOnly = 'valid';
}
