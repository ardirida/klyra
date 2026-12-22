<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli esiti con cui un guasto della cache su file entra nel registro.
 */
enum CacheFault: string
{
    case Oversize = 'oversize';
    case Unreadable = 'unreadable';
    case Corrupt = 'corrupt';
    case Failure = 'failure';
    case Encode = 'encode';
    case Write = 'write';
    case Replace = 'replace';
    case Sweep = 'sweep';
    case Lock = 'lock';
    case Unlock = 'unlock';
    case Folder = 'folder';
}
