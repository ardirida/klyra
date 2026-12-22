<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;
use Throwable;

/**
 * Il risultato di un calcolo costoso, messo da parte su disco.
 * La chiave contiene calcolo, proprietario, parametri e ultima modifica dei dati: niente da invalidare.
 * Nessun guasto del disco esce come eccezione.
 */
final class FileCache
{
    /** La forma di una chiave: tipo, proprietario e impronta esadecimale, come li compone keyOf(). */
    public const KEY_SHAPE = '/^[a-z][a-z0-9]{0,31}\.[0-9]{1,10}\.[0-9a-f]{64}$/';

    /** La forma delle chiavi vecchie, con la sola impronta: la riconoscono solo pulizia e svuotamento. */
    public const LEGACY_KEY_SHAPE = '/^[0-9a-f]{64}$/';

    /** Il suffisso dei file di cache, e quello dei lucchetti. */
    public const SUFFIX = '.json';
    public const LOCK_SUFFIX = '.lock';

    /**
     * Gli esiti che riguardano una voce e non il disco: non contano per l'interruttore.
     *
     * @var list<string>
     */
    private const ENTRY_FAULTS = [CacheFault::Oversize->value, CacheFault::Corrupt->value, CacheFault::Encode->value];

    /** Il separatore fra i pezzi della stringa da cui nasce la chiave. */
    public const SEPARATOR = "\n";

    /** Come si scrive un valore nullo dentro la stringa della chiave. */
    public const NOTHING = '-';

    /** Il tetto in byte di una voce letta. */
    public const MAX_BYTES = 4194304;

    /** Livelli di annidamento massimi di una voce letta. */
    public const MAX_DEPTH = 8;

    /** Dopo quanti secondi un lucchetto è abbandonato: più del tempo massimo di una richiesta. */
    public const LOCK_MAX_SECONDS = 120;

    /** Il nome con cui i guasti della cache entrano nel registro. */
    public const EVENT = 'cache.file';

    /** Dopo quanti secondi senza richieste una voce non serve più: sette giorni. */
    public const RETENTION_SECONDS = 604800;

    /** I byte casuali del suffisso del file temporaneo che si scrive e poi si rinomina. */
    private const TEMPORARY_SUFFIX_BYTES = 4;

    /** I permessi della cartella: il proprietario e il gruppo che esegue la leggono e la scrivono. */
    private const FOLDER_MODE = 0o770;

    /**
     * I lucchetti presi con claim() e non ancora restituiti.
     *
     * @var array<string, resource>
     */
    private array $held = [];

    /**
     * Riceve la cartella delle voci, il registro, l'interruttore per i guasti del disco e l'orologio.
     *
     * @param string $folder dove vivono le voci
     * @param Clock  $clock  l'orologio per l'età dei lucchetti
     */
    public function __construct(
        private readonly string $folder,
        private readonly Logger $logger,
        private readonly ?CircuitBreaker $breaker = null,
        private readonly Clock $clock = new SystemClock(),
    ) {
    }

    /**
     * La stringa da cui nasce una chiave, con i parametri accanto al loro nome. Pura.
     *
     * @param array<string, int|string|bool|null|list<int>|list<array<string, int>>> $parameters
     * @param string $revision l'ultima modifica dei dati sorgente
     * @throws RuntimeException se un parametro ha un tipo che non si sa scrivere
     */
    public static function print(string $calculation, int $ownerId, array $parameters, string $revision): string
    {
        $parts = [$calculation, (string) $ownerId];

        foreach ($parameters as $name => $value) {
            $parts[] = $name . '=' . self::flat($value);
        }

        $parts[] = $revision;

        return implode(self::SEPARATOR, $parts);
    }

    /** La versione dello schema delle chiavi: si alza a ogni cambio del calcolo o del formato di una voce. */
    public const KEY_VERSION = '1';

    /**
     * La chiave di una descrizione già composta, nella forma tipo.proprietario.impronta.
     *
     * @throws RuntimeException se la descrizione non comincia con un nome di calcolo e un proprietario
     */
    public static function keyOf(string $description): string
    {
        $parts = explode(self::SEPARATOR, $description, 3);

        if (
            count($parts) < 3
            || preg_match('/^[A-Za-z][A-Za-z0-9]{0,31}/', $parts[0], $type) !== 1
            || preg_match('/^[0-9]{1,10}$/', $parts[1]) !== 1
        ) {
            throw new RuntimeException('Descrizione di cache senza nome del calcolo o senza proprietario.');
        }

        return strtolower($type[0]) . '.' . $parts[1] . '.'
            . hash('sha256', self::KEY_VERSION . self::SEPARATOR . $description);
    }

    /**
     * Come un valore entra nella chiave: il falso non si confonde con il nulla, e le righe entrano campo per campo.
     *
     * @param int|string|bool|null|list<int>|list<array<string, int>> $value
     * @throws RuntimeException se il tipo non è uno di quelli dichiarati
     */
    private static function flat(int|string|bool|null|array $value): string
    {
        if ($value === null) {
            return self::NOTHING;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            $parts = [];

            foreach ($value as $item) {
                if (is_array($item)) {
                    $parts[] = '(' . self::row($item) . ')';

                    continue;
                }

                if (!is_int($item)) {
                    throw new RuntimeException('Parametro di cache con un elemento non intero.');
                }

                $parts[] = (string) $item;
            }

            return implode(',', $parts);
        }

        return (string) $value;
    }

    /**
     * Una riga di un elenco di righe, campo per campo.
     *
     * @param array<mixed> $row
     * @throws RuntimeException se un campo non ha un nome o non è un intero
     */
    private static function row(array $row): string
    {
        $fields = [];

        foreach ($row as $name => $field) {
            if (!is_string($name) || !is_int($field)) {
                throw new RuntimeException('Parametro di cache con una riga che non è fatta di campi interi con nome.');
            }

            $fields[] = $name . ':' . $field;
        }

        return implode(';', $fields);
    }

    /** Il file di una voce, dopo aver controllato che la chiave non esca dalla cartella. */
    public function path(string $key): string
    {
        return $this->folder . '/' . $this->checked($key) . self::SUFFIX;
    }

    /**
     * La voce, oppure null se manca o non si legge: chi chiama ricalcola in ogni caso.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array
    {
        $file = $this->path($key);

        if ($this->breaker !== null && $this->breaker->broken(CircuitBreaker::CACHE)) {
            return null;
        }

        try {
            $body = $this->body($file);

            if ($body === null) {
                return null;
            }

            $decoded = json_decode($body, true, self::MAX_DEPTH);

            if (!is_array($decoded)) {
                $this->note('corrupt', 'Voce di cache non decodificabile.');

                return null;
            }

            $this->breaker?->succeeded(CircuitBreaker::CACHE);

            return $decoded;
        } catch (Throwable $failure) {
            $this->note('failure', 'Lettura della cache fallita: ' . $failure->getMessage());

            return null;
        }
    }

    /** Il contenuto di una voce, oppure null se manca, è troppo grande o non si legge. */
    private function body(string $file): ?string
    {
        if (!is_file($file)) {
            return null;
        }

        $size = filesize($file);

        if ($size === false || $size > self::MAX_BYTES) {
            $this->note('oversize', 'Voce di cache oltre il tetto di lettura.');

            return null;
        }

        $body = file_get_contents($file);

        if ($body === false) {
            $this->note('unreadable', 'Voce di cache non leggibile.');

            return null;
        }

        return $body;
    }

    /**
     * Mette da parte una voce con un file temporaneo e un cambio di nome: chi legge non vede mai una voce a metà.
     *
     * @param array<string, mixed> $value
     */
    public function write(string $key, array $value): bool
    {
        $file = $this->path($key);
        $temporary = $file . '.' . bin2hex(random_bytes(self::TEMPORARY_SUFFIX_BYTES));

        if ($this->breaker !== null && $this->breaker->broken(CircuitBreaker::CACHE)) {
            return false;
        }

        try {
            if (!$this->ready()) {
                return false;
            }

            $body = json_encode($value, JSON_UNESCAPED_UNICODE);

            if ($body === false) {
                $this->note('encode', 'Voce di cache non codificabile.');

                return false;
            }

            if (file_put_contents($temporary, $body) === false) {
                $this->note('write', 'Voce di cache non scrivibile.');

                return false;
            }

            if (!rename($temporary, $file)) {
                unlink($temporary);
                $this->note('replace', 'Voce di cache non sostituibile.');

                return false;
            }

            $this->breaker?->succeeded(CircuitBreaker::CACHE);

            return true;
        } catch (Throwable $failure) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            $this->note('failure', 'Scrittura della cache fallita: ' . $failure->getMessage());

            return false;
        }
    }

    /** Svuota il deposito per tutti e dice quante voci ha tolto. Per un conto solo c'è forget(). */
    public function clear(): int
    {
        $entries = glob($this->folder . '/*');

        if ($entries === false) {
            $this->note('sweep', 'Cartella della cache non percorribile.');

            return 0;
        }

        $removed = 0;

        foreach ($entries as $entry) {
            if (!$this->isEntry(basename($entry))) {
                continue;
            }

            if (is_file($entry) && unlink($entry)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** Il proprietario di una voce, letto dal nome, oppure null. Pura. */
    public static function ownerOf(string $key): ?int
    {
        if (preg_match(self::KEY_SHAPE, $key) !== 1) {
            return null;
        }

        return (int) explode('.', $key)[1];
    }

    /**
     * Toglie le voci di alcuni proprietari e quelle non attribuibili, con i loro lucchetti.
     *
     * @param list<int> $ownerIds
     * @return int quante voci e lucchetti sono spariti
     */
    public function forget(array $ownerIds): int
    {
        $entries = glob($this->folder . '/*');

        if ($entries === false) {
            $this->note('sweep', 'Cartella della cache non percorribile.');

            return 0;
        }

        $removed = 0;

        foreach ($entries as $entry) {
            $name = basename($entry);

            if (!$this->isEntry($name) || !is_file($entry)) {
                continue;
            }

            $suffix = str_ends_with($name, self::LOCK_SUFFIX) ? self::LOCK_SUFFIX : self::SUFFIX;
            $owner = self::ownerOf(substr($name, 0, -strlen($suffix)));

            if (($owner === null || in_array($owner, $ownerIds, true)) && unlink($entry)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Quante voci sono più vecchie di un istante, senza toglierle.
     *
     * @return int quanti file la pulizia toglierebbe adesso
     */
    public function stale(int $before): int
    {
        return iterator_count($this->older($before));
    }

    /**
     * Quanti file della cartella non sono voci e nessuno toglierà.
     *
     * @return int
     */
    public function orphans(): int
    {
        $neighbours = array_map(
            CircuitBreaker::file(...),
            CircuitBreaker::DEPENDENCIES,
        );
        $orphans = 0;

        foreach ($this->entries() as $entry) {
            $name = basename($entry);

            if (!is_file($entry) || $this->isEntry($name) || in_array($name, $neighbours, true)) {
                continue;
            }

            $orphans++;
        }

        return $orphans;
    }

    /**
     * Toglie le voci più vecchie di un istante, guardando la data del file, e dice quante.
     *
     * @return int quanti file sono spariti
     */
    public function prune(int $before): int
    {
        $removed = 0;

        foreach ($this->older($before) as $entry) {
            if (unlink($entry)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * I file del deposito più vecchi di un istante, uno alla volta.
     *
     * @return \Generator<int, string> percorsi completi
     */
    private function older(int $before): \Generator
    {
        foreach ($this->entries() as $entry) {
            if (!$this->isEntry(basename($entry)) || !is_file($entry)) {
                continue;
            }

            $moment = filemtime($entry);

            if ($moment !== false && $moment < $before) {
                yield $entry;
            }
        }
    }

    /**
     * I file visibili della cartella, letti uno alla volta.
     *
     * @return \Generator<int, string> percorsi completi
     */
    private function entries(): \Generator
    {
        if (!is_dir($this->folder)) {
            return;
        }

        try {
            $folder = new \FilesystemIterator(
                $this->folder,
                \FilesystemIterator::CURRENT_AS_PATHNAME | \FilesystemIterator::SKIP_DOTS,
            );
        } catch (\UnexpectedValueException) {
            $this->note('sweep', 'Cartella della cache non percorribile.');

            return;
        }

        foreach ($folder as $entry) {
            if (!str_starts_with(basename($entry), '.')) {
                yield $entry;
            }
        }
    }

    /** Se un nome di file è una voce di questo deposito o il suo lucchetto. Pura. */
    private function isEntry(string $name): bool
    {
        foreach ([self::SUFFIX, self::LOCK_SUFFIX] as $suffix) {
            if (!str_ends_with($name, $suffix)) {
                continue;
            }

            $key = substr($name, 0, -strlen($suffix));

            if (preg_match(self::KEY_SHAPE, $key) === 1 || preg_match(self::LEGACY_KEY_SHAPE, $key) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mette da parte una voce, a meno che un'altra richiesta non la stia già scrivendo.
     *
     * @param array<string, mixed> $value
     */
    public function writeIfFirst(string $key, array $value): bool
    {
        if (isset($this->held[$key])) {
            return $this->write($key, $value);
        }

        $lock = $this->lock($key);

        if ($lock === null) {
            return false;
        }

        try {
            return $this->write($key, $value);
        } finally {
            $this->release($key, $lock);
        }
    }

    /** Prende il lucchetto per calcolare una voce: vero se è nostro, falso se è di un altro, null se il disco non si usa. */
    public function claim(string $key): ?bool
    {
        if (isset($this->held[$key])) {
            return true;
        }

        if ($this->breaker !== null && $this->breaker->broken(CircuitBreaker::CACHE)) {
            return null;
        }

        $handle = $this->lock($key);

        if ($handle !== null) {
            $this->held[$key] = $handle;

            return true;
        }

        return is_file($this->folder . '/' . $this->checked($key) . self::LOCK_SUFFIX) ? false : null;
    }

    /** Restituisce il lucchetto preso con claim(); se non lo si tiene, non fa niente. */
    public function unclaim(string $key): void
    {
        if (!isset($this->held[$key])) {
            return;
        }

        $handle = $this->held[$key];
        unset($this->held[$key]);

        $this->release($key, $handle);
    }

    /**
     * Prende il lucchetto di una chiave con l'apertura esclusiva; uno vecchio si toglie e si riprova una volta.
     *
     * @return resource|null
     */
    private function lock(string $key)
    {
        $file = $this->folder . '/' . $this->checked($key) . self::LOCK_SUFFIX;

        try {
            if (!$this->ready()) {
                return null;
            }

            if ($this->abandoned($file)) {
                unlink($file);
            } elseif (is_file($file)) {
                return null;
            }

            $handle = fopen($file, 'xb');

            return is_resource($handle) ? $handle : null;
        } catch (Throwable $failure) {
            if (!is_file($file)) {
                $this->note('lock', 'Lucchetto della cache non ottenibile: ' . $failure->getMessage());
            }

            return null;
        }
    }

    /** Se un lucchetto è più vecchio della soglia di abbandono. */
    private function abandoned(string $file): bool
    {
        $moment = is_file($file) ? filemtime($file) : false;

        return $moment !== false && $this->clock->now() - $moment > self::LOCK_MAX_SECONDS;
    }

    /**
     * Chiude e toglie il lucchetto di chi stava calcolando un valore.
     *
     * @param resource $handle
     */
    private function release(string $key, $handle): void
    {
        $file = $this->folder . '/' . $this->checked($key) . self::LOCK_SUFFIX;

        try {
            fclose($handle);

            if (is_file($file)) {
                unlink($file);
            }
        } catch (Throwable $failure) {
            $this->note('unlock', 'Lucchetto della cache non rilasciato: ' . $failure->getMessage());
        }
    }

    /** Se la cartella esiste ed è utilizzabile, creandola se manca. */
    private function ready(): bool
    {
        if (is_dir($this->folder)) {
            return true;
        }

        set_error_handler(static fn (): bool => true);

        try {
            $made = mkdir($this->folder, self::FOLDER_MODE, true);
        } finally {
            restore_error_handler();
        }

        if (!$made && !is_dir($this->folder)) {
            $this->note('folder', 'Cartella della cache non creabile: ' . $this->folder . '.');

            return false;
        }

        return true;
    }

    /**
     * La chiave, se ha la forma che questa classe produce: nessun nome di file da una stringa qualunque.
     *
     * @throws RuntimeException se la chiave non ha la forma dichiarata
     */
    private function checked(string $key): string
    {
        if (preg_match(self::KEY_SHAPE, $key) !== 1) {
            throw new RuntimeException('Chiave di cache di forma non ammessa.');
        }

        return $key;
    }

    /** Una riga di registro per un guasto che non ferma la richiesta; conta per l'interruttore se riguarda il disco. */
    private function note(string $outcome, string $detail): void
    {
        if (!in_array($outcome, self::ENTRY_FAULTS, true)) {
            $this->breaker?->failed(CircuitBreaker::CACHE);
        }

        $this->logger->write(Logger::WARNING, self::EVENT, $outcome, $detail);
    }

    /**
     * La chiave di una voce: tipo e proprietario in chiaro, poi l'impronta della descrizione. Pura.
     *
     * @param array<string, int|string|bool|null|list<int>> $parameters
     */
    public static function key(string $calculation, int $ownerId, array $parameters, string $revision): string
    {
        return self::keyOf(self::print($calculation, $ownerId, $parameters, $revision));
    }

    /**
     * La voce se c'è, altrimenti il calcolo messo da parte, con l'indicazione di dove viene.
     *
     * @param callable(): array<string, mixed> $compute
     * @return array{value: array<string, mixed>, cached: bool}
     */
    public function remember(string $key, callable $compute): array
    {
        $stored = $this->read($key);

        if ($stored !== null) {
            return ['value' => $stored, 'cached' => true];
        }

        $value = $compute();
        $this->writeIfFirst($key, $value);

        return ['value' => $value, 'cached' => false];
    }
}
