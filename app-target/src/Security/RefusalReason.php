<?php
declare(strict_types=1);

namespace Wf\Security;

/** I motivi del rifiuto di un accesso, che restano nel registro. */
enum RefusalReason: string
{
    case Unknown = 'unknown';
    case WrongPassword = 'wrong_password';
    case Inactive = 'inactive';
    case Unverified = 'unverified';
    case Malformed = 'malformed';
    case PasswordOff = 'password_off';
}
