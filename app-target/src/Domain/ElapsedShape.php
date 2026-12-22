<?php
declare(strict_types=1);

namespace Wf\Domain;

/** La forma con cui si dice quanto tempo è passato. */
enum ElapsedShape: string
{
    case Moment = 'moment';
    case Minute = 'minute';
    case Minutes = 'minutes';
    case Hour = 'hour';
    case Hours = 'hours';
}
