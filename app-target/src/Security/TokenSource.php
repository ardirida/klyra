<?php
declare(strict_types=1);

namespace Wf\Security;

/** Chi sorteggia i token dei collegamenti inviati per posta: le prove ne passano uno che lo decide. */
interface TokenSource
{
    /** Un token nuovo, nella forma di Token::SHAPE. */
    public function token(): string;
}
