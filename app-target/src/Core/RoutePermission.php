<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * I soli permessi che una rotta può dichiarare.
 */
enum RoutePermission: string
{
    case Open = 'open';
    case Authenticated = 'authenticated';
    case Trigger = 'trigger';
    case Collection = 'collection';
    case Api = 'api';
}
