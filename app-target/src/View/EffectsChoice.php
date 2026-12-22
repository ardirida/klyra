<?php
declare(strict_types=1);

namespace Wf\View;

/** I tre stati degli effetti. */
enum EffectsChoice: string
{
    case Auto = 'auto';
    case Full = 'full';
    case Reduced = 'reduced';
}
