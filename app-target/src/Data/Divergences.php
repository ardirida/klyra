<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Session;

/**
 * Conta i disaccordi interni dei dati e ne scrive il verbale.
 *
 * Lavora su tutta l'installazione; non corregge mai le righe di dominio.
 */
final class Divergences
{
    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * I movimenti legati al conto di un altro proprietario.
     *
     * @return array{divergences: int, owners: ?int}
     */
    public function foreignAccounts(): array
    {
        return $this->counted(
            'SELECT COUNT(*) AS divergences, COUNT(DISTINCT r.workspace_id) AS owners'
            . ' FROM wf_recurring_all r'
            . ' JOIN wf_accounts_all a ON a.id = r.account_id'
            . ' WHERE a.workspace_id <> r.workspace_id',
        );
    }

    /**
     * I movimenti con l'importo diverso dall'ultimo dello storico (la riga con la chiave più alta).
     *
     * @return array{divergences: int, owners: ?int}
     */
    public function amountHistory(): array
    {
        return $this->counted(
            'SELECT COUNT(*) AS divergences, COUNT(DISTINCT r.workspace_id) AS owners'
            . ' FROM wf_recurring_all r'
            . ' JOIN (SELECT recurring_id, MAX(id) AS last_id FROM wf_amount_history_all GROUP BY recurring_id) latest'
            . ' ON latest.recurring_id = r.id'
            . ' JOIN wf_amount_history_all h ON h.id = latest.last_id'
            . ' WHERE h.amount_cents <> r.amount_cents',
        );
    }

    /** Le righe di dettaglio lette al massimo per un disaccordo. */
    public const DETAIL_ROWS = 50;

    /**
     * Gli stessi movimenti, uno per riga, con i due importi, in ordine di identificativo.
     *
     * @return list<array{recurring: int, workspace: int, current: int, recorded: int}>
     */
    public function amountHistoryRows(int $limit = self::DETAIL_ROWS): array
    {
        $query = $this->pdo->prepare(
            'SELECT r.id AS recurring, r.workspace_id AS workspace,'
            . ' r.amount_cents AS current_cents, h.amount_cents AS recorded_cents'
            . ' FROM wf_recurring_all r'
            . ' JOIN (SELECT recurring_id, MAX(id) AS last_id FROM wf_amount_history_all GROUP BY recurring_id) latest'
            . ' ON latest.recurring_id = r.id'
            . ' JOIN wf_amount_history_all h ON h.id = latest.last_id'
            . ' WHERE h.amount_cents <> r.amount_cents'
            . ' ORDER BY r.id LIMIT :limit'
        );
        $query->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $query->execute();

        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[] = [
                'recurring' => (int) $row['recurring'],
                'workspace' => (int) $row['workspace'],
                'current' => (int) $row['current_cents'],
                'recorded' => (int) $row['recorded_cents'],
            ];
        }

        return $rows;
    }

    /**
     * Le sessioni oltre la scadenza assoluta che la pulizia doveva già togliere.
     *
     * @param int $before l'istante oltre il quale una scadenza è troppo vecchia
     * @return array{divergences: int, owners: ?int}
     */
    public function expiredSessions(int $before): array
    {
        return $this->counted(
            'SELECT COUNT(*) AS divergences, COUNT(DISTINCT user_id) AS owners'
            . ' FROM wf_sessions WHERE expires_at < :before',
            ['before' => Session::stamp($before)],
        );
    }

    /**
     * Scrive il conteggio di un controllo, sovrascrivendo il precedente.
     *
     * @param int $now l'istante del giro
     */
    public function record(string $check, int $divergences, ?int $owners, int $now): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_reconciliation (check_name, divergences, owners, checked_at)'
            . ' VALUES (:check, :divergences, :owners, :checked)'
            . ' ON DUPLICATE KEY UPDATE divergences = :again, owners = :people, checked_at = :moment'
        );
        $moment = Session::stamp($now);
        $query->execute([
            'check' => $check,
            'divergences' => $divergences,
            'owners' => $owners,
            'checked' => $moment,
            'again' => $divergences,
            'people' => $owners,
            'moment' => $moment,
        ]);
    }

    /**
     * L'ultimo conteggio di ogni controllo; quelli mai eseguiti non compaiono.
     *
     * @return array<string, array{divergences: int, owners: ?int, checked: int}>
     */
    public function report(): array
    {
        $query = $this->pdo->query(
            'SELECT check_name, divergences, owners, checked_at FROM wf_reconciliation'
        );

        $rows = [];

        foreach ($query === false ? [] : $query->fetchAll() as $row) {
            $rows[(string) $row['check_name']] = [
                'divergences' => (int) $row['divergences'],
                'owners' => $row['owners'] === null ? null : (int) $row['owners'],
                'checked' => Session::moment((string) $row['checked_at']),
            ];
        }

        return $rows;
    }

    /**
     * Esegue un conteggio e ne legge i due numeri; senza risposta i proprietari restano null.
     *
     * @param array<string, string> $parameters
     * @return array{divergences: int, owners: ?int}
     */
    private function counted(string $statement, array $parameters = []): array
    {
        $query = $this->pdo->prepare($statement);
        $query->execute($parameters);
        $row = $query->fetch();

        if ($row === false) {
            return ['divergences' => 0, 'owners' => null];
        }

        return [
            'divergences' => (int) $row['divergences'],
            'owners' => $row['owners'] === null ? null : (int) $row['owners'],
        ];
    }
}
