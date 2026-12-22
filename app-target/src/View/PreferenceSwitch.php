<?php
declare(strict_types=1);

namespace Wf\View;

/** I due stati di una preferenza che si accende e si spegne. */
enum PreferenceSwitch: string
{
    case Off = 'off';
    case On = 'on';
}
