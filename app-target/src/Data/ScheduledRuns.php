<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Session;

/**
 * L'ultimo esito di ogni attività periodica: inizio, fine, durata, righe ed esito.
 *
 * Serve a capire quali attività sono scadute e se qualcuna ha smesso di girare.
 */
final class ScheduledRuns
{
    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * L'ultima riuscita di ogni attività; quelle mai riuscite non compaiono.
     *
     * @return array<string, int> attività verso istante
     */
    public function succeeded(): array
    {
        $query = $this->pdo->query(
            'SELECT task, succeeded_at FROM wf_scheduled_runs WHERE succeeded_at IS NOT NULL'
        );

        $moments = [];

        foreach ($query === false ? [] : $query->fetchAll() as $row) {
            $moments[(string) $row['task']] = Session::moment((string) $row['succeeded_at']);
        }

        return $moments;
    }

    /**
     * L'ultimo giro di ogni attività periodica: quando, quanto è durato e com'è andato.
     *
     * @return array<string, array{started: int, finished: ?int, duration: ?int, volume: ?int, outcome: ?string, succeeded: ?int}>
     */
    public function all(): array
    {
        $query = $this->pdo->query(
            'SELECT task, started_at, finished_at, duration_ms, volume, outcome, succeeded_at'
            . ' FROM wf_scheduled_runs ORDER BY task'
        );

        $runs = [];

        foreach ($query === false ? [] : $query->fetchAll() as $row) {
            $runs[(string) $row['task']] = [
                'started' => Session::moment((string) $row['started_at']),
                'finished' => $row['finished_at'] === null ? null : Session::moment((string) $row['finished_at']),
                'duration' => $row['duration_ms'] === null ? null : (int) $row['duration_ms'],
                'volume' => $row['volume'] === null ? null : (int) $row['volume'],
                'outcome' => $row['outcome'] === null ? null : (string) $row['outcome'],
                'succeeded' => $row['succeeded_at'] === null ? null : Session::moment((string) $row['succeeded_at']),
            ];
        }

        return $runs;
    }

    /** Segna l'inizio di un'attività e azzera la fine, per riconoscere quella interrotta. */
    public function began(string $task, int $now): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_scheduled_runs (task, started_at, finished_at, duration_ms, volume, outcome)'
            . ' VALUES (:task, :started, NULL, NULL, NULL, NULL)'
            . ' ON DUPLICATE KEY UPDATE started_at = :again, finished_at = NULL,'
            . ' duration_ms = NULL, volume = NULL, outcome = NULL'
        );
        $moment = Session::stamp($now);
        $query->execute(['task' => $task, 'started' => $moment, 'again' => $moment]);
    }

    /**
     * Segna la fine di un'attività; l'ultima riuscita avanza solo se non è fallita.
     *
     * @param array{durationMs: int, volume: int, outcome: string, succeeded: bool} $result
     */
    public function ended(string $task, int $now, array $result): void
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_scheduled_runs SET finished_at = :finished, duration_ms = :duration,'
            . ' volume = :volume, outcome = :outcome,'
            . ' succeeded_at = CASE WHEN :moved = 1 THEN :succeeded ELSE succeeded_at END'
            . ' WHERE task = :task'
        );
        $query->execute([
            'finished' => Session::stamp($now),
            'duration' => $result['durationMs'],
            'volume' => $result['volume'],
            'outcome' => $result['outcome'],
            'moved' => $result['succeeded'] ? 1 : 0,
            'succeeded' => Session::stamp($now),
            'task' => $task,
        ]);
    }
}
