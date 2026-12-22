<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I gesti che aspettano un secondo consenso, con i nomi del registro. */
enum ApprovalOperation: string
{
    case DeleteSpace = 'workspace.delete';
    case Export = 'data.export';
    case RemoveMember = 'member.remove';
    case AppointOwner = 'owner.appoint';
    case DemoteOwner = 'owner.demote';
}
