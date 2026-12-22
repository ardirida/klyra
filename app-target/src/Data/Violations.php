<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Core\Logger;

/**
 * I contatori giornalieri delle violazioni della politica dei contenuti.
 *
 * Nessuna colonna nomina una persona; se la raccolta fallisce la richiesta va bene lo stesso.
 */
final class Violations
{
    /** Per quanti giorni si conserva un contatore. */
    public const RETENTION_DAYS = 90;

    /** Quanti giorni mostra la pagina. */
    public const WINDOW_DAYS = 30;

    /** I rilievi in un giorno oltre i quali scatta l'allarme. */
    public const SPIKE_THRESHOLD = 100;

    /** Scrive un allarme se ieri ha superato la soglia. */
    public function watch(): void
    {
        $query = $this->pdo->prepare(
            'SELECT COALESCE(SUM(hits), 0) AS total FROM wf_violations'
            . ' WHERE observed_on = CURDATE() - INTERVAL 1 DAY'
        );
        $query->execute();
        $row = $query->fetch();
        $total = $row === false ? 0 : (int) $row['total'];

        if ($total < self::SPIKE_THRESHOLD) {
            return;
        }

        $this->logger->write(
            Logger::WARNING,
            'violations.spike',
            'exceeded',
            'Violazioni CSP oltre la soglia il giorno precedente: ' . $total
                . ' su una soglia di ' . self::SPIKE_THRESHOLD . '.',
        );
    }

    /** Riceve la connessione e il registro tecnico. */
    public function __construct(private readonly PDO $pdo, private readonly Logger $logger)
    {
    }

    /**
     * Aggiunge un rilievo al suo contatore.
     *
     * @param string $day il giorno, nella forma della colonna
     */
    public function add(string $day, string $directive, string $source, string $route): void
    {
        try {
            $query = $this->pdo->prepare(
                'INSERT INTO wf_violations (observed_on, directive, source, route, hits)'
                . ' VALUES (?, ?, ?, ?, 1)'
                . ' ON DUPLICATE KEY UPDATE hits = hits + 1'
            );
            $query->execute([$day, $directive, $source, $route]);
        } catch (Throwable $failure) {
            $this->logger->write(
                Logger::ERROR,
                'violations.count',
                'failure',
                'Rilievo non contato: ' . $failure->getMessage(),
            );
        }
    }

    /**
     * Le violazioni per direttiva nella finestra, dalla più frequente.
     *
     * @return list<array{directive: string, source: string, hits: int, days: int}>
     */
    public function window(int $days): array
    {
        $query = $this->pdo->prepare(
            'SELECT directive, source, SUM(hits) AS hits, COUNT(DISTINCT observed_on) AS days'
            . ' FROM wf_violations'
            . ' WHERE observed_on > CURDATE() - INTERVAL ? DAY'
            . ' GROUP BY directive, source'
            . ' ORDER BY hits DESC, directive ASC, source ASC'
        );
        $query->execute([$days]);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'directive' => (string) $row['directive'],
                'source' => (string) $row['source'],
                'hits' => (int) $row['hits'],
                'days' => (int) $row['days'],
            ];
        }

        return $rows;
    }

    /** Quanti contatori la pulizia toglierebbe adesso. */
    public function pending(int $days): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_violations WHERE observed_on <= CURDATE() - INTERVAL ? DAY'
        );
        $query->execute([$days]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie i contatori oltre la conservazione; la data limite la calcola il database.
     *
     * @return int quante righe sono sparite
     */
    public function purge(int $days): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_violations WHERE observed_on <= CURDATE() - INTERVAL ? DAY'
            . ' LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $days): int {
            $query->execute([$days]);

            return $query->rowCount();
        });
    }
}
