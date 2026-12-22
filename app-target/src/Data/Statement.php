<?php
declare(strict_types=1);

namespace Wf\Data;

use PDOStatement;

/**
 * Istruzione preparata che misura quanto dura la propria esecuzione.
 *
 * Il tempo va alla connessione, che lo somma.
 */
final class Statement extends PDOStatement
{
    /** Riceve la connessione, a cui consegna il tempo speso. */
    protected function __construct(private readonly Timekeeper $connection)
    {
    }

    /**
     * Esegue l'istruzione e ne misura il tempo.
     *
     * @param array<mixed>|null $params
     */
    public function execute(?array $params = null): bool
    {
        $started = hrtime(true);

        try {
            return parent::execute($params);
        } finally {
            $this->connection->spent(hrtime(true) - $started, $this->queryString);
        }
    }
}
