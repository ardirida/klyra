<?php
declare(strict_types=1);

namespace Wf\View;

/** Gli stati della pagina di installazione. */
enum SetupState: string
{
    case Blocked = 'blocked';
    case Ready = 'ready';
    case Done = 'done';
    case Already = 'already';
}
