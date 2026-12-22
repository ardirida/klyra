<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Se una spesa si può togliere. */
enum MovementNecessity: string
{
    case Needed = 'needed';
    case Optional = 'optional';
}
