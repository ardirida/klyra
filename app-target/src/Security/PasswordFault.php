<?php
declare(strict_types=1);

namespace Wf\Security;

/** I motivi per cui una password non viene accettata. */
enum PasswordFault: string
{
    case Short = 'too_short';
    case Long = 'too_long';
    case Common = 'too_common';
}
