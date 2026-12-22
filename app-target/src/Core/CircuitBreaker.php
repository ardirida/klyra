<?php
declare(strict_types=1);

namespace Wf\Core;

use InvalidArgumentException;
use Throwable;

/**
 * L'interruttore che smette di chiamare una dipendenza che sbaglia, e ogni tanto la riprova.
 * Lo stato sta in un file, per macchina, e conta errori.
 */
final class CircuitBreaker
{
    /** Le sole dipendenze sorvegliate, con il nome che ciascuna porta nel registro. */
    public const DATABASE = Dependency::Database->value;
    public const DATABASE_READ = Dependency::DatabaseRead->value;
    public const EMAIL = Dependency::Email->value;
    public const CACHE = Dependency::Cache->value;
    public const SHARED = Dependency::Shared->value;
    public const NAMES = Dependency::Names->value;

    /**
     * Le chiamate che possono far aspettare; la copia di lettura ha il suo conteggio.
     *
     * @var list<string>
     */
    public const DEPENDENCIES = [self::DATABASE, self::DATABASE_READ, self::EMAIL, self::CACHE, self::SHARED, self::NAMES];

    /** Quanti errori vicini bastano a smettere di provare. */
    public const THRESHOLD = 5;

    /** Quanto lontani possono essere due errori per contare insieme. */
    public const WINDOW_SECONDS = 60;

    /** Per quanto si smette di provare prima di lasciar passare un tentativo. */
    public const OPEN_SECONDS = 30;

    /** Le tre condizioni in cui un interruttore si può trovare. */
    public const CLOSED = BreakerState::Closed->value;
    public const OPEN = BreakerState::Open->value;
    public const PROBING = BreakerState::Probing->value;

    /** Il nome con cui l'interruttore entra nel registro. */
    public const EVENT = 'dependency.breaker';

    /** Il nome del file di stato di una dipendenza, diverso da quello di una voce di cache. */
    public const PREFIX = 'breaker-';
    public const SUFFIX = '.json';

    /** La dimensione massima del file di stato, in byte. */
    public const MAX_BYTES = 512;

    /** Fin dove si scende leggendo il documento dello stato. */
    private const MAX_DEPTH = 3;

    /** I byte casuali del suffisso del file temporaneo che si scrive e poi si rinomina. */
    private const TEMPORARY_SUFFIX_BYTES = 4;

    /** I permessi della cartella: il proprietario e il gruppo che esegue la leggono e la scrivono. */
    private const FOLDER_MODE = 0o770;

    /**
     * Lo stato letto in questa richiesta, per dipendenza.
     *
     * @var array<string, array<string, int>|null>
     */
    private array $records = [];

    /**
     * Le dipendenze il cui rifiuto è già nel registro in questa richiesta.
     *
     * @var array<string, bool>
     */
    private array $announced = [];

    /**
     * Le dipendenze su cui questa richiesta fa la prova dopo l'attesa.
     *
     * @var array<string, bool>
     */
    private array $probing = [];

    /**
     * Riceve la cartella in cui ricorda i guasti, il registro e l'ora di questa richiesta.
     *
     * @param string $folder dove vivono i file di stato
     * @param int    $now    l'istante della richiesta
     */
    public function __construct(
        private readonly string $folder,
        private readonly Logger $logger,
        private readonly int $now,
    ) {
    }

    /**
     * La condizione dell'interruttore, contata dall'ultimo errore. Pura.
     *
     * @param array<string, int>|null $record
     */
    public static function verdict(?array $record, int $now): string
    {
        if ($record === null || $record['failures'] < self::THRESHOLD) {
            return self::CLOSED;
        }

        return $now - $record['moment'] < self::OPEN_SECONDS ? self::OPEN : self::PROBING;
    }

    /**
     * Lo stato dopo un errore: oltre la finestra ricomincia da uno. Pura.
     *
     * @param array<string, int>|null $record
     * @return array<string, int>
     */
    public static function after(?array $record, int $now): array
    {
        if ($record === null || $now - $record['moment'] > self::WINDOW_SECONDS) {
            return ['failures' => 1, 'moment' => $now];
        }

        return [
            'failures' => min($record['failures'] + 1, self::THRESHOLD),
            'moment' => $now,
        ];
    }

    /**
     * Il file di stato di una dipendenza, da un elenco chiuso. Pura.
     *
     * @throws InvalidArgumentException se la dipendenza non è fra quelle sorvegliate
     */
    public static function file(string $dependency): string
    {
        if (!in_array($dependency, self::DEPENDENCIES, true)) {
            throw new InvalidArgumentException('Dipendenza non sorvegliata: ' . $dependency . '.');
        }

        return self::PREFIX . $dependency . self::SUFFIX;
    }

    /**
     * Lo stato scritto in un documento, oppure null; un contenuto illeggibile lascia passare. Pura.
     *
     * @return array<string, int>|null
     */
    public static function decode(string $body): ?array
    {
        $decoded = json_decode($body, true, self::MAX_DEPTH);

        if (!is_array($decoded) || !isset($decoded['failures'], $decoded['moment'])) {
            return null;
        }

        if (!is_int($decoded['failures']) || !is_int($decoded['moment'])) {
            return null;
        }

        if ($decoded['failures'] < 1 || $decoded['failures'] > self::THRESHOLD) {
            return null;
        }

        return ['failures' => $decoded['failures'], 'moment' => $decoded['moment']];
    }

    /**
     * Il documento che conserva uno stato. Pura.
     *
     * @param array<string, int> $record
     */
    public static function encode(array $record): string
    {
        return (string) json_encode(
            ['failures' => $record['failures'], 'moment' => $record['moment']],
            JSON_UNESCAPED_UNICODE,
        );
    }

    /** Se adesso conviene non provare; finita l'attesa passa una chiamata sola, e le altre aspettano il suo esito. */
    public function broken(string $dependency): bool
    {
        if (isset($this->probing[$dependency])) {
            return false;
        }

        $record = $this->record($dependency);
        $phase = self::verdict($record, $this->now);

        if ($phase === self::PROBING && $record !== null) {
            $this->probing[$dependency] = true;
            $this->store($dependency, ['failures' => $record['failures'], 'moment' => $this->now]);

            return false;
        }

        if ($phase !== self::OPEN) {
            return false;
        }

        if (!isset($this->announced[$dependency])) {
            $this->announced[$dependency] = true;
            $this->logger->write(
                Logger::WARNING,
                self::EVENT,
                'refused',
                'Chiamata non tentata: interruttore aperto su ' . $dependency . '.',
            );
        }

        return true;
    }

    /** In quale condizione si trova adesso l'interruttore di una dipendenza. */
    public function phase(string $dependency): string
    {
        return self::verdict($this->record($dependency), $this->now);
    }

    /** Registra che la dipendenza ha sbagliato; la chiama chi ha provato, non chi ha rinunciato. */
    public function failed(string $dependency): void
    {
        $previous = $this->record($dependency);
        $next = self::after($previous, $this->now);

        $this->store($dependency, $next);
        unset($this->probing[$dependency]);

        if (
            self::verdict($previous, $this->now) === self::CLOSED
            && self::verdict($next, $this->now) === self::OPEN
        ) {
            $this->logger->write(
                Logger::ERROR,
                self::EVENT,
                'open',
                'Interruttore aperto su ' . $dependency . ' dopo ' . $next['failures'] . ' errori ravvicinati.',
            );
        }
    }

    /** Registra che la dipendenza ha risposto e azzera tutto. */
    public function succeeded(string $dependency): void
    {
        $previous = $this->record($dependency);

        if ($previous === null) {
            return;
        }

        $file = $this->folder . '/' . self::file($dependency);

        try {
            if (is_file($file) && !unlink($file)) {
                $this->note('Stato dell\'interruttore non azzerabile: ' . $dependency . '.');

                return;
            }
        } catch (Throwable $failure) {
            $this->note('Azzeramento dell\'interruttore fallito: ' . $failure->getMessage());

            return;
        }

        $this->records[$dependency] = null;
        unset($this->announced[$dependency]);
        unset($this->probing[$dependency]);

        if (self::verdict($previous, $this->now) !== self::CLOSED) {
            $this->logger->write(
                Logger::WARNING,
                self::EVENT,
                'closed',
                'Interruttore richiuso su ' . $dependency . ': la dipendenza ha risposto.',
            );
        }
    }

    /**
     * Lo stato di una dipendenza, letto una volta per richiesta.
     *
     * @return array<string, int>|null
     */
    private function record(string $dependency): ?array
    {
        if (array_key_exists($dependency, $this->records)) {
            return $this->records[$dependency];
        }

        $file = $this->folder . '/' . self::file($dependency);

        try {
            if (!is_file($file)) {
                $this->records[$dependency] = null;

                return null;
            }

            $size = filesize($file);
            $body = $size !== false && $size <= self::MAX_BYTES ? file_get_contents($file) : false;
            $this->records[$dependency] = $body === false ? null : self::decode($body);

            return $this->records[$dependency];
        } catch (Throwable $failure) {
            $this->note('Stato dell\'interruttore non leggibile: ' . $failure->getMessage());
            $this->records[$dependency] = null;

            return null;
        }
    }

    /**
     * Scrive lo stato su disco e lo tiene in memoria, anche se il disco rifiuta.
     *
     * @param array<string, int> $record
     */
    private function store(string $dependency, array $record): void
    {
        $this->records[$dependency] = $record;

        $file = $this->folder . '/' . self::file($dependency);
        $temporary = $file . '.' . bin2hex(random_bytes(self::TEMPORARY_SUFFIX_BYTES));

        try {
            if (!$this->ready()) {
                return;
            }

            if (file_put_contents($temporary, self::encode($record)) === false) {
                $this->note('Stato dell\'interruttore non scrivibile: ' . $dependency . '.');

                return;
            }

            if (!rename($temporary, $file)) {
                unlink($temporary);
                $this->note('Stato dell\'interruttore non sostituibile: ' . $dependency . '.');
            }
        } catch (Throwable $failure) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            $this->note('Scrittura dell\'interruttore fallita: ' . $failure->getMessage());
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
            $this->note('Cartella dell\'interruttore non creabile: ' . $this->folder . '.');

            return false;
        }

        return true;
    }

    /** Un guasto dell'interruttore va nel registro e la chiamata prosegue. */
    private function note(string $detail): void
    {
        $this->logger->write(Logger::ERROR, self::EVENT, 'failure', $detail);
    }
}
