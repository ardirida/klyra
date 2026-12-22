<?php
declare(strict_types=1);

namespace Wf\Security;

/** Il sorteggio vero dei token, con il generatore crittografico. */
final class RandomTokens implements TokenSource
{
    /** Un valore nuovo, sorteggiato. */
    public function token(): string
    {
        return Token::newToken();
    }
}
