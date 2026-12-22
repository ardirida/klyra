<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli esiti che la traccia delle azioni accetta: riuscita, non riuscita, non permessa.
 */
enum AuditOutcome: string
{
    case Success = 'success';
    case Failure = 'failure';
    case Denied = 'denied';
}
