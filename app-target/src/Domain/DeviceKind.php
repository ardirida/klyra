<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Il tipo di dispositivo, compreso quello sconosciuto. */
enum DeviceKind: string
{
    case Phone = 'phone';
    case Tablet = 'tablet';
    case Desktop = 'desktop';
    case Unknown = 'unknown';
}
