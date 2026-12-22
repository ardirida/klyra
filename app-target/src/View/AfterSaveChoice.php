<?php
declare(strict_types=1);

namespace Wf\View;

/** Le tre uscite dopo un salvataggio. */
enum AfterSaveChoice: string
{
    case Stay = 'stay';
    case Another = 'another';
    case Close = 'close';
}
