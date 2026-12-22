<?php
declare(strict_types=1);

namespace Wf\Security;

/** I ruoli di chi sta in uno spazio. */
enum Role: string
{
    case Owner = 'owner';
    case Deputy = 'deputy';
    case Guest = 'guest';
}
