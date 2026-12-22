<?php
declare(strict_types=1);

namespace Wf\View;

/** I tre stati del tema. */
enum ThemeChoice: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';
}
