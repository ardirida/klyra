<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Core\Logger;
use Wf\Domain\Metric;

/**
 * I contatori giornalieri delle misure di prestazione.
 *
 * Nessuna colonna nomina una persona; la scrittura è un incremento e un suo errore non ferma la richiesta.
 */
final class Metrics
{
    /** Per quanti mesi resta un contatore: tredici, per confrontare lo stesso mese dell'anno prima. */
    public const RETENTION_MONTHS = 13;

    /** I giorni mostrati se non se ne chiedono altri. */
    public const DEFAULT_WINDOW_DAYS = 30;

    /** La finestra più lunga che la vista accetta. */
    public const MAX_WINDOW_DAYS = 400;

    /** La quota di connessioni aperte, in millesimi, oltre la quale l'uso del database non è normale. */
    public const CONNECTIONS_ALARM_PER_MILLE = 800;

    /** Riceve la connessione e il registro tecnico. */
    public function __construct(private readonly PDO $pdo, private readonly Logger $logger)
    {
    }

    /**
     * Le connessioni aperte rispetto al massimo del server, o null se il server non le dice.
     *
     * @return array{open: int, limit: int, per_mille: int}|null
     */
    public function connections(): ?array
    {
        try {
            $status = $this->pdo->prepare(
                'SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME = ?'
            );
            $status->execute(['Threads_connected']);
            $open = $status->fetchColumn();

            $variables = $this->pdo->prepare(
                'SELECT VARIABLE_VALUE FROM performance_schema.global_variables WHERE VARIABLE_NAME = ?'
            );
            $variables->execute(['max_connections']);
            $limit = $variables->fetchColumn();
        } catch (Throwable $failure) {
            $this->logger->write(
                Logger::ERROR,
                'metrics.connections',
                'failure',
                'Uso delle connessioni non misurato: ' . $failure->getMessage(),
            );

            return null;
        }

        if (!is_numeric($open) || !is_numeric($limit) || (int) $limit <= 0) {
            return null;
        }

        $open = (int) $open;
        $limit = (int) $limit;
        $share = Metric::perMille($open, $limit) ?? 0;

        if ($share >= self::CONNECTIONS_ALARM_PER_MILLE) {
            $this->logger->write(
                Logger::WARNING,
                'metrics.connections',
                'failure',
                sprintf(
                    'Connessioni al database: %d aperte sulle %d ammesse, cioè %d per mille, oltre la soglia di %d.',
                    $open,
                    $limit,
                    $share,
                    self::CONNECTIONS_ALARM_PER_MILLE,
                ),
            );
        }

        return ['open' => $open, 'limit' => $limit, 'per_mille' => $share];
    }

    /**
     * Aggiunge una misura al suo contatore.
     *
     * @param array{day: string, measure: string, route: string, revision: string, outcome: string, device: string} $key
     * @param int $hits quante misure aggiungere
     * @param int $statements quante istruzioni ha chiesto la richiesta misurata
     */
    public function add(array $key, int $millis, int $hits = 1, int $statements = 0): void
    {
        $millis = Metric::clampMillis($millis);

        try {
            $query = $this->pdo->prepare(
                'INSERT INTO wf_metrics'
                . ' (observed_on, measure, route, revision, outcome, device, band, hits, total_millis, total_statements)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS incoming'
                . ' ON DUPLICATE KEY UPDATE hits = wf_metrics.hits + incoming.hits,'
                . ' total_millis = wf_metrics.total_millis + incoming.total_millis,'
                . ' total_statements = wf_metrics.total_statements + incoming.total_statements'
            );
            $query->execute([
                $key['day'],
                $key['measure'],
                $key['route'],
                $key['revision'],
                $key['outcome'],
                $key['device'],
                Metric::band($millis),
                max(1, $hits),
                $millis,
                max(0, $statements),
            ]);
        } catch (Throwable $failure) {
            $this->logger->write(
                Logger::ERROR,
                'metrics.record',
                'failure',
                'Contatore non scritto: ' . $failure->getMessage(),
            );
        }
    }

    /**
     * I contatori di una finestra per rotta, esito e fascia, eventualmente di una sola revisione.
     *
     * @return list<array{route: string, outcome: string, band: int, hits: int, total_millis: int}>
     */
    public function window(string $measure, string $from, string $to, ?string $revision = null): array
    {
        $sql = 'SELECT route, outcome, band, SUM(hits) AS hits, SUM(total_millis) AS total_millis'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND measure = ?';
        $parameters = [$from, $to, $measure];

        if ($revision !== null) {
            $sql .= ' AND revision = ?';
            $parameters[] = $revision;
        }

        $sql .= ' GROUP BY route, outcome, band ORDER BY route, outcome, band';

        $query = $this->pdo->prepare($sql);
        $query->execute($parameters);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'route' => (string) $row['route'],
                'outcome' => (string) $row['outcome'],
                'band' => (int) $row['band'],
                'hits' => (int) $row['hits'],
                'total_millis' => (int) $row['total_millis'],
            ];
        }

        return $rows;
    }

    /**
     * I contatori del browser per fascia di dispositivo e di durata.
     *
     * @return list<array{device: string, band: int, hits: int}>
     */
    public function paints(string $from, string $to, ?string $revision = null): array
    {
        $sql = 'SELECT device, band, SUM(hits) AS hits'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND measure = ?';
        $parameters = [$from, $to, Metric::PAINT];

        if ($revision !== null) {
            $sql .= ' AND revision = ?';
            $parameters[] = $revision;
        }

        $sql .= ' GROUP BY device, band';

        $query = $this->pdo->prepare($sql);
        $query->execute($parameters);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'device' => (string) $row['device'],
                'band' => (int) $row['band'],
                'hits' => (int) $row['hits'],
            ];
        }

        return $rows;
    }

    /**
     * Quante volte i browser hanno spento gli effetti, per fascia di dispositivo.
     *
     * @return list<array{device: string, hits: int}>
     */
    public function degradations(string $from, string $to): array
    {
        $query = $this->pdo->prepare(
            'SELECT device, SUM(hits) AS hits'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND measure = ?'
            . ' GROUP BY device'
        );
        $query->execute([$from, $to, Metric::DEGRADE]);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'device' => (string) $row['device'],
                'hits' => (int) $row['hits'],
            ];
        }

        return $rows;
    }

    /**
     * Le misure di ogni giorno per rotta ed esito, senza durata né revisione.
     *
     * @return list<array{day: string, route: string, outcome: string, hits: int}>
     */
    public function daily(string $measure, string $from, string $to): array
    {
        $query = $this->pdo->prepare(
            'SELECT observed_on, route, outcome, SUM(hits) AS hits'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND measure = ?'
            . ' GROUP BY observed_on, route, outcome'
            . ' ORDER BY route, outcome, observed_on'
        );
        $query->execute([$from, $to, $measure]);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'day' => (string) $row['observed_on'],
                'route' => (string) $row['route'],
                'outcome' => (string) $row['outcome'],
                'hits' => (int) $row['hits'],
            ];
        }

        return $rows;
    }

    /**
     * Le revisioni con misure nella finestra, dalla più recente.
     *
     * @return list<array{revision: string, last_day: string, hits: int}>
     */
    public function revisions(string $from, string $to): array
    {
        $query = $this->pdo->prepare(
            'SELECT revision, MAX(observed_on) AS last_day, SUM(hits) AS hits'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND revision <> \'\''
            . ' GROUP BY revision ORDER BY last_day DESC, revision ASC'
        );
        $query->execute([$from, $to]);

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'revision' => (string) $row['revision'],
                'last_day' => (string) $row['last_day'],
                'hits' => (int) $row['hits'],
            ];
        }

        return $rows;
    }

    /** Quanti giorni della finestra hanno almeno una misura. */
    public function observedDays(string $measure, string $from, string $to, ?string $revision = null): int
    {
        $sql = 'SELECT COUNT(DISTINCT observed_on) AS days'
            . ' FROM wf_metrics'
            . ' WHERE observed_on BETWEEN ? AND ? AND measure = ?';
        $parameters = [$from, $to, $measure];

        if ($revision !== null) {
            $sql .= ' AND revision = ?';
            $parameters[] = $revision;
        }

        $query = $this->pdo->prepare($sql);
        $query->execute($parameters);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['days'];
    }

    /**
     * Quante righe hanno passato la conservazione.
     *
     * @param int $months la conservazione, in mesi
     */
    public function pending(int $months): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_metrics WHERE observed_on < CURDATE() - INTERVAL ? MONTH'
        );
        $query->execute([$months]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie i contatori oltre la conservazione; la data limite la calcola il database.
     *
     * @param int $months la conservazione, in mesi
     * @return int quante righe sono sparite
     */
    public function purge(int $months): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_metrics WHERE observed_on < CURDATE() - INTERVAL ? MONTH'
            . ' LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $months): int {
            $query->execute([$months]);

            return $query->rowCount();
        });
    }
}
