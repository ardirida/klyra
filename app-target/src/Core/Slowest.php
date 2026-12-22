<?php
declare(strict_types=1);

namespace Wf\Core;

use Throwable;

/** La richiesta più lenta di oggi con le sue fasi, senza niente di chi l'ha chiesta. */
final class Slowest
{
    /** Il nome del file, accanto alla misura del carico. */
    public const FILE = 'slowest.json';

    /** Il nome con cui un guasto di questa memoria entra nel registro. */
    public const EVENT = 'trace.slowest';

    /** La dimensione oltre la quale il file non è una voce ma un corpo estraneo, in byte. */
    public const MAX_BYTES = 4096;

    /** Quante fasi al più una voce conserva: il ciclo di vita ne ha otto, e una decina è un margine. */
    public const MAX_PHASES = 12;

    /** I byte casuali del suffisso del file temporaneo che si scrive e poi si rinomina. */
    private const TEMPORARY_SUFFIX_BYTES = 4;

    /** I permessi della cartella: il proprietario e il gruppo che esegue la leggono e la scrivono. */
    private const FOLDER_MODE = 0o770;

    /**
     * Riceve la cartella in cui ricorda la richiesta più lenta, il registro e l'ora.
     *
     * @param string $folder dove vive il file
     * @param int    $now    l'istante della richiesta
     */
    public function __construct(
        private readonly string $folder,
        private readonly Logger $logger,
        private readonly int $now,
    ) {
    }

    /**
     * La voce che descrive una richiesta appena servita. Pura.
     *
     * @param array{method: string, route: string, status: int, correlation: string} $request
     * @param array{totalMillis: float, budgetMillis: ?int, queryMillis: float, statements: int} $cost
     * @param array<string, float> $phases fase verso millisecondi
     * @return array<string, mixed>
     */
    public static function record(int $now, array $request, array $cost, array $phases): array
    {
        $kept = [];

        foreach (array_slice($phases, 0, self::MAX_PHASES, true) as $name => $millis) {
            $kept[(string) $name] = round((float) $millis, 1);
        }

        return [
            'day' => gmdate('Y-m-d', $now),
            'time' => gmdate('H:i', $now),
            'method' => $request['method'],
            'route' => $request['route'],
            'status' => $request['status'],
            'total_millis' => round($cost['totalMillis'], 1),
            'budget_millis' => $cost['budgetMillis'],
            'query_millis' => round($cost['queryMillis'], 1),
            'statements' => $cost['statements'],
            'phases' => $kept,
            'correlation' => $request['correlation'],
        ];
    }

    /**
     * Quale delle due voci resta: quella di oggi, poi la più lenta, a parità la conservata. Pura.
     *
     * @param array<string, mixed>|null $stored
     * @param array<string, mixed>      $candidate
     * @return array<string, mixed>
     */
    public static function keep(?array $stored, array $candidate): array
    {
        if ($stored === null || ($stored['day'] ?? null) !== $candidate['day']) {
            return $candidate;
        }

        return (float) $candidate['total_millis'] > (float) ($stored['total_millis'] ?? 0.0) ? $candidate : $stored;
    }

    /**
     * Confronta la richiesta appena servita con quella conservata e scrive solo se resta lei.
     *
     * @param array<string, mixed> $candidate
     */
    public function consider(array $candidate): void
    {
        $stored = $this->read();
        $next = self::keep($stored, $candidate);

        if ($next === $stored) {
            return;
        }

        $file = $this->folder . '/' . self::FILE;
        $temporary = $file . '.' . bin2hex(random_bytes(self::TEMPORARY_SUFFIX_BYTES));

        try {
            if (!$this->ready()) {
                return;
            }

            $encoded = json_encode($next, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($encoded === false || file_put_contents($temporary, $encoded) === false) {
                $this->note('Memoria della richiesta più lenta non scrivibile.');

                return;
            }

            if (!rename($temporary, $file)) {
                unlink($temporary);
                $this->note('Memoria della richiesta più lenta non sostituibile.');
            }
        } catch (Throwable $failure) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            $this->note('Scrittura della memoria della richiesta più lenta fallita: ' . $failure->getMessage());
        }
    }

    /** Quanti livelli può annidarsi la voce conservata. */
    private const MAX_DEPTH = 3;

    /**
     * La voce conservata, oppure null se manca, non si legge o è di un altro giorno.
     *
     * @return array<string, mixed>|null
     */
    public function read(): ?array
    {
        $file = $this->folder . '/' . self::FILE;

        try {
            if (!is_file($file)) {
                return null;
            }

            $size = filesize($file);
            $body = $size !== false && $size <= self::MAX_BYTES ? file_get_contents($file) : false;

            if ($body === false) {
                return null;
            }

            $decoded = json_decode($body, true, self::MAX_DEPTH);

            if (!is_array($decoded) || !isset($decoded['day'], $decoded['route'], $decoded['total_millis'], $decoded['phases'])) {
                return null;
            }

            return $decoded['day'] === gmdate('Y-m-d', $this->now) ? $decoded : null;
        } catch (Throwable $failure) {
            $this->note('Memoria della richiesta più lenta non leggibile: ' . $failure->getMessage());

            return null;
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
            $this->note('Cartella della memoria della richiesta più lenta non creabile: ' . $this->folder . '.');

            return false;
        }

        return true;
    }

    /** Un guasto di questa memoria entra nel registro e non ferma niente. */
    private function note(string $detail): void
    {
        $this->logger->write(Logger::ERROR, self::EVENT, 'failure', $detail);
    }
}
