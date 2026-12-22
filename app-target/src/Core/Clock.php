<?php
declare(strict_types=1);

namespace Wf\Core;

/** L'orologio per chi deve sapere l'ora mentre lavora; nelle prove se ne passa uno fermo. */
interface Clock
{
    /** L'istante corrente, in secondi dall'epoca Unix. */
    public function now(): int;
}
