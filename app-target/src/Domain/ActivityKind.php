<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I gruppi del registro delle azioni, più quello delle righe non dichiarate. */
enum ActivityKind: string
{
    case Unknown = 'unknown';
    case Access = 'access';
    case Records = 'records';
    case Preferences = 'preferences';
    case Workspace = 'workspace';
}
