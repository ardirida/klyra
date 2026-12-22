<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le tre parti della descrizione di un dispositivo. */
enum DevicePart: string
{
    case Browser = 'browser';
    case Platform = 'platform';
    case Kind = 'kind';
}
