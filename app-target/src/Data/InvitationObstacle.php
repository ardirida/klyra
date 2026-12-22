<?php
declare(strict_types=1);

namespace Wf\Data;

/** Perché uno spazio adesso non può mandare un altro invito. */
enum InvitationObstacle: string
{
    /** I posti fra membri e inviti in attesa sono finiti. */
    case Full = 'full';

    /** Gli inviti di oggi sono finiti. */
    case Daily = 'daily';
}
