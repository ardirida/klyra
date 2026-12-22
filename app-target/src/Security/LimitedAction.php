<?php
declare(strict_types=1);

namespace Wf\Security;

/** Le azioni con un conteggio: tentativi falliti e invii con un tetto per destinatario. */
enum LimitedAction: string
{
    case SignIn = 'signin';
    case SignInIdentity = 'signin_identity';
    case SignUp = 'signup';
    case Recovery = 'recovery';
    case PasswordChange = 'password_change';
    case SecondFactor = 'second_factor';
    case Api = 'api';
    case MailRecipient = 'mail_recipient';
}
