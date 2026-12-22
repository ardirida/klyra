<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/** La configurazione non rispetta lo schema. Porta i nomi delle chiavi da correggere, mai i valori. */
final class InvalidConfig extends RuntimeException
{
    /** Il nome che vale per tutto il file, quando non è nemmeno un array. */
    public const ROOT = '(radice)';

    /**
     * Riceve le chiavi sbagliate, senza i loro valori, che possono essere segreti.
     *
     * @param list<string> $keys
     */
    public function __construct(private readonly array $keys)
    {
        parent::__construct('Configurazione non valida: ' . implode(', ', $keys) . '.');
    }

    /**
     * Le chiavi di configurazione da correggere.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->keys;
    }
}
