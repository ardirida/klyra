<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOException;
use PDOStatement;
use Wf\Core\Trace;
use Wf\Core\Logger;

/**
 * La connessione che conta le istruzioni e ne somma il tempo.
 *
 * Serve a vedere il ciclo che per ogni riga ne chiede un'altra; i contatori vivono quanto la richiesta.
 */
final class Connection extends PDO implements WorkspaceAware, Timekeeper
{
    private int $statements = 0;
    private int $nanoseconds = 0;

    /** Il codice di MySQL per un punto di ritorno che non esiste più. */
    private const SAVEPOINT_MISSING = 1305;

    /** I blocchi transazionali aperti: la transazione e i punti di ritorno dentro di lei. */
    private int $depth = 0;

    /** Lo spazio già dichiarato, null se nessuno. */
    private ?int $workspace = null;

    /** Oltre quanti millisecondi un'istruzione è lenta: la stessa soglia del registro lento di MySQL. */
    public const SLOW_MILLIS = 300;

    /** L'evento di un'istruzione lenta nel registro. */
    public const SLOW_EVENT = 'database.slow';

    /**
     * Le istruzioni preparate riportano a questa connessione il tempo della propria esecuzione.
     *
     * @param array<int, mixed> $options
     */
    public function __construct(
        string $dsn,
        ?string $username = null,
        ?string $password = null,
        ?array $options = null,
        private readonly ?Logger $logger = null,
    ) {
        parent::__construct($dsn, $username, $password, $options);

        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Statement::class, [$this]]);
    }

    /** Dichiara lo spazio di lavoro alla sessione del database, solo se è cambiato. */
    public function useWorkspace(int $workspaceId): void
    {
        if ($this->workspace === $workspaceId) {
            return;
        }

        $declare = $this->prepare('SET @wf_workspace = :workspace');

        if ($declare === false) {
            throw new PDOException('Dichiarazione dello spazio non preparata.');
        }

        $declare->execute(['workspace' => $workspaceId]);
        $this->workspace = $workspaceId;
    }

    /** Apre una transazione, o un punto di ritorno dentro quella già aperta. */
    public function beginTransaction(): bool
    {
        if ($this->depth === 0) {
            $opened = parent::beginTransaction();
            $this->depth = $opened ? 1 : 0;

            return $opened;
        }

        $this->exec('SAVEPOINT ' . $this->savepoint($this->depth));
        $this->depth++;

        return true;
    }

    /** Conferma la transazione, o rilascia il punto di ritorno più interno. */
    public function commit(): bool
    {
        if ($this->depth <= 1) {
            $this->depth = 0;

            return parent::commit();
        }

        $this->depth--;
        $this->exec('RELEASE SAVEPOINT ' . $this->savepoint($this->depth));

        return true;
    }

    /** Annulla la transazione, o torna al punto di ritorno più interno. */
    public function rollBack(): bool
    {
        if ($this->depth <= 1) {
            $this->depth = 0;

            return parent::rollBack();
        }

        $this->depth--;

        try {
            $this->exec('ROLLBACK TO SAVEPOINT ' . $this->savepoint($this->depth));
        } catch (PDOException $failure) {
            if ((int) ($failure->errorInfo[1] ?? 0) !== self::SAVEPOINT_MISSING) {
                throw $failure;
            }

            $this->depth = 0;
        }

        return true;
    }

    /** Il nome di un punto di ritorno, con la profondità. */
    private function savepoint(int $depth): string
    {
        return 'wf_savepoint_' . $depth;
    }

    /** Quante istruzioni sono passate da questa connessione. */
    public function statements(): int
    {
        return $this->statements;
    }

    /** Quanti millisecondi le istruzioni hanno speso nel database. */
    public function millis(): float
    {
        return $this->nanoseconds / Trace::NANOSECONDS_PER_MILLISECOND;
    }

    /**
     * Aggiunge il tempo di un'esecuzione; oltre la soglia scrive un avviso con l'istruzione, senza valori.
     *
     * @param string $sql l'istruzione, per il registro quando è lenta
     */
    public function spent(int $nanoseconds, string $sql = ''): void
    {
        $this->nanoseconds += $nanoseconds;

        if ($this->logger === null || $nanoseconds <= self::SLOW_MILLIS * 1_000_000) {
            return;
        }

        $this->logger->write(
            Logger::WARNING,
            self::SLOW_EVENT,
            'slow',
            'Istruzione oltre la soglia di ' . self::SLOW_MILLIS . ' ms: '
                . intdiv($nanoseconds, 1_000_000) . ' ms, '
                . trim((string) preg_replace('/\s+/', ' ', $sql)),
        );
    }

    /**
     * Prepara l'istruzione e ne misura il tempo.
     *
     * @param array<int, mixed> $options
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->statements++;
        $started = hrtime(true);

        try {
            return parent::prepare($query, $options);
        } finally {
            $this->spent(hrtime(true) - $started, $query);
        }
    }

    /** Esegue l'istruzione e ne misura il tempo. */
    public function exec(string $statement): int|false
    {
        $this->statements++;
        $started = hrtime(true);

        try {
            return parent::exec($statement);
        } finally {
            $this->spent(hrtime(true) - $started, $statement);
        }
    }

    /** Interroga il database e ne misura il tempo. */
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->statements++;
        $started = hrtime(true);

        try {
            return parent::query($query, $fetchMode, ...$fetchModeArgs);
        } finally {
            $this->spent(hrtime(true) - $started, $query);
        }
    }

    /** Quanti blocchi transazionali sono aperti, compresi i punti di ritorno. */
    public function transactionDepth(): int
    {
        return $this->depth;
    }
}
