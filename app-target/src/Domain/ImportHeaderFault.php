<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I motivi che riguardano l'intestazione del file. */
enum ImportHeaderFault: string
{
    case MissingColumns = 'missing_columns';
    case UnknownColumns = 'unknown_columns';
}
