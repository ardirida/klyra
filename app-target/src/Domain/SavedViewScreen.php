<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Gli elenchi che hanno una vista da salvare. */
enum SavedViewScreen: string
{
    case Accounts = 'accounts';
    case Movements = 'movements';
}
