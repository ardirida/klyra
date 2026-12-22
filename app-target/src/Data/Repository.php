<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;
use Wf\Core\ConflictError;
use Wf\Core\PermissionError;
use Wf\Core\NotFoundError;
use Wf\Security\Fields;
use Wf\Security\Permissions;

/**
 * La base dei depositi di dati che appartengono a qualcuno.
 *
 * Ogni istruzione nomina il proprietario; riga assente e riga altrui danno lo stesso rifiuto.
 */
abstract class Repository
{
    /** Il segnaposto del proprietario, obbligatorio in ogni istruzione. */
    public const OWNER_BINDING = ':owner';

    /** Il segnaposto della revisione, obbligatorio in ogni scrittura condizionata. */
    public const VERSION_BINDING = ':version';

    /** La forma di un identificativo di riga che arriva dal client. */
    public const IDENTIFIER_SHAPE = '/^[1-9][0-9]{0,9}$/';

    /** Il messaggio di una scrittura che non ha toccato niente. */
    private const MISSING = 'Scrittura senza effetto: riga assente o di un altro proprietario.';

    /** Quante volte si riprova una transazione dopo il primo tentativo. */
    public const RETRIES = 3;

    /** L'attesa prima del primo nuovo tentativo, in microsecondi; raddoppia ogni volta. */
    public const FIRST_WAIT = 50000;

    /** La parte casuale dell'attesa, perché due richieste non riprovino insieme. */
    public const JITTER = 50000;

    /** I codici di MySQL per stallo e attesa scaduta su un lucchetto: i soli che si riprovano. */
    public const RETRYABLE = [1213, 1205];

    /** Il codice di MySQL per un valore duplicato in una colonna unica. */
    public const DUPLICATE = 1062;

    /**
     * Riceve la connessione, il proprietario delle righe e il ruolo di chi agisce.
     *
     * @param string $role uno dei ruoli del modello dei permessi
     * @throws RuntimeException se manca il proprietario o il ruolo non esiste
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $ownerId,
        private readonly string $role,
    ) {
        if ($ownerId < 1) {
            throw new RuntimeException('Deposito costruito senza proprietario.');
        }

        Permissions::of($role);
    }

    /** Se un'istruzione nomina il proprietario. Pura. */
    public static function constrained(string $sql): bool
    {
        return str_contains($sql, self::OWNER_BINDING);
    }

    /** Se una scrittura confronta la revisione. Pura. */
    public static function versioned(string $sql): bool
    {
        return str_contains($sql, self::VERSION_BINDING);
    }

    /** Se un errore del database va riprovato. */
    public static function retryable(?int $driverCode): bool
    {
        return $driverCode !== null && in_array($driverCode, self::RETRYABLE, true);
    }

    /** L'attesa prima dell'ennesimo tentativo, senza la parte casuale. Pura. */
    public static function waitBefore(int $attempt): int
    {
        return $attempt < 1 ? 0 : self::FIRST_WAIT << ($attempt - 1);
    }

    /**
     * La riga senza i campi riservati al ruolo.
     *
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    protected function delivered(string $resource, ?array $row): ?array
    {
        return $row === null ? null : Fields::strip($resource, $this->role, $row);
    }

    /** Quello che va detto alla connessione prima di ogni istruzione; qui niente. */
    protected function beforeStatement(): void
    {
    }

    /** Il proprietario a cui ogni interrogazione è legata. */
    protected function ownerId(): int
    {
        return $this->ownerId;
    }

    /**
     * Nega se il ruolo non ha il permesso.
     *
     * @throws PermissionError se il ruolo non ha il permesso
     */
    protected function permit(string $permission): void
    {
        if (!Permissions::allows($this->role, $permission)) {
            throw new PermissionError('Permesso mancante per il ruolo ' . $this->role . ': ' . $permission . '.');
        }
    }

    /**
     * Una riga sola, o null se non c'è o è di un altro.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function first(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Tutte le righe di un'interrogazione.
     *
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    protected function many(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** Una somma di centesimi come intero, o un'eccezione se non ci sta; nessuna riga vale zero. */
    public static function wholeCents(mixed $aggregate): int
    {
        if ($aggregate === null) {
            return 0;
        }

        if (is_int($aggregate)) {
            return $aggregate;
        }

        $written = (string) $aggregate;

        if (preg_match('/^-?[0-9]+$/', $written) !== 1) {
            throw new RuntimeException('Aggregato di centesimi non intero: ' . $written . '.');
        }

        $digits = ltrim($written, '-');
        $limit = ltrim((string) ($written[0] === '-' ? PHP_INT_MIN : PHP_INT_MAX), '-');

        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new RuntimeException('Aggregato di centesimi oltre l\'intero della macchina: ' . $written . '.');
        }

        return (int) $written;
    }

    /**
     * Una scrittura che deve toccare almeno una riga.
     *
     * @param array<string, mixed> $params
     * @throws NotFoundError se non ha toccato niente
     */
    protected function change(string $sql, array $params = []): void
    {
        if ($this->run($sql, $params)->rowCount() < 1) {
            throw new NotFoundError(self::MISSING);
        }
    }

    /**
     * Una scrittura che vale solo se la revisione è ancora quella letta.
     *
     * @param array<string, mixed> $params
     * @param callable(): ?int $current la revisione attuale, null se la riga non c'è
     * @throws NotFoundError se la riga non c'è o è di un altro
     * @throws ConflictError se la riga è cambiata dopo la lettura
     */
    protected function revise(string $sql, array $params, int $expected, callable $current): void
    {
        if (!self::versioned($sql)) {
            throw new RuntimeException('Scrittura senza confronto di revisione in ' . static::class . '.');
        }

        if (!Version::valid($expected)) {
            throw new RuntimeException('Revisione attesa fuori dall\'intervallo della colonna: ' . $expected . '.');
        }

        $params[substr(self::VERSION_BINDING, 1)] = $expected;

        if ($this->run($sql, $params)->rowCount() >= 1) {
            return;
        }

        $found = $current();

        if ($found === null) {
            throw new NotFoundError(self::MISSING);
        }

        if ($found !== $expected) {
            throw new ConflictError(
                'Riga cambiata dopo la lettura: attesa la revisione ' . $expected . ', trovata la ' . $found . '.',
            );
        }

        throw new ConflictError('Riga già nello stato che la scrittura chiedeva, alla revisione ' . $expected . '.');
    }

    /**
     * Una cancellazione che può non trovare niente.
     *
     * @param array<string, mixed> $params
     * @return int quante righe sono sparite
     */
    protected function sweep(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * Un inserimento, con l'identificativo nato.
     *
     * @param array<string, mixed> $params
     */
    protected function add(string $sql, array $params = []): int
    {
        $this->run($sql, $params);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Esegue un blocco di scritture come una cosa sola; se ripetibile, lo riprova dopo uno stallo.
     *
     * Dentro una transazione già aperta non si riprova: lo fa chi l'ha aperta.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    protected function atomic(callable $work, bool $repeatable): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work();
        }

        $pdo = $this->pdo;
        $once = static function () use ($pdo, $work): mixed {
            try {
                $pdo->beginTransaction();
                $result = $work();
                $pdo->commit();

                return $result;
            } catch (Throwable $failure) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $failure;
            }
        };

        return $repeatable ? self::retried($once) : $once();
    }

    /**
     * Ripete una transazione intera dopo uno stallo o un'attesa scaduta, al più RETRIES volte.
     *
     * @template T
     * @param callable(): T $transaction
     * @return T
     */
    public static function retried(callable $transaction): mixed
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return $transaction();
            } catch (Throwable $failure) {
                if ($attempt > self::RETRIES || !self::retryable(self::driverCode($failure))) {
                    throw $failure;
                }

                usleep(self::waitBefore($attempt) + random_int(0, self::JITTER));
            }
        }
    }

    /** Il tipo con cui legare un valore: interi e booleani hanno il loro. */
    public static function bindingOf(mixed $value): int
    {
        return match (true) {
            $value === null => PDO::PARAM_NULL,
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            default => PDO::PARAM_STR,
        };
    }

    /** Il codice dell'errore del driver, se c'è. */
    private static function driverCode(Throwable $failure): ?int
    {
        if (!$failure instanceof PDOException) {
            return null;
        }

        $code = $failure->errorInfo[1] ?? null;

        return is_int($code) ? $code : null;
    }

    /**
     * Prepara ed esegue legando il proprietario dopo i valori di chi chiama.
     *
     * @param array<string, mixed> $params
     * @throws RuntimeException se l'istruzione non nomina il proprietario
     */
    private function run(string $sql, array $params): PDOStatement
    {
        if (!self::constrained($sql)) {
            throw new RuntimeException('Interrogazione senza vincolo di appartenenza in ' . static::class . '.');
        }

        $this->beforeStatement();

        $params[substr(self::OWNER_BINDING, 1)] = $this->ownerId;
        $statement = $this->pdo->prepare($sql);

        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value, self::bindingOf($value));
        }

        try {
            $statement->execute();
        } catch (PDOException $failure) {
            if (self::driverCode($failure) === self::DUPLICATE) {
                throw new ConflictError('Valore già presente su una colonna dichiarata unica.');
            }

            throw $failure;
        }

        return $statement;
    }
}
