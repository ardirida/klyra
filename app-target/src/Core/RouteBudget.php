<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Le sole classi di latenza che una rotta può dichiarare.
 */
enum RouteBudget: string
{
    case Simple = 'simple';
    case Composed = 'composed';
    case Mutation = 'mutation';
    case Deferred = 'deferred';
}
