<?php
declare(strict_types=1);

namespace Wf\Core;

use Throwable;

/**
 * Quanto fatica la macchina, e che cosa si rinvia quando fatica troppo.
 * Le rotte rinviabili ricevono un rifiuto temporaneo; accesso e salvataggi restano serviti.
 */
final class Load
{
    /** Il tempo medio oltre cui la macchina è satura, in millisecondi; non si configura, per non poter spegnere la difesa. */
    public const SATURATED_MILLIS = 1000;

    /** La durata di una finestra di osservazione, in secondi; se ne osservano due. */
    public const WINDOW_SECONDS = 10;

    /** Quanti campioni servono perché la media conti qualcosa. */
    public const MIN_SAMPLES = 10;

    /** Fra quanti secondi riprovare: un minuto. */
    public const RETRY_AFTER_SECONDS = 60;

    /** Come si chiama il file che tiene la misura. */
    public const FILE = 'load.json';

    /** La dimensione massima del file della misura, in byte. */
    public const MAX_BYTES = 512;

    /** Il nome con cui il rifiuto per carico entra nel registro. */
    public const EVENT = 'load.shed';

    /** Come si chiama il file che tiene le esecuzioni in corso delle rotte costose. */
    public const SLOTS_FILE = 'load-slots.json';

    /** Il tetto di una rotta costosa è un quarto dei processi della macchina, per ogni rotta. */
    public const CONCURRENCY_SHARE = 4;

    /** Quanti secondi vive un posto occupato prima di considerarlo perso. */
    public const SLOT_LIFETIME_SECONDS = 60;

    /** La dimensione massima del file dei posti occupati, in byte. */
    public const SLOTS_MAX_BYTES = 4096;

    /** Il nome con cui il rifiuto per rotta occupata entra nel registro. */
    public const BUSY_EVENT = 'load.busy';

    /** Fin dove si scende leggendo il documento della misura. */
    private const MAX_DEPTH = 3;

    /** I byte casuali del suffisso del file temporaneo che si scrive e poi si rinomina. */
    private const TEMPORARY_SUFFIX_BYTES = 4;

    /** I byte casuali del segno che distingue un posto occupato da questa richiesta. */
    private const MARK_BYTES = 6;

    /** I permessi della cartella: il proprietario e il gruppo che esegue la leggono e la scrivono. */
    private const FOLDER_MODE = 0o770;

    /**
     * La misura letta in questa richiesta.
     *
     * @var array<string, int>|null
     */
    private ?array $observed = null;

    /**
     * Il posto occupato da questa richiesta in una rotta costosa: rotta ed etichetta, oppure null.
     *
     * @var array{0: string, 1: string}|null
     */
    private ?array $slot = null;

    /** Se la misura è già stata cercata, che è un'altra cosa dall'averla trovata. */
    private bool $read = false;

    /** Se questa richiesta è stata rifiutata qui: non conta fra le durate, per non far oscillare la media. */
    private bool $refused = false;

    /**
     * Riceve la cartella in cui tiene la misura del carico, il registro e l'ora di questa richiesta.
     *
     * @param string $folder dove vive il file della misura
     * @param int    $now    l'istante della richiesta
     */
    public function __construct(
        private readonly string $folder,
        private readonly Logger $logger,
        private readonly int $now,
    ) {
    }

    /** La finestra di un istante, ricavata dal tempo. Pura. */
    public static function windowOf(int $now): int
    {
        return intdiv(max(0, $now), self::WINDOW_SECONDS);
    }

    /**
     * La misura nuova dopo una richiesta servita; una misura troppo vecchia o futura ricomincia. Pura.
     *
     * @param array<string, int>|null $observed
     * @return array<string, int>
     */
    public static function after(?array $observed, int $window, int $millis): array
    {
        $sample = max(0, $millis);

        if ($observed === null || $observed['window'] > $window || $observed['window'] < $window - 1) {
            return [
                'window' => $window,
                'count' => 1,
                'millis' => $sample,
                'past_count' => 0,
                'past_millis' => 0,
            ];
        }

        if ($observed['window'] === $window) {
            return [
                'window' => $window,
                'count' => $observed['count'] + 1,
                'millis' => $observed['millis'] + $sample,
                'past_count' => $observed['past_count'],
                'past_millis' => $observed['past_millis'],
            ];
        }

        return [
            'window' => $window,
            'count' => 1,
            'millis' => $sample,
            'past_count' => $observed['count'],
            'past_millis' => $observed['millis'],
        ];
    }

    /**
     * Il tempo medio delle ultime richieste, oppure null se i dati non bastano.
     *
     * @param array<string, int>|null $observed
     */
    public static function averageOf(?array $observed, int $window): ?int
    {
        if ($observed === null) {
            return null;
        }

        if ($observed['window'] === $window) {
            $count = $observed['count'] + $observed['past_count'];
            $millis = $observed['millis'] + $observed['past_millis'];
        } elseif ($observed['window'] === $window - 1) {
            $count = $observed['count'];
            $millis = $observed['millis'];
        } else {
            return null;
        }

        if ($count < self::MIN_SAMPLES) {
            return null;
        }

        return intdiv($millis, $count);
    }

    /** Se un tempo medio dice che la macchina è satura; senza media si serve. Pura. */
    public static function saturated(?int $average): bool
    {
        return $average !== null && $average >= self::SATURATED_MILLIS;
    }

    /**
     * La misura scritta in un documento, oppure null; un contenuto illeggibile fa servire tutto. Pura.
     *
     * @return array<string, int>|null
     */
    public static function decode(string $body): ?array
    {
        $decoded = json_decode($body, true, self::MAX_DEPTH);

        if (!is_array($decoded)) {
            return null;
        }

        $observed = [];

        foreach (['window', 'count', 'millis', 'past_count', 'past_millis'] as $field) {
            if (
                !array_key_exists($field, $decoded)
                || !is_int($decoded[$field])
                || $decoded[$field] < 0
            ) {
                return null;
            }

            $observed[$field] = $decoded[$field];
        }

        if ($observed['count'] < 1) {
            return null;
        }

        return $observed;
    }

    /**
     * Il documento che conserva una misura. Pura.
     *
     * @param array<string, int> $observed
     */
    public static function encode(array $observed): string
    {
        return (string) json_encode([
            'window' => $observed['window'],
            'count' => $observed['count'],
            'millis' => $observed['millis'],
            'past_count' => $observed['past_count'],
            'past_millis' => $observed['past_millis'],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Se la richiesta va rifiutata adesso: solo le rotte rinviabili e le preparazioni del browser.
     *
     * @param array<string, mixed> $route
     */
    public function shed(array $route, bool $prepared = false): bool
    {
        if (!$prepared && !Routes::sheddable($route)) {
            return false;
        }

        $average = self::averageOf($this->observation(), self::windowOf($this->now));

        if (!self::saturated($average)) {
            return false;
        }

        $this->refused = true;
        $this->logger->write(
            Logger::WARNING,
            self::EVENT,
            'refused',
            ($prepared ? 'Destinazione preparata non servita: ' : 'Rotta rinviabile non servita: ')
                . 'tempo medio di ' . $average . ' millisecondi sulle ultime richieste.',
        );

        return true;
    }

    /** Registra la durata della richiesta appena servita, salvo se rifiutata qui. */
    public function record(int $millis): void
    {
        if ($this->refused) {
            return;
        }

        $next = self::after($this->stored(), self::windowOf($this->now), $millis);

        $file = $this->folder . '/' . self::FILE;
        $temporary = $file . '.' . bin2hex(random_bytes(self::TEMPORARY_SUFFIX_BYTES));

        try {
            if (!$this->ready()) {
                return;
            }

            if (file_put_contents($temporary, self::encode($next)) === false) {
                $this->note('Misura del carico non scrivibile.');

                return;
            }

            if (!rename($temporary, $file)) {
                unlink($temporary);
                $this->note('Misura del carico non sostituibile.');
            }
        } catch (Throwable $failure) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            $this->note('Scrittura della misura del carico fallita: ' . $failure->getMessage());
        }
    }

    /**
     * La misura, letta una volta sola per richiesta.
     *
     * @return array<string, int>|null
     */
    private function observation(): ?array
    {
        if (!$this->read) {
            $this->observed = $this->stored();
            $this->read = true;
        }

        return $this->observed;
    }

    /**
     * Quello che c'è scritto adesso nel file; un file assente è normale.
     *
     * @return array<string, int>|null
     */
    private function stored(): ?array
    {
        $file = $this->folder . '/' . self::FILE;

        try {
            if (!is_file($file)) {
                return null;
            }

            $size = filesize($file);
            $body = $size !== false && $size <= self::MAX_BYTES ? file_get_contents($file) : false;

            return $body === false ? null : self::decode($body);
        } catch (Throwable $failure) {
            $this->note('Misura del carico non leggibile: ' . $failure->getMessage());

            return null;
        }
    }

    /** Quante esecuzioni insieme concede una rotta costosa: mai meno di una. */
    public static function ceilingOf(int $workers): int
    {
        return max(1, intdiv(max(0, $workers), self::CONCURRENCY_SHARE));
    }

    /** Il nome con cui una rotta conta le sue esecuzioni, metodo compreso. */
    public static function slotKey(array $route): string
    {
        return (string) ($route['method'] ?? '') . ' ' . (string) ($route['path'] ?? '');
    }

    /**
     * I posti ancora occupati di una rotta; quelli malformati si scartano.
     *
     * @param mixed $slots
     * @return list<array{0: int, 1: string}>
     */
    public static function livingSlots(mixed $slots, int $now): array
    {
        if (!is_array($slots)) {
            return [];
        }

        $living = [];

        foreach ($slots as $slot) {
            if (!is_array($slot) || !isset($slot[0], $slot[1]) || !is_int($slot[0]) || !is_string($slot[1])) {
                continue;
            }

            if ($slot[0] > $now || $now - $slot[0] >= self::SLOT_LIFETIME_SECONDS) {
                continue;
            }

            $living[] = [$slot[0], $slot[1]];
        }

        return $living;
    }

    /**
     * I posti occupati senza quelli scaduti, per tutte le rotte.
     *
     * @param array<string, mixed> $slots
     * @return array<string, list<array{0: int, 1: string}>>
     */
    public static function livingOf(array $slots, int $now): array
    {
        $living = [];

        foreach ($slots as $key => $held) {
            $kept = self::livingSlots($held, $now);

            if (is_string($key) && $kept !== []) {
                $living[$key] = $kept;
            }
        }

        return $living;
    }

    /**
     * Se la richiesta può cominciare, occupando il posto nella stessa operazione sotto lucchetto.
     *
     * @param array<string, mixed> $route
     * @param int $workers i processi della macchina
     */
    public function enter(array $route, int $workers): bool
    {
        if (!Routes::costly($route)) {
            return true;
        }

        $key = self::slotKey($route);
        $ceiling = self::ceilingOf($workers);
        $mark = bin2hex(random_bytes(self::MARK_BYTES));
        $taken = null;

        $written = $this->withSlots(static function (array $slots) use ($key, $ceiling, $mark, &$taken): ?array {
            $held = $slots[$key] ?? [];

            if (count($held) >= $ceiling) {
                $taken = count($held);

                return null;
            }

            $held[] = [time(), $mark];
            $slots[$key] = $held;

            return $slots;
        });

        if ($taken !== null) {
            $this->logger->write(
                Logger::WARNING,
                self::BUSY_EVENT,
                'refused',
                'Rotta costosa già al proprio tetto: ' . $key . ' con ' . $taken . ' esecuzioni su ' . $ceiling . '.',
            );

            return false;
        }

        if ($written) {
            $this->slot = [$key, $mark];
        }

        return true;
    }

    /** Libera il posto di questa richiesta; se il processo muore, lo libera la scadenza. */
    public function leave(): void
    {
        if ($this->slot === null) {
            return;
        }

        [$key, $mark] = $this->slot;
        $this->slot = null;

        $this->withSlots(static function (array $slots) use ($key, $mark): ?array {
            $held = [];

            foreach ($slots[$key] ?? [] as $slot) {
                if ($slot[1] !== $mark) {
                    $held[] = $slot;
                }
            }

            if ($held === []) {
                unset($slots[$key]);
            } else {
                $slots[$key] = $held;
            }

            return $slots;
        });
    }

    /**
     * Legge, cambia e riscrive i posti occupati con il file chiuso a chiave, e dice se ha scritto.
     *
     * @param callable(array<string, list<array{0: int, 1: string}>>): ?array $change
     */
    private function withSlots(callable $change): bool
    {
        if (!$this->ready()) {
            return false;
        }

        $file = $this->folder . '/' . self::SLOTS_FILE;
        $handle = $this->openSlots($file);

        if ($handle === null) {
            return false;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                $this->note('Posti occupati non bloccabili: ' . $file . '.');

                return false;
            }

            $next = $change(self::livingOf($this->readSlots($handle), time()));

            if ($next === null) {
                return false;
            }

            return $this->writeSlots($handle, $next, $file);
        } catch (Throwable $failure) {
            $this->note('Lettura o scrittura dei posti occupati fallita: ' . $failure->getMessage());

            return false;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Apre il file dei posti occupati, oppure registra il guasto e restituisce null.
     *
     * @return resource|null
     */
    private function openSlots(string $file)
    {
        try {
            $handle = fopen($file, 'c+');
        } catch (Throwable $failure) {
            $this->note('Posti occupati non apribili: ' . $failure->getMessage());

            return null;
        }

        if ($handle === false) {
            $this->note('Posti occupati non apribili: ' . $file . '.');

            return null;
        }

        return $handle;
    }

    /**
     * I posti scritti nel file già chiuso a chiave, oppure nessuno.
     *
     * @param resource $handle
     * @return array<string, mixed>
     */
    private function readSlots($handle): array
    {
        $body = (string) stream_get_contents($handle, self::SLOTS_MAX_BYTES + 1);
        $read = strlen($body) > self::SLOTS_MAX_BYTES ? null : self::decodeSlots($body);

        if ($read === null) {
            $this->note('Posti occupati non leggibili o oltre la misura: il file riparte vuoto.');
            $read = [];
        }

        return $read;
    }

    /**
     * Riscrive i posti nel file già chiuso a chiave e dice se ci è riuscito.
     *
     * @param resource $handle
     * @param array<string, mixed> $next
     */
    private function writeSlots($handle, array $next, string $file): bool
    {
        $encoded = json_encode($next, JSON_THROW_ON_ERROR);

        if (!ftruncate($handle, 0) || rewind($handle) === false || fwrite($handle, $encoded) === false) {
            $this->note('Posti occupati non scrivibili: ' . $file . '.');

            return false;
        }

        fflush($handle);

        return true;
    }

    /**
     * Quello che dichiara il file dei posti, oppure null se non l'ha scritto questa classe.
     *
     * @return array<string, mixed>|null
     */
    public static function decodeSlots(string $body): ?array
    {
        if (trim($body) === '') {
            return [];
        }

        try {
            $read = json_decode($body, true, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($read) ? $read : null;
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
            $this->note('Cartella della misura del carico non creabile: ' . $this->folder . '.');

            return false;
        }

        return true;
    }

    /** Un guasto della misura va nel registro e non ferma niente. */
    private function note(string $detail): void
    {
        $this->logger->write(Logger::ERROR, self::EVENT, 'failure', $detail);
    }
}
