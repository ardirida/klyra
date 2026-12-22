<?php
declare(strict_types=1);

namespace Wf\View;

/** I riquadri del quadro, per importanza. */
enum BoardCard: string
{
    case Flow = 'flow';
    case Rule = 'rule';
    case Labels = 'labels';
    case Season = 'season';
    case Projection = 'projection';
    case Upcoming = 'upcoming';
    case Accounts = 'accounts';
}
