<?php
declare(strict_types=1);

namespace Wf\View;

/** Dove vale una scorciatoia: ovunque o nel solo strato in primo piano. */
enum ShortcutScope: string
{
    case Global = 'global';
    case Layer = 'layer';
}
