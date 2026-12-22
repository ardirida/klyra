<?php
declare(strict_types=1);

namespace Wf\Security;

/** Le risorse con almeno un campo riservato a un ruolo. */
enum ReservedResource: string
{
    case Movements = 'movements';
    case Members = 'members';
}
