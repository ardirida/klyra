<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Permissions;

/**
 * Le fotografie quotidiane del patrimonio di uno spazio, per le variazioni e l'andamento del quadro.
 *
 * Le scrive l'attività periodica; si confrontano solo fotografie nella stessa valuta.
 */
final class WealthHistory extends WorkspaceRepository
{
    /** Quanti giorni si leggono al massimo per la linea dell'andamento. */
    public const TREND_DAYS = 400;

    /**
     * Scrive o riscrive la fotografia di un giorno.
     *
     * @param array{total: int, available: int, net: int, essential: int, needs: int} $snapshot
     */
    public function record(string $day, string $currency, array $snapshot): void
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        $this->sweep(
            'INSERT INTO wf_wealth_history_own (workspace_id, recorded_on, currency, total_cents, available_cents,'
            . ' net_cents, essential_cents, needs_cents) VALUES (:owner, :day, :currency, :total, :available, :net, :essential, :needs) AS incoming'
            . ' ON DUPLICATE KEY UPDATE currency = incoming.currency, total_cents = incoming.total_cents,'
            . ' available_cents = incoming.available_cents, net_cents = incoming.net_cents,'
            . ' essential_cents = incoming.essential_cents, needs_cents = incoming.needs_cents, recorded_at = CURRENT_TIMESTAMP',
            [
                'day' => $day,
                'currency' => $currency,
                'total' => $snapshot['total'],
                'available' => $snapshot['available'],
                'net' => $snapshot['net'],
                'essential' => $snapshot['essential'],
                'needs' => $snapshot['needs'],
            ],
        );
    }

    /**
     * L'ultima fotografia entro un giorno nella valuta data; con il giorno a null, la prima conservata.
     *
     * @return array{day: string, total: int, available: int, net: int, essential: int, needs: ?int}|null
     */
    public function at(?string $day, string $currency): ?array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $row = $day === null
            ? $this->first(
                'SELECT recorded_on, total_cents, available_cents, net_cents, essential_cents, needs_cents FROM wf_wealth_history_own'
                . ' WHERE workspace_id = :owner AND currency = :currency ORDER BY recorded_on ASC LIMIT 1',
                ['currency' => $currency],
            )
            : $this->first(
                'SELECT recorded_on, total_cents, available_cents, net_cents, essential_cents, needs_cents FROM wf_wealth_history_own'
                . ' WHERE workspace_id = :owner AND currency = :currency AND recorded_on <= :day'
                . ' ORDER BY recorded_on DESC LIMIT 1',
                ['currency' => $currency, 'day' => $day],
            );

        return $row === null ? null : self::shaped($row);
    }

    /**
     * Le fotografie degli ultimi giorni, dalla più vecchia.
     *
     * @return list<array{day: string, total: int, available: int, net: int, essential: int, needs: ?int}>
     */
    public function recent(string $from, string $currency): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT recorded_on, total_cents, available_cents, net_cents, essential_cents, needs_cents FROM wf_wealth_history_own'
            . ' WHERE workspace_id = :owner AND currency = :currency AND recorded_on >= :from'
            . ' ORDER BY recorded_on ASC LIMIT :limit',
            ['currency' => $currency, 'from' => $from, 'limit' => self::TREND_DAYS],
        );

        return array_map(self::shaped(...), $rows);
    }

    /**
     * Gli spazi senza la fotografia di un giorno, con chi li possiede; la vista non mostra importi.
     *
     * @return list<array{workspace: int, holder: int}>
     */
    public static function missing(PDO $pdo, string $day, int $limit): array
    {
        $query = $pdo->prepare(
            'SELECT w.id AS workspace, MIN(m.user_id) AS holder FROM wf_workspaces w'
            . ' JOIN wf_memberships m ON m.workspace_id = w.id AND m.role = ?'
            . ' WHERE NOT EXISTS (SELECT 1 FROM wf_wealth_history_days d WHERE d.workspace_id = w.id AND d.recorded_on = ?)'
            . ' GROUP BY w.id ORDER BY w.id LIMIT ?',
        );
        $query->bindValue(1, Permissions::OWNER);
        $query->bindValue(2, $day);
        $query->bindValue(3, max(1, $limit), PDO::PARAM_INT);
        $query->execute();

        $spaces = [];

        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row) && is_numeric($row['workspace'] ?? null) && is_numeric($row['holder'] ?? null)) {
                $spaces[] = ['workspace' => (int) $row['workspace'], 'holder' => (int) $row['holder']];
            }
        }

        return $spaces;
    }

    /**
     * Una fotografia del patrimonio con i nomi e i tipi che usa il resto del codice.
     *
     * @param array<string, mixed> $row
     * @return array{day: string, total: int, available: int, net: int, essential: int, needs: ?int}
     */
    private static function shaped(array $row): array
    {
        return [
            'day' => (string) $row['recorded_on'],
            'total' => (int) $row['total_cents'],
            'available' => (int) $row['available_cents'],
            'net' => (int) $row['net_cents'],
            'essential' => (int) $row['essential_cents'],
            'needs' => $row['needs_cents'] === null ? null : (int) $row['needs_cents'],
        ];
    }
}
