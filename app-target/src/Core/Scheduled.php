<?php
declare(strict_types=1);

namespace Wf\Core;

use Throwable;

/** Le attività periodiche, ogni quanto girano, e il lucchetto che evita due esecuzioni insieme. Ognuna è idempotente. */
final class Scheduled
{
    /** I nomi delle attività, nella forma dei nomi di evento. */
    public const SESSIONS = ScheduledTask::Sessions->value;
    public const TOKENS = ScheduledTask::Tokens->value;
    public const ATTEMPTS = ScheduledTask::Attempts->value;
    public const EVENTS = ScheduledTask::Events->value;
    public const CACHE = ScheduledTask::Cache->value;
    public const CLOSURES = ScheduledTask::Closures->value;
    public const CLOSURE_REMINDERS = ScheduledTask::ClosureReminders->value;
    public const SIGNUPS = ScheduledTask::Signups->value;
    public const ROTATION = ScheduledTask::Rotation->value;
    public const MAIL = ScheduledTask::Mail->value;
    public const MAIL_PURGE = ScheduledTask::MailPurge->value;
    public const RECONCILE = ScheduledTask::Reconcile->value;
    public const TRASH = ScheduledTask::Trash->value;
    public const METRICS = ScheduledTask::Metrics->value;
    public const VIOLATIONS = ScheduledTask::Violations->value;
    public const DEVIATIONS = ScheduledTask::Deviations->value;
    public const SIGNALS = ScheduledTask::Signals->value;
    public const SEAL = ScheduledTask::Seal->value;
    public const PROJECTIONS = ScheduledTask::Projections->value;
    public const WEALTH = ScheduledTask::Wealth->value;

    /** Attività verso i secondi che devono passare prima di rifarla: ogni ora, ogni minuto o ogni giorno. */
    public const TASKS = [
        self::MAIL => 60,
        self::PROJECTIONS => 60,
        self::SESSIONS => 3600,
        self::TOKENS => 3600,
        self::ATTEMPTS => 3600,
        self::ROTATION => 3600,
        self::SIGNALS => 3600,
        // La fotografia del patrimonio è giornaliera, ma si prende ogni ora un lotto di spazi.
        self::WEALTH => 3600,
        self::EVENTS => 86400,
        self::CACHE => 86400,
        self::CLOSURES => 86400,
        self::CLOSURE_REMINDERS => 86400,
        self::SIGNUPS => 86400,
        self::MAIL_PURGE => 86400,
        self::RECONCILE => 86400,
        self::TRASH => 86400,
        self::METRICS => 86400,
        self::VIOLATIONS => 86400,
        self::SEAL => 86400,
        self::DEVIATIONS => 86400,
    ];

    /**
     * Le attività che cancellano righe, a cui si applica la fase di sola segnalazione.
     *
     * @var list<string>
     */
    public const REMOVING = [
        self::SESSIONS,
        self::TOKENS,
        self::ATTEMPTS,
        self::EVENTS,
        self::CACHE,
        self::CLOSURES,
        self::SIGNUPS,
        self::MAIL_PURGE,
        self::TRASH,
        self::METRICS,
        self::VIOLATIONS,
    ];

    /**
     * Le attività che consegnano o riscrivono senza togliere niente.
     *
     * @var list<string>
     */
    public const DELIVERING = [self::MAIL, self::ROTATION, self::CLOSURE_REMINDERS];

    /**
     * Le attività che guardano, contano o aggiungono. Ogni attività sta in un gruppo solo.
     *
     * @var list<string>
     */
    public const WATCHING = [self::RECONCILE, self::DEVIATIONS, self::SIGNALS, self::PROJECTIONS, self::SEAL, self::WEALTH];

    /** Quante righe toglie una cancellazione per istruzione: mille. */
    public const PURGE_BATCH = 1000;

    /** Quante istruzioni una cancellazione si concede per giro. */
    public const PURGE_ROUNDS = 50;

    /**
     * Una cancellazione a lotti: ripete finché un lotto è pieno, fino al tetto dei passi, e dice quante righe ha tolto.
     *
     * @param callable(): int $round un'istruzione con LIMIT PURGE_BATCH che restituisce le righe toccate
     */
    public static function rounds(callable $round): int
    {
        $removed = 0;

        for ($step = 0; $step < self::PURGE_ROUNDS; $step++) {
            $swept = $round();
            $removed += $swept;

            if ($swept < self::PURGE_BATCH) {
                break;
            }
        }

        return $removed;
    }

    /** Gli esiti che un'esecuzione può avere. */
    public const SUCCESS = ScheduledOutcome::Success->value;
    public const FAILURE = ScheduledOutcome::Failure->value;

    /** L'esito di chi ha contato senza cancellare, nella fase di segnalazione. */
    public const COUNTED = ScheduledOutcome::Counted->value;

    /** Il nome del file che dice che un'esecuzione è in corso. */
    public const LOCK_NAME = 'schedule.lock';

    /** Dopo quanti secondi un lucchetto è abbandonato; chi è ancora vivo non lo perde. */
    public const LOCK_MAX_SECONDS = 300;

    /** Il nome con cui i guasti del lucchetto entrano nel registro. */
    public const EVENT = 'schedule.lock';

    /** Oltre il doppio dell'intervallo un'attività è in ritardo. */
    public const LATE_FACTOR = 2;

    /** I permessi della cartella: il proprietario e il gruppo che esegue la leggono e la scrivono. */
    private const FOLDER_MODE = 0o770;

    /**
     * Riceve la cartella dei lucchetti e il registro.
     *
     * @param string $folder dove vive il lucchetto
     */
    public function __construct(
        private readonly string $folder,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Le attività da eseguire adesso, nell'ordine dichiarato; una mai riuscita va sempre eseguita. Pura.
     *
     * @param array<string, int> $succeeded attività verso istante dell'ultima riuscita
     * @return list<string>
     */
    public static function due(array $succeeded, int $now): array
    {
        $names = [];

        foreach (self::TASKS as $task => $interval) {
            $last = $succeeded[$task] ?? null;

            if ($last === null || $last + $interval <= $now) {
                $names[] = $task;
            }
        }

        return $names;
    }

    /**
     * Le attività in ritardo, comprese quelle mai riuscite. Pura.
     *
     * @param array<string, int> $succeeded attività verso istante dell'ultima riuscita
     * @return list<string>
     */
    public static function late(array $succeeded, int $now): array
    {
        $names = [];

        foreach (self::TASKS as $task => $interval) {
            $last = $succeeded[$task] ?? null;

            if ($last === null || $last + $interval * self::LATE_FACTOR < $now) {
                $names[] = $task;
            }
        }

        return $names;
    }

    /**
     * Prende il lucchetto, oppure dice che è di un altro; chi non lo ottiene rinuncia subito.
     *
     * @return resource|null
     */
    public function acquire(int $now)
    {
        $file = $this->folder . '/' . self::LOCK_NAME;

        try {
            if (!$this->ready()) {
                return null;
            }

            if (is_file($file) && !$this->abandoned($file, $now)) {
                return null;
            }

            $handle = fopen($file, 'cb');

            if (!is_resource($handle)) {
                $this->note('Lucchetto delle attività non apribile.');

                return null;
            }

            if (!flock($handle, LOCK_EX | LOCK_NB) || !$this->named($handle, $file)) {
                fclose($handle);

                return null;
            }

            ftruncate($handle, 0);
            fwrite($handle, (string) $now);
            fflush($handle);

            return $handle;
        } catch (Throwable $failure) {
            $this->note('Lucchetto delle attività non ottenibile: ' . $failure->getMessage());

            return null;
        }
    }

    /**
     * Restituisce il lucchetto anche dopo un fallimento, togliendo il file solo se è ancora il nostro.
     *
     * @param resource $handle
     */
    public function release($handle): void
    {
        $file = $this->folder . '/' . self::LOCK_NAME;

        try {
            if ($this->named($handle, $file)) {
                unlink($file);
            }

            flock($handle, LOCK_UN);
            fclose($handle);
        } catch (Throwable $failure) {
            $this->note('Lucchetto delle attività non rilasciato: ' . $failure->getMessage());
        }
    }

    /**
     * Se il file aperto è ancora quello che porta il nome del lucchetto.
     *
     * @param resource $handle
     */
    private function named($handle, string $file): bool
    {
        $held = fstat($handle);
        clearstatcache(true, $file);
        $current = is_file($file) ? stat($file) : false;

        return $held !== false && $current !== false && $held['ino'] === $current['ino'] && $held['dev'] === $current['dev'];
    }

    /** Se un lucchetto è più vecchio della soglia di abbandono. */
    private function abandoned(string $file, int $now): bool
    {
        $moment = is_file($file) ? filemtime($file) : false;

        return $moment !== false && $now - $moment > self::LOCK_MAX_SECONDS;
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
            $this->note('Cartella di lavoro non creabile.');

            return false;
        }

        return true;
    }

    /** Un guasto del lucchetto entra nel registro e non ferma la richiesta. */
    private function note(string $detail): void
    {
        $this->logger->write(Logger::ERROR, self::EVENT, 'failure', $detail);
    }

    /** La cartella dei calcoli lasciati dalle pagine all'attività periodica, un file per calcolo. */
    public const DEFERRED_FOLDER = 'deferred';

    /** La forma della chiave di un calcolo in attesa, sicura come nome di file. */
    public const DEFERRED_KEY_SHAPE = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,199}$/';

    /** Quanti calcoli possono aspettare insieme. */
    public const DEFERRED_MAX = 500;

    /** Quanti ne può avere in attesa uno spazio solo, perché non tolga il posto agli altri. */
    public const DEFERRED_PER_SPACE = 10;

    /** Quanti calcoli fa un giro, sotto la soglia del lucchetto abbandonato. */
    public const DEFERRED_BATCH = 20;

    /**
     * Mette in attesa un calcolo per l'attività periodica, scrivendo prima un file provvisorio.
     *
     * @param string $key la chiave della cache, nella forma tipo.spazio.impronta
     * @param array<string, mixed> $job
     */
    public function defer(string $key, array $job): bool
    {
        if (preg_match(self::DEFERRED_KEY_SHAPE, $key) !== 1) {
            return false;
        }

        $folder = $this->folder . '/' . self::DEFERRED_FOLDER;
        $file = $folder . '/' . $key . '.json';
        $temporary = null;

        try {
            if (is_file($file)) {
                return true;
            }

            if (!is_dir($folder) && !mkdir($folder, 0770, true) && !is_dir($folder)) {
                $this->note('Cartella dei calcoli in attesa non creabile.');

                return false;
            }

            $waiting = glob($folder . '/*.json');
            $own = glob($folder . '/' . substr($key, 0, (int) strrpos($key, '.')) . '.*.json');

            if (
                $waiting === false
                || $own === false
                || count($waiting) >= self::DEFERRED_MAX
                || count($own) >= self::DEFERRED_PER_SPACE
            ) {
                return false;
            }

            $temporary = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';

            if (file_put_contents($temporary, json_encode($job, JSON_THROW_ON_ERROR)) === false) {
                return false;
            }

            return rename($temporary, $file);
        } catch (Throwable $failure) {
            if ($temporary !== null && is_file($temporary)) {
                unlink($temporary);
            }

            $this->note('Calcolo in attesa non scritto: ' . $failure->getMessage());

            return false;
        }
    }

    /**
     * I calcoli in attesa, dal più vecchio; un file illeggibile esce dalla coda.
     *
     * @return list<array{key: string, job: array<string, mixed>}>
     */
    public function deferred(int $limit): array
    {
        $found = [];

        try {
            $files = glob($this->folder . '/' . self::DEFERRED_FOLDER . '/*.json');

            if ($files === false) {
                return [];
            }

            usort($files, static fn (string $first, string $second): int => filemtime($first) <=> filemtime($second));

            foreach (array_slice($files, 0, $limit) as $file) {
                $key = basename($file, '.json');
                $job = json_decode((string) file_get_contents($file), true, 16);

                if (!is_array($job)) {
                    $this->settle($key);

                    continue;
                }

                $found[] = ['key' => $key, 'job' => $job];
            }
        } catch (Throwable $failure) {
            $this->note('Calcoli in attesa non leggibili: ' . $failure->getMessage());
        }

        return $found;
    }

    /** Toglie un calcolo dalla coda, fatto o illeggibile che sia. */
    public function settle(string $key): void
    {
        if (preg_match(self::DEFERRED_KEY_SHAPE, $key) !== 1) {
            return;
        }

        $file = $this->folder . '/' . self::DEFERRED_FOLDER . '/' . $key . '.json';

        try {
            if (is_file($file)) {
                unlink($file);
            }
        } catch (Throwable $failure) {
            $this->note('Calcolo in attesa non tolto: ' . $failure->getMessage());
        }
    }
}
