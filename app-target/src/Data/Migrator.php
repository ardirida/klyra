<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOException;
use Wf\Core\DependencyError;
use Wf\Core\Trace;

/**
 * Applica in ordine le migrazioni e tiene il registro di quelle applicate.
 *
 * Le istruzioni di schema fanno commit da sole: dopo un'interruzione si riesegue, non si annulla.
 */
final class Migrator
{
    /** Numero a tre cifre, trattino, descrizione in minuscolo. */
    public const FILE_SHAPE = '/^([0-9]{3})-([a-z0-9]+(?:-[a-z0-9]+)*)\.sql$/';

    /** Il registro, creato prima di ogni migrazione. */
    private const LEDGER = 'CREATE TABLE IF NOT EXISTS wf_migrations ('
        . ' number     SMALLINT UNSIGNED NOT NULL,'
        . ' name       VARCHAR(120) NOT NULL,'
        . ' applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,'
        . ' checksum   CHAR(64) NULL COMMENT \'SHA-256 del file nel momento in cui e stato applicato\','
        . ' PRIMARY KEY (number)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    /** La colonna dell'impronta per i registri più vecchi, aggiunta solo se manca. */
    private const LEDGER_HAS_CHECKSUM = 'SELECT COUNT(*) FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wf_migrations\' AND COLUMN_NAME = \'checksum\'';
    private const LEDGER_ADD_CHECKSUM = 'ALTER TABLE wf_migrations ADD COLUMN checksum CHAR(64) NULL'
        . ' COMMENT \'SHA-256 del file nel momento in cui e stato applicato\'';

    /** I passi che tolgono dati o strutture, cercati anche dentro le istruzioni preparate. */
    private const DESTRUCTIVE = '/\b(DROP\s+TABLE|DROP\s+COLUMN|DROP\s+(?!(?:FOREIGN|PRIMARY|INDEX|KEY|CHECK|CONSTRAINT|DEFAULT|VIEW|FUNCTION|PROCEDURE|TRIGGER)\b)`?\w+|TRUNCATE(?:\s+TABLE)?|RENAME\s+TABLE|RENAME\s+(?:TO|AS)|RENAME\s+COLUMN|DELETE\s+FROM)\b/i';

    /**
     * Riceve la connessione, la cartella delle migrazioni e se può applicare quelle che tolgono qualcosa.
     *
     * @param bool $allowDestructive se i passi distruttivi si applicano
     */
    public function __construct(
        private readonly PDO $connection,
        private readonly string $folder,
        private readonly bool $allowDestructive = true,
    ) {
    }

    /**
     * Applica le migrazioni mancanti; prima controlla tutti i file e prende il lucchetto.
     *
     * @return list<array{number: int, name: string, applied: bool, milliseconds: int}>
     * @throws DependencyError se un'altra esecuzione è in corso, se una migrazione fallisce o un file applicato è cambiato
     */
    public function run(): array
    {
        if (!$this->lock()) {
            throw new DependencyError('Un\'altra esecuzione delle migrazioni tiene il lucchetto ' . self::LOCK . ': si riprova quando è finita.');
        }

        try {
            $this->connection->exec(self::LEDGER);
            $this->ensureChecksumColumn();

            $done = $this->applied();
            $recorded = $this->checksums();
            $highest = $done === [] ? 0 : max($done);
            $plan = [];

            foreach (self::files($this->folder) as $migration) {
                $pending = !in_array($migration['number'], $done, true);
                $sql = $this->contentsOf($migration);
                $checksum = self::checksum($sql);

                if ($pending && $migration['number'] < $highest) {
                    throw new DependencyError(sprintf(
                        'Migrazione %03d da applicare con un numero più basso dell\'ultima applicata (%03d): su un\'installazione nuova andrebbe in un altro ordine. Prende un numero nuovo.',
                        $migration['number'],
                        $highest,
                    ));
                }

                if (!$pending && self::changed($recorded[$migration['number']] ?? null, $checksum)) {
                    throw new DependencyError(sprintf(
                        'Migrazione %03d già applicata con un file diverso: impronta registrata %s, impronta del file %s. Un file applicato non si modifica: la modifica va in una migrazione nuova.',
                        $migration['number'],
                        (string) $recorded[$migration['number']],
                        $checksum,
                    ));
                }

                if ($pending && !$this->allowDestructive && self::destructiveStep($sql) !== null) {
                    throw new DependencyError(sprintf(
                        'Migrazione %03d contiene un passo distruttivo (%s) e il comando non lo ammette: si rilancia con --allow-destructive=1 dopo avere verificato la copia di sicurezza.',
                        $migration['number'],
                        (string) self::destructiveStep($sql),
                    ));
                }

                $plan[] = ['migration' => $migration, 'pending' => $pending, 'checksum' => $checksum];
            }

            $report = [];

            foreach ($plan as $step) {
                $migration = $step['migration'];

                $report[] = [
                    'number' => $migration['number'],
                    'name' => $migration['name'],
                    'applied' => $step['pending'],
                    'milliseconds' => $step['pending'] ? $this->apply($migration) : 0,
                ];

                if ($step['pending'] || ($recorded[$migration['number']] ?? null) === null) {
                    $this->record($migration['number'], $step['checksum']);
                }
            }

            return $report;
        } finally {
            $this->unlock();
        }
    }

    /** Il lucchetto del server che lascia passare una sola esecuzione alla volta. */
    private const LOCK = 'wf_migrations';

    /** Prende il lucchetto senza aspettare e dice se l'ha ottenuto. */
    private function lock(): bool
    {
        $asked = $this->connection->query("SELECT GET_LOCK('" . self::LOCK . "', 0)");

        return $asked !== false && (int) $asked->fetchColumn() === 1;
    }

    /** Rilascia il lucchetto. */
    private function unlock(): void
    {
        $this->connection->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
    }

    /** L'impronta SHA-256 di un file di migrazione. */
    public static function checksum(string $sql): string
    {
        return hash('sha256', $sql);
    }

    /** Se un file registrato è cambiato rispetto all'impronta registrata. */
    public static function changed(?string $recorded, string $current): bool
    {
        return $recorded !== null && $recorded !== $current;
    }

    /** Il primo passo distruttivo di una migrazione, o null; i commenti non contano. */
    public static function destructiveStep(string $sql): ?string
    {
        foreach (self::statements($sql) as $statement) {
            if (preg_match(self::DESTRUCTIVE, $statement, $found) === 1) {
                return strtoupper((string) preg_replace('/\s+/', ' ', $found[1]));
            }
        }

        return null;
    }

    /**
     * Il testo di una migrazione, letto dal suo file.
     *
     * @param array{number: int, name: string, path: string} $migration
     * @throws DependencyError se il file non si legge
     */
    private function contentsOf(array $migration): string
    {
        $sql = file_get_contents($migration['path']);

        if ($sql === false) {
            throw new DependencyError('Migrazione non leggibile: ' . basename($migration['path']) . '.');
        }

        return $sql;
    }

    /** Aggiunge al registro delle migrazioni la colonna dell'impronta, se il registro è nato prima di lei. */
    private function ensureChecksumColumn(): void
    {
        $present = $this->connection->query(self::LEDGER_HAS_CHECKSUM);

        if ($present !== false && (int) $present->fetchColumn() === 0) {
            $this->connection->exec(self::LEDGER_ADD_CHECKSUM);
        }
    }

    /**
     * Le impronte registrate, per numero di migrazione.
     *
     * @return array<int, string|null> numero verso impronta, null se la riga non ne ha
     * @throws DependencyError se il registro non si legge
     */
    private function checksums(): array
    {
        $rows = $this->connection->query('SELECT number, checksum FROM wf_migrations');

        if ($rows === false) {
            throw new DependencyError('Registro delle migrazioni non leggibile.');
        }

        $recorded = [];

        foreach ($rows->fetchAll() as $row) {
            $recorded[(int) $row['number']] = $row['checksum'] === null ? null : (string) $row['checksum'];
        }

        return $recorded;
    }

    /** Scrive l'impronta di una migrazione già applicata. */
    private function record(int $number, string $checksum): void
    {
        $update = $this->connection->prepare('UPDATE wf_migrations SET checksum = ? WHERE number = ?');
        $update->execute([$checksum, $number]);
    }

    /**
     * I file della cartella, in ordine di numero.
     *
     * @return list<array{number: int, name: string, path: string}>
     * @throws DependencyError se un nome non rispetta la convenzione o un numero si ripete
     */
    public static function files(string $folder): array
    {
        $found = [];
        $numbers = [];

        foreach ((array) glob($folder . '/*.sql') as $path) {
            if (!is_string($path)) {
                continue;
            }

            $parsed = self::parse(basename($path));

            if ($parsed === null) {
                throw new DependencyError('Nome di migrazione fuori convenzione: ' . basename($path) . '.');
            }

            if (isset($numbers[$parsed['number']])) {
                throw new DependencyError('Due migrazioni con lo stesso numero: ' . $numbers[$parsed['number']] . ' e ' . basename($path) . '.');
            }

            $numbers[$parsed['number']] = basename($path);
            $found[] = $parsed + ['path' => $path];
        }

        usort($found, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $found;
    }

    /**
     * Numero e nome dal nome del file, oppure null se il file non è una migrazione.
     *
     * @return array{number: int, name: string}|null null se il nome non rispetta la convenzione
     */
    public static function parse(string $fileName): ?array
    {
        if (preg_match(self::FILE_SHAPE, $fileName, $parts) !== 1) {
            return null;
        }

        return ['number' => (int) $parts[1], 'name' => $parts[2]];
    }

    /**
     * Le migrazioni con il loro stato, senza applicarne nessuna.
     *
     * @return list<array{number: int, name: string, applied: bool}>
     * @throws DependencyError se un file non rispetta la convenzione o il registro non si legge
     */
    public function preview(): array
    {
        $exists = $this->connection->query(
            'SELECT COUNT(*) FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wf_migrations\'',
        );
        $done = ($exists !== false && (int) $exists->fetchColumn() > 0) ? $this->applied() : [];

        return self::states(self::files($this->folder), $done);
    }

    /**
     * Lo stato di ogni file rispetto al registro. Pura.
     *
     * @param list<array{number: int, name: string}> $files
     * @param list<int> $done
     * @return list<array{number: int, name: string, applied: bool}>
     */
    public static function states(array $files, array $done): array
    {
        $states = [];

        foreach ($files as $migration) {
            $states[] = [
                'number' => $migration['number'],
                'name' => $migration['name'],
                'applied' => in_array($migration['number'], $done, true),
            ];
        }

        return $states;
    }

    /**
     * Divide un file nelle sue istruzioni, ignorando stringhe e commenti.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $at = 0;

        while ($at < $length) {
            $comment = self::commentLength($sql, $at);

            if ($comment > 0) {
                $current .= ' ';
                $at += $comment;
                continue;
            }

            $quoted = self::quotedLength($sql, $at);

            if ($quoted > 0) {
                $current .= substr($sql, $at, $quoted);
                $at += $quoted;
                continue;
            }

            if ($sql[$at] === ';') {
                $statements[] = trim($current);
                $current = '';
                $at++;
                continue;
            }

            $current .= $sql[$at];
            $at++;
        }

        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $one): bool => $one !== ''));
    }

    /** La lunghezza del commento che comincia qui, zero se nessuno; il doppio trattino vale solo con uno spazio dopo. */
    private static function commentLength(string $sql, int $at): int
    {
        $rest = substr($sql, $at);

        if (preg_match('/^(?:--[ \t]|#)[^\n]*/', $rest, $line) === 1) {
            return strlen($line[0]);
        }

        if (preg_match('~^/\*.*?(?:\*/|$)~s', $rest, $block) === 1) {
            return strlen($block[0]);
        }

        return 0;
    }

    /** La lunghezza della stringa che comincia qui, zero se nessuna. */
    private static function quotedLength(string $sql, int $at): int
    {
        $quote = $sql[$at];

        if ($quote !== "'" && $quote !== '"' && $quote !== '`') {
            return 0;
        }

        $length = strlen($sql);
        $cursor = $at + 1;

        while ($cursor < $length) {
            if ($sql[$cursor] === '\\' && $quote !== '`') {
                $cursor += 2;
                continue;
            }

            if ($sql[$cursor] === $quote) {
                if (($sql[$cursor + 1] ?? '') !== $quote) {
                    return $cursor + 1 - $at;
                }
                $cursor += 2;
                continue;
            }

            $cursor++;
        }

        return $length - $at;
    }

    /**
     * I numeri delle migrazioni già applicate.
     *
     * @return list<int>
     */
    private function applied(): array
    {
        $rows = $this->connection->query('SELECT number FROM wf_migrations');

        if ($rows === false) {
            throw new DependencyError('Registro delle migrazioni non leggibile.');
        }

        return array_map(static fn (array $row): int => (int) $row['number'], $rows->fetchAll());
    }

    /** Un'istruzione che definisce lo schema, anche dentro una stringa preparata. */
    private const SCHEMA_CHANGE = '/\b(?:TRUNCATE\b|(?:CREATE|ALTER|DROP|RENAME)\b[\s\S]*?\b(?:TABLE|VIEW|FUNCTION|PROCEDURE|INDEX|TRIGGER|USER|DATABASE|SCHEMA|EVENT)\b)/i';

    /** Un riempimento a lotti: UPDATE o DELETE che finisce con LIMIT, da ripetere finché tocca righe. */
    private const BATCH = '/^(?:UPDATE|DELETE)\b[\s\S]*\bLIMIT\s+[0-9]+\s*$/i';
    private const PREPARED_BATCH = '/\'\s*(?:UPDATE|DELETE)\b(?:[^\']|\'\')*\bLIMIT\s+[0-9]+\s*\'/i';

    /**
     * Esegue un file e lo registra; solo un file di soli dati sta in una transazione.
     *
     * @param array{number: int, name: string, path: string} $migration
     * @return int i millisecondi
     * @throws DependencyError se il file non si legge o un'istruzione fallisce
     */
    private function apply(array $migration): int
    {
        $sql = file_get_contents($migration['path']);

        if ($sql === false) {
            throw new DependencyError('Migrazione non leggibile: ' . basename($migration['path']) . '.');
        }

        $statements = self::statements($sql);
        $transactional = self::transactional($statements) && !self::batched($statements);
        $started = hrtime(true);

        if ($transactional) {
            $this->connection->beginTransaction();
        }

        foreach ($statements as $position => $statement) {
            try {
                $affected = $this->connection->exec($statement);

                if (self::repeats($this->textOf($statement))) {
                    while ($affected !== false && $affected > 0) {
                        $affected = $this->connection->exec($statement);
                    }
                }
            } catch (PDOException $failure) {
                if ($transactional) {
                    $this->connection->rollBack();
                }

                throw new DependencyError(sprintf(
                    'Migrazione %03d fallita alla istruzione %d: %s%s',
                    $migration['number'],
                    $position + 1,
                    $failure->getMessage(),
                    $transactional
                        ? ' Transazione annullata: nessuna istruzione del file è in vigore.'
                        : ' Il file definisce lo schema e il motore esegue un commit implicito a ogni istruzione di definizione: le istruzioni precedenti restano in vigore, e il recupero è la riesecuzione del file.',
                ));
            }
        }

        $elapsed = intdiv(hrtime(true) - $started, Trace::NANOSECONDS_PER_MILLISECOND);

        $record = $this->connection->prepare('INSERT INTO wf_migrations (number, name) VALUES (?, ?)');
        $record->execute([$migration['number'], $migration['name']]);

        if ($transactional) {
            $this->connection->commit();
        }

        return $elapsed;
    }

    /**
     * Se un file si può mettere in una transazione: nessuna istruzione di schema. Pura.
     *
     * @param list<string> $statements
     */
    public static function transactional(array $statements): bool
    {
        foreach ($statements as $statement) {
            if (preg_match(self::SCHEMA_CHANGE, $statement) === 1) {
                return false;
            }
        }

        return true;
    }

    /** Se un'istruzione è un riempimento a lotti. Pura. */
    public static function repeats(string $statement): bool
    {
        return preg_match(self::BATCH, trim($statement)) === 1;
    }

    /**
     * Se un file contiene un riempimento a lotti. Pura.
     *
     * @param list<string> $statements
     */
    public static function batched(array $statements): bool
    {
        foreach ($statements as $statement) {
            if (self::repeats($statement) || preg_match(self::PREPARED_BATCH, $statement) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Il testo che un'istruzione esegue davvero: per EXECUTE stmt quello preparato in @sql. */
    private function textOf(string $statement): string
    {
        if (preg_match('/^EXECUTE\s+stmt$/i', trim($statement)) !== 1) {
            return $statement;
        }

        $prepared = $this->connection->query('SELECT @sql');
        $text = $prepared === false ? null : $prepared->fetchColumn();

        return is_string($text) ? $text : '';
    }
}
