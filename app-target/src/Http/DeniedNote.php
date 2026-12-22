<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;

/** La riga di registro di un rifiuto, uguale in approvazioni, membri e sessioni. */
trait DeniedNote
{
    /** Scrive il rifiuto nel registro su file. */
    private function note(string $event, string $detail): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            $event,
            'denied',
            $detail,
            $this->context->identity(),
        );
    }
}
