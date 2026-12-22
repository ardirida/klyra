<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I due modi di trattare una riga con un nome che esiste già. */
enum ImportExisting: string
{
    case RefuseExisting = 'refuse';
    case UpdateExisting = 'update';
}
