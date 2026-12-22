<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le nature ammesse di una risorsa rifiutata dalla politica dei contenuti. */
enum ViolationSource: string
{
    case Own = 'own';
    case Inline = 'inline';
    case Evaluation = 'evaluation';
    case Embedded = 'embedded';
    case Extension = 'extension';
    case External = 'external';
    case Unknown = 'unknown';
}
