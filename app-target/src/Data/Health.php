<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;

/** Le domande della sonda di prontezza al database. */
final class Health
{
    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Controlla che il database risponda, sulla destinazione di scrittura; solleva se non risponde. */
    public function ping(): void
    {
        $this->pdo->query('SELECT 1');
        $this->pdo->exec('DO 1');
    }

    /** La versione del motore, letta dal driver senza interrogazioni. */
    public function serverVersion(): ?string
    {
        $version = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

        return is_string($version) ? $version : null;
    }
}
