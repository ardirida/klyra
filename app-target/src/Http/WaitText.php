<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Security\RateLimit;

/** L'attesa detta a parole dopo troppi tentativi, con il testo scelto da WAIT_TEXT. */
trait WaitText
{
    /** Il testo con i minuti da aspettare. */
    private function waitText(int $wait): string
    {
        return $this->context->text(self::WAIT_TEXT . RateLimit::shapeOf($wait), [
            'number' => (string) RateLimit::minutesOf($wait),
        ]);
    }
}
