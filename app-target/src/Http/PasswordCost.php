<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Security\Password;
use Wf\Core\ConfigSchema;

/** Il costo di derivazione della password, letto dalla configurazione. */
trait PasswordCost
{
    /**
     * Il costo di derivazione su questa macchina.
     *
     * @return array<string, int>
     */
    private function cost(): array
    {
        $config = $this->context->config();

        return Password::cost(
            $config->number(ConfigSchema::SECURITY_ARGON2_MEMORY_KIB),
            $config->number(ConfigSchema::SECURITY_ARGON2_ITERATIONS),
            $config->number(ConfigSchema::SECURITY_ARGON2_PARALLELISM),
        );
    }
}
