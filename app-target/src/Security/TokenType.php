<?php
declare(strict_types=1);

namespace Wf\Security;

/** I tipi dei collegamenti a uso singolo, con il nome che portano nella tabella. */
enum TokenType: string
{
    case EmailVerify = 'email_verify';
    case PasswordReset = 'password_reset';
    case EmailChange = 'email_change';
    case AccountRestore = 'account_restore';
    case SessionRevoke = 'session_revoke';
    case SecondFactor = 'second_factor';
}
