<?php
declare(strict_types=1);

namespace Wf\Data;

/** Gli esiti dell'esenzione dal secondo fattore data dal server. */
enum WaiverOutcome: string
{
    case Created = 'created';
    case Restored = 'restored';
    case Armed = 'armed';
}
