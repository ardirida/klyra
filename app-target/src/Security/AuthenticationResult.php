<?php
declare(strict_types=1);

namespace Wf\Security;

/** I due esiti di un tentativo di accesso. */
enum AuthenticationResult: string
{
    case Granted = 'granted';
    case Refused = 'refused';
}
