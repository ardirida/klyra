<?php
declare(strict_types=1);

namespace Wf\View;

/** Le famiglie di voci del pannello dei comandi. */
enum PaletteKind: string
{
    case Recent = 'recent';
    case Section = 'section';
    case Action = 'action';
}
