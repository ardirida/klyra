<?php
declare(strict_types=1);

namespace Wf\Security;

/** Le forme in cui si dice un'attesa. */
enum WaitShape: string
{
    case Moment = 'moment';
    case Minute = 'minute';
    case Minutes = 'minutes';
}
