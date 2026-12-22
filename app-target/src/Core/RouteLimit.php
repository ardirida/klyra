<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le sole classi di frequenza che una rotta può dichiarare.
 */
enum RouteLimit: string
{
    case Read = 'read';
    case Listing = 'listing';
    case Lookup = 'lookup';
    case Write = 'write';
    case Bulk = 'bulk';
    case Report = 'report';
}
