<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOStatement;
use RuntimeException;
use Wf\Core\CircuitBreaker;
use Wf\Core\Config;
use Wf\Core\DependencyError;
use Wf\Core\Logger;

/**
 * Le due destinazioni del database e la scelta di quale riceve un'istruzione.
 *
 * Le letture vanno alla copia se c'è; dopo la prima scrittura tutta la richiesta va dove si scrive.
 */
final class Cluster extends PDO implements WorkspaceAware
{
    /** L'evento del ripiego sulla destinazione di scrittura. */
    public const EVENT = 'database.read';

    /** L'esito di quell'evento. */
    public const FALLBACK = 'fallback';

    /** Un'istruzione che legge soltanto. */
    private const READING = '/^\s*SELECT\b/i';

    /** Quello che dentro una lettura scrive: un blocco di riga o un file sul server. */
    private const WRITING = '/\bFOR\s+(?:UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b|\bINTO\s+(?:OUTFILE|DUMPFILE)\b/i';

    /** Più istruzioni in una stringa. */
    private const SEPARATED = '/;\s*\S/';

    /** Lo stato del driver quando non c'è errore. */
    private const NO_ERROR = '00000';

    private ?Connection $reader = null;
    private ?Connection $writer = null;

    /** La destinazione che ha ricevuto l'ultima istruzione. */
    private ?Connection $latest = null;

    /** Se la richiesta ha già scritto. */
    private bool $written = false;

    /** Se la copia non ha risposto: nella stessa richiesta non si riprova. */
    private bool $unreachable = false;

    /** Il rifiuto della destinazione di scrittura in questa richiesta, per non pagare due volte l'attesa. */
    private ?DependencyError $refused = null;

    /** Lo spazio dichiarato, da ripetere a ogni connessione che si apre. */
    private ?int $workspace = null;

    /**
     * Il costruttore di PDO non si chiama: ogni metodo è riscritto qui.
     *
     * @param ?Destination $read null se non c'è una copia per le letture
     */
    public function __construct(
        private readonly Destination $write,
        private readonly ?Destination $read = null,
        private readonly ?CircuitBreaker $breaker = null,
        private readonly ?Logger $logger = null,
    ) {
    }

    /** Le due destinazioni dell'applicazione, senza aprire connessioni. */
    public static function fromConfig(
        Config $config,
        ?CircuitBreaker $breaker = null,
        ?Logger $logger = null,
    ): self {
        return new self(Database::writeTarget($config), Database::readTarget($config), $breaker, $logger);
    }

    /** Dichiara lo spazio a entrambe le destinazioni, senza contarlo come scrittura. */
    public function useWorkspace(int $workspaceId): void
    {
        $this->workspace = $workspaceId;
        $this->writer?->useWorkspace($workspaceId);
        $this->reader?->useWorkspace($workspaceId);
    }

    /** Se un'istruzione si limita a leggere. Pura. */
    public static function readOnly(string $sql): bool
    {
        if (preg_match(self::READING, $sql) !== 1) {
            return false;
        }

        return preg_match(self::WRITING, $sql) !== 1 && preg_match(self::SEPARATED, $sql) !== 1;
    }

    /** Quante istruzioni sono passate dalla copia. */
    public function reads(): int
    {
        return $this->reader?->statements() ?? 0;
    }

    /** Quante istruzioni sono passate dalla destinazione di scrittura. */
    public function writes(): int
    {
        return $this->writer?->statements() ?? 0;
    }

    /** Quante istruzioni ha emesso la richiesta, senza aprire connessioni per contarle. */
    public function statements(): int
    {
        return $this->reads() + $this->writes();
    }

    /** Quanti millisecondi le istruzioni hanno speso nei due database. */
    public function millis(): float
    {
        return ($this->reader?->millis() ?? 0.0) + ($this->writer?->millis() ?? 0.0);
    }

    /**
     * Prepara l'istruzione sul database giusto: le letture possono andare alla replica, le scritture no.
     *
     * @param array<int, mixed> $options
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->destination($query)->prepare($query, $options);
    }

    /** Esegue l'istruzione sul database giusto. */
    public function exec(string $statement): int|false
    {
        return $this->destination($statement)->exec($statement);
    }

    /** Interroga il database giusto. */
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $this->destination($query)->query($query, $fetchMode, ...$fetchModeArgs);
    }

    /** La transazione vive dove si scrive e conta come una scrittura. */
    public function beginTransaction(): bool
    {
        $this->written = true;

        return $this->writer()->beginTransaction();
    }

    /** Conferma la transazione aperta. */
    public function commit(): bool
    {
        return $this->opened()->commit();
    }

    /** Annulla la transazione aperta. */
    public function rollBack(): bool
    {
        return $this->opened()->rollBack();
    }

    /** Senza una connessione di scrittura aperta non c'è transazione. */
    public function inTransaction(): bool
    {
        return $this->writer?->inTransaction() ?? false;
    }

    /** L'identificativo dell'ultima riga inserita nella transazione aperta. */
    public function lastInsertId(?string $name = null): string|false
    {
        return $this->opened()->lastInsertId($name);
    }

    /** Il codice dell'ultimo errore, dal database usato per ultimo. */
    public function errorCode(): ?string
    {
        return $this->latest?->errorCode();
    }

    /**
     * Il dettaglio dell'ultimo errore, dal database usato per ultimo.
     *
     * @return array<int, mixed>
     */
    public function errorInfo(): array
    {
        return $this->latest?->errorInfo() ?? [self::NO_ERROR, null, null];
    }

    /** Gli attributi si chiedono alla destinazione di scrittura. */
    public function getAttribute(int $attribute): mixed
    {
        return $this->writer()->getAttribute($attribute);
    }

    /** Le opzioni si dichiarano dove la connessione nasce. */
    public function setAttribute(int $attribute, mixed $value): bool
    {
        throw new RuntimeException('Le opzioni della connessione si dichiarano dove la connessione nasce.');
    }

    /** Niente quote a mano: i valori si legano ai segnaposto. */
    public function quote(string $string, int $type = PDO::PARAM_STR): string|false
    {
        throw new RuntimeException('Un valore si lega a un segnaposto, non si incolla dentro un\'istruzione.');
    }

    /** Quale destinazione riceve un'istruzione. */
    private function destination(string $sql): Connection
    {
        if (!self::readOnly($sql)) {
            $this->written = true;
        }

        $connection = $this->written ? $this->writer() : $this->reader();
        $this->latest = $connection;

        return $connection;
    }

    /** Il database su cui si scrive, aperto alla prima richiesta. Un rifiuto si ricorda e non si riprova. */
    private function writer(): Connection
    {
        if ($this->writer instanceof Connection) {
            return $this->writer;
        }

        if ($this->refused !== null) {
            throw $this->refused;
        }

        try {
            $this->writer = Database::reach($this->write, CircuitBreaker::DATABASE, $this->breaker, $this->logger);

            if ($this->workspace !== null) {
                $this->writer->useWorkspace($this->workspace);
            }

            return $this->writer;
        } catch (DependencyError $failure) {
            $this->refused = $failure;

            throw $failure;
        }
    }

    /** La connessione di lettura, o quella di scrittura se la copia non risponde. */
    private function reader(): Connection
    {
        if ($this->reader instanceof Connection) {
            return $this->reader;
        }

        if ($this->read === null || $this->unreachable) {
            return $this->writer();
        }

        try {
            $this->reader = Database::reach($this->read, CircuitBreaker::DATABASE_READ, $this->breaker, $this->logger);

            if ($this->workspace !== null) {
                $this->reader->useWorkspace($this->workspace);
            }

            return $this->reader;
        } catch (DependencyError $failure) {
            $this->unreachable = true;
            $this->logger?->write(
                Logger::WARNING,
                self::EVENT,
                self::FALLBACK,
                'Destinazione di lettura non raggiungibile, le letture passano da quella di scrittura: '
                . $failure->getMessage(),
            );

            return $this->writer();
        }
    }

    /** La connessione di scrittura già aperta. */
    private function opened(): Connection
    {
        if (!$this->writer instanceof Connection) {
            throw new RuntimeException('Nessuna istruzione di scrittura è ancora passata da questa richiesta.');
        }

        return $this->writer;
    }

    /** Quanti blocchi transazionali sono aperti sulla destinazione di scrittura. */
    public function transactionDepth(): int
    {
        return $this->writer?->transactionDepth() ?? 0;
    }
}
