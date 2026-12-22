<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Core\NotFoundError;
use Wf\Domain\Quota;
use Wf\Security\Permissions;
use Wf\Security\Session;

/**
 * Le righe cancellate e non ancora sparite.
 *
 * Cancellare scrive una data sulla riga, che sparisce dal resto e resta qui finché dura la finestra.
 * I conti non ci finiscono: si archiviano.
 */
final class Trash extends WorkspaceRepository
{
    /** I tipi di riga del cestino, con il loro nome nel registro. */
    public const RECURRING = TrashKind::Recurring->value;
    public const GOAL = TrashKind::Goal->value;
    public const SCENARIO = TrashKind::Scenario->value;
    public const LOAN = TrashKind::Loan->value;

    /** @var list<string> */
    public const KINDS = [self::RECURRING, self::GOAL, self::SCENARIO, self::LOAN];

    /** Per quanti giorni una riga cancellata si può recuperare. */
    public const RETENTION_DAYS = 30;

    /** La finestra in secondi. */
    public const RETENTION_SECONDS = self::RETENTION_DAYS * 86400;

    /** I secondi di un giorno. */
    public const DAY_SECONDS = 86400;

    /** Quante righe mostra al massimo l'elenco, che non si pagina. */
    public const PAGE = 200;

    /**
     * Le righe del cestino, dalla più recente, con una sola istruzione per i quattro tipi.
     *
     * @return list<array{kind: string, item: string, name: string, deleted: string}>
     */
    public function items(): array
    {
        $this->permit(Permissions::RECURRING_READ);
        $this->permit(Permissions::GOALS_READ);
        $this->permit(Permissions::SCENARIOS_READ);
        $this->permit(Permissions::LOANS_READ);

        $rows = $this->many(
            'SELECT kind, item, name, deleted FROM ('
            . ' SELECT \'' . self::RECURRING . '\' AS kind, public_id AS item, name, deleted_at AS deleted'
            . ' FROM wf_recurring_own WHERE workspace_id = :owner AND deleted_at IS NOT NULL'
            . ' UNION ALL SELECT \'' . self::GOAL . '\', public_id, name, deleted_at'
            . ' FROM wf_goals_own WHERE workspace_id = :goalOwner AND deleted_at IS NOT NULL'
            . ' UNION ALL SELECT \'' . self::SCENARIO . '\', public_id, name, deleted_at'
            . ' FROM wf_scenarios_own WHERE workspace_id = :scenarioOwner AND deleted_at IS NOT NULL'
            . ' UNION ALL SELECT \'' . self::LOAN . '\', public_id, name, deleted_at'
            . ' FROM wf_loans_own WHERE workspace_id = :loanOwner AND deleted_at IS NOT NULL'
            . ') AS removed ORDER BY deleted DESC, name ASC LIMIT ' . self::PAGE,
            [
                'goalOwner' => $this->ownerId(),
                'scenarioOwner' => $this->ownerId(),
                'loanOwner' => $this->ownerId(),
            ],
        );

        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'kind' => (string) $row['kind'],
                'item' => (string) $row['item'],
                'name' => (string) $row['name'],
                'deleted' => (string) $row['deleted'],
            ];
        }

        return $items;
    }

    /** Quante righe del cestino restano fuori dall'elenco. */
    public function beyond(): int
    {
        $this->permit(Permissions::RECURRING_READ);
        $this->permit(Permissions::GOALS_READ);
        $this->permit(Permissions::SCENARIOS_READ);
        $this->permit(Permissions::LOANS_READ);

        $row = $this->first(
            'SELECT ('
            . ' (SELECT COUNT(*) FROM wf_recurring_own WHERE workspace_id = :owner AND deleted_at IS NOT NULL)'
            . ' + (SELECT COUNT(*) FROM wf_goals_own WHERE workspace_id = :goalOwner AND deleted_at IS NOT NULL)'
            . ' + (SELECT COUNT(*) FROM wf_scenarios_own WHERE workspace_id = :scenarioOwner AND deleted_at IS NOT NULL)'
            . ' + (SELECT COUNT(*) FROM wf_loans_own WHERE workspace_id = :loanOwner AND deleted_at IS NOT NULL)'
            . ') AS total',
            [
                'goalOwner' => $this->ownerId(),
                'scenarioOwner' => $this->ownerId(),
                'loanOwner' => $this->ownerId(),
            ],
        );

        $total = $row === null ? 0 : (int) $row['total'];

        return max(0, $total - self::PAGE);
    }

    /**
     * Riporta fuori una riga dal cestino.
     *
     * @return int il numero della riga, per il registro
     * @throws NotFoundError se la riga non è nel cestino di chi chiede
     * @throws \Wf\Core\ConflictError se la riga urta un vincolo di unicità
     */
    public function restore(string $kind, string $item): int
    {
        $this->permit(self::writePermission($kind));

        $row = $this->first(self::locating($kind), ['item' => $item]);

        if ($row === null) {
            throw new NotFoundError('Riga assente dal cestino, o di un altro proprietario.');
        }

        $this->change(self::restoring($kind), ['item' => $item]);

        return (int) $row['id'];
    }

    /** Quando una riga è finita nel cestino, letto dal database, o null se il cestino non la conosce. */
    public function deletedAt(string $kind, string $item): ?int
    {
        if (!self::known($kind)) {
            return null;
        }

        $this->permit(self::readPermission($kind));

        $row = $this->first(self::stamping($kind), ['item' => $item]);

        if ($row === null) {
            return null;
        }

        return Session::moment((string) $row['deleted_at']);
    }

    /** Quante righe vive di un tipo contano per il limite: quelle nel cestino no. */
    public function live(string $kind): int
    {
        $this->permit(self::readPermission($kind));

        $row = $this->first(self::counting($kind));

        return $row === null ? 0 : (int) $row['total'];
    }

    /** Quante righe di un tipo una persona può tenere. Pura. */
    public static function limitOf(string $kind): int
    {
        return match ($kind) {
            self::RECURRING => Quota::RECURRING,
            self::GOAL => Quota::GOALS,
            self::SCENARIO => Quota::SCENARIOS,
            self::LOAN => Quota::LOANS,
            default => 0,
        };
    }

    /** Se la parola nomina un tipo del cestino. Pura. */
    public static function known(string $kind): bool
    {
        return in_array($kind, self::KINDS, true);
    }

    /** Quando una riga cancellata sparisce per sempre. Pura. */
    public static function removalAt(int $deletedAt): int
    {
        return $deletedAt + self::RETENTION_SECONDS;
    }

    /** I giorni interi che restano, arrotondati per difetto, mai sotto zero. Pura. */
    public static function remaining(int $deletedAt, int $now): int
    {
        $left = self::removalAt($deletedAt) - $now;

        return $left <= 0 ? 0 : intdiv($left, self::DAY_SECONDS);
    }

    /**
     * Toglie per sempre le righe con la finestra scaduta, uno spazio per volta e in una transazione, e dice quante.
     *
     * @return int quante righe sono sparite
     */
    public static function purgeDue(PDO&WorkspaceAware $pdo, int $now): int
    {
        $before = Session::stamp($now - self::RETENTION_SECONDS);
        $release = $pdo->prepare(self::releasing());
        $removals = [];
        $removed = 0;

        foreach (self::KINDS as $kind) {
            $removals[$kind] = $pdo->prepare(self::removing($kind));
        }

        foreach (self::spaces($pdo) as $space) {
            $pdo->useWorkspace($space);
            $opened = !$pdo->inTransaction();

            if ($opened) {
                $pdo->beginTransaction();
            }

            try {
                $release->execute([$space, $before]);

                foreach ($removals as $removal) {
                    $removal->execute([$space, $before]);
                    $removed += $removal->rowCount();
                }

                if ($opened) {
                    $pdo->commit();
                }
            } catch (Throwable $failure) {
                if ($opened && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $failure;
            }
        }

        return $removed;
    }

    /**
     * Quante righe la pulizia toglierebbe adesso, con lo stesso giro.
     *
     * @return int quante righe hanno finito la finestra
     */
    public static function pendingDue(PDO&WorkspaceAware $pdo, int $now): int
    {
        $before = Session::stamp($now - self::RETENTION_SECONDS);
        $counts = [];
        $total = 0;

        foreach (self::KINDS as $kind) {
            $counts[$kind] = $pdo->prepare(self::countingDue($kind));
        }

        foreach (self::spaces($pdo) as $space) {
            $pdo->useWorkspace($space);

            foreach ($counts as $count) {
                $count->execute([$space, $before]);
                $row = $count->fetch();
                $total += is_array($row) ? (int) $row['total'] : 0;
                $count->closeCursor();
            }
        }

        return $total;
    }

    /**
     * Gli spazi esistenti, dal primo.
     *
     * @return list<int>
     */
    private static function spaces(PDO $pdo): array
    {
        $query = $pdo->query('SELECT id FROM wf_workspaces ORDER BY id');

        return $query === false ? [] : array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Il permesso per contare le righe vive di un tipo: è lo stesso della lettura. */
    private static function readPermission(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => Permissions::RECURRING_READ,
            self::GOAL => Permissions::GOALS_READ,
            self::SCENARIO => Permissions::SCENARIOS_READ,
            default => Permissions::LOANS_READ,
        };
    }

    /** Il permesso per riportare fuori una riga di quel tipo. */
    private static function writePermission(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => Permissions::RECURRING_WRITE,
            self::GOAL => Permissions::GOALS_WRITE,
            self::SCENARIO => Permissions::SCENARIOS_WRITE,
            default => Permissions::LOANS_WRITE,
        };
    }

    /** L'istruzione che riporta fuori una riga, per tipo. Pura. */
    public static function restoring(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'UPDATE wf_recurring_own SET deleted_at = NULL, version = version + 1'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL',
            self::GOAL => 'UPDATE wf_goals_own SET deleted_at = NULL, version = version + 1'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL',
            self::SCENARIO => 'UPDATE wf_scenarios_own SET deleted_at = NULL, version = version + 1'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL',
            default => 'UPDATE wf_loans_own SET deleted_at = NULL, version = version + 1'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL',
        };
    }

    /** L'istruzione che legge quando una riga è finita nel cestino, per tipo. */
    public static function stamping(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'SELECT deleted_at FROM wf_recurring_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            self::GOAL => 'SELECT deleted_at FROM wf_goals_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            self::SCENARIO => 'SELECT deleted_at FROM wf_scenarios_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            default => 'SELECT deleted_at FROM wf_loans_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
        };
    }

    /** L'istruzione che trova nel cestino una riga dal suo identificativo pubblico, per tipo. */
    public static function locating(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'SELECT id FROM wf_recurring_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            self::GOAL => 'SELECT id FROM wf_goals_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            self::SCENARIO => 'SELECT id FROM wf_scenarios_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
            default => 'SELECT id FROM wf_loans_own'
                . ' WHERE workspace_id = :owner AND public_id = :item AND deleted_at IS NOT NULL LIMIT 1',
        };
    }

    /** L'istruzione che conta le righe vive, per tipo. */
    public static function counting(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'SELECT COUNT(*) AS total FROM wf_recurring_own'
                . ' WHERE workspace_id = :owner AND deleted_at IS NULL',
            self::GOAL => 'SELECT COUNT(*) AS total FROM wf_goals_own'
                . ' WHERE workspace_id = :owner AND deleted_at IS NULL',
            self::SCENARIO => 'SELECT COUNT(*) AS total FROM wf_scenarios_own'
                . ' WHERE workspace_id = :owner AND deleted_at IS NULL',
            default => 'SELECT COUNT(*) AS total FROM wf_loans_own'
                . ' WHERE workspace_id = :owner AND deleted_at IS NULL',
        };
    }

    /** L'istruzione che conta le righe scadute di uno spazio, per tipo. */
    public static function countingDue(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'SELECT workspace_id, COUNT(*) AS total FROM wf_recurring_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ? GROUP BY workspace_id',
            self::GOAL => 'SELECT workspace_id, COUNT(*) AS total FROM wf_goals_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ? GROUP BY workspace_id',
            self::SCENARIO => 'SELECT workspace_id, COUNT(*) AS total FROM wf_scenarios_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ? GROUP BY workspace_id',
            default => 'SELECT workspace_id, COUNT(*) AS total FROM wf_loans_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ? GROUP BY workspace_id',
        };
    }

    /** L'istruzione che scioglie le rate dai finanziamenti scaduti: la rata resta un movimento anche senza di loro. */
    public static function releasing(): string
    {
        return 'UPDATE wf_recurring_own SET loan_id = NULL WHERE workspace_id = ? AND loan_id IN'
            . ' (SELECT id FROM wf_loans_own WHERE deleted_at IS NOT NULL AND deleted_at <= ?)';
    }

    /** L'istruzione che toglie per sempre le righe scadute. */
    public static function removing(string $kind): string
    {
        return match ($kind) {
            self::RECURRING => 'DELETE FROM wf_recurring_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ?',
            self::GOAL => 'DELETE FROM wf_goals_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ?',
            self::SCENARIO => 'DELETE FROM wf_scenarios_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ?',
            default => 'DELETE FROM wf_loans_own'
                . ' WHERE workspace_id = ? AND deleted_at IS NOT NULL AND deleted_at <= ?',
        };
    }

    /** Se una riga cancellata ha finito la finestra. Pura. */
    public static function expired(int $deletedAt, int $now): bool
    {
        return self::removalAt($deletedAt) <= $now;
    }
}
