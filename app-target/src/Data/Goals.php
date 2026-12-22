<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Core\ValidationError;
use Wf\Security\Permissions;

/**
 * Gli obiettivi di risparmio dello spazio.
 *
 * Un obiettivo cancellato va nel cestino; il conto legato arriva con saldo e valuta.
 */
final class Goals extends WorkspaceRepository
{
    /** Le colonne lette, con quelle del conto legato con il loro prefisso. */
    public const COLUMNS = 'g.id, g.public_id, g.name, g.amount_cents, g.due_on, g.account_id, g.status,'
        . ' g.created_at, g.version, a.name AS account_name, a.currency AS account_currency,'
        . ' a.balance_cents AS account_balance_cents';

    /** L'obiettivo in corso. */
    public const ACTIVE = GoalStatus::Active->value;

    /** L'obiettivo raggiunto. */
    public const REACHED = GoalStatus::Reached->value;

    /** L'obiettivo abbandonato. */
    public const ABANDONED = GoalStatus::Abandoned->value;

    /** Gli stati ammessi. */
    public const STATUSES = [self::ACTIVE, self::REACHED, self::ABANDONED];

    public const CURSOR_PARTS = 1;

    /**
     * L'elenco degli obiettivi, una pagina per volta, in ordine di inserimento.
     *
     * @param string|null $status lo stato, oppure null per tutti
     * @return array{rows: list<array{id: int, public_id: string, name: string, amount_cents: int, due_on: ?string, account_id: ?int, status: string, created_at: string, version: int, account_name: ?string, account_currency: ?string, account_balance_cents: ?int}>, next: string|null, size: int, reduced: bool}
     */
    public function page(?string $cursor, ?int $size, ?string $status = null): array
    {
        $this->permit(Permissions::GOALS_READ);

        $limit = Page::size($size);
        $after = Page::decode($cursor, self::CURSOR_PARTS);
        $params = ['limit' => $limit + 1];

        $sql = 'SELECT ' . self::COLUMNS . ' FROM wf_goals_own g'
            . ' LEFT JOIN wf_accounts_own a ON a.id = g.account_id AND a.workspace_id = g.workspace_id'
            . ' WHERE g.workspace_id = :owner AND g.deleted_at IS NULL';

        if ($status !== null) {
            $sql .= ' AND g.status = :status';
            $params['status'] = $status;
        }

        if ($after !== null) {
            $sql .= ' AND g.id > :afterId';
            $params['afterId'] = $after[0];
        }

        $sql .= ' ORDER BY g.id LIMIT :limit';

        $rows = $this->many($sql, $params);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $last = $more ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null ? null : Page::encode([(int) $last['id']]),
            'size' => $limit,
            'reduced' => Page::reduced($size),
        ];
    }

    /**
     * Quanti obiettivi ci sono per stato, anche zero, in una sola lettura.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $this->permit(Permissions::GOALS_READ);

        $rows = $this->many(
            'SELECT status, COUNT(*) AS goals FROM wf_goals_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL GROUP BY status',
        );

        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['goals'];
        }

        return $counts;
    }

    /**
     * Gli obiettivi per l'interfaccia di programmazione, senza gli esempi.
     *
     * @return list<array{public_id: string, name: string, amount_cents: int, due_on: ?string, status: string, account_currency: ?string}>
     */
    public function apiList(int $limit): array
    {
        $this->permit(Permissions::GOALS_READ);

        return $this->many(
            'SELECT ' . self::COLUMNS . ' FROM wf_goals_own g'
            . ' LEFT JOIN wf_accounts_own a ON a.id = g.account_id AND a.workspace_id = g.workspace_id'
            . ' WHERE g.workspace_id = :owner AND g.deleted_at IS NULL AND g.sample = 0'
            . ' ORDER BY g.created_at DESC, g.id DESC LIMIT :limit',
            ['limit' => $limit],
        );
    }

    /**
     * Gli obiettivi il cui nome comincia con il testo cercato, escluso il cestino.
     *
     * @param string $prefix il testo già pronto per il confronto, con il jolly in coda
     * @return list<array{id: int, name: string, amount_cents: int, status: string}>
     */
    public function search(string $prefix, int $limit): array
    {
        $this->permit(Permissions::GOALS_READ);

        $rows = $this->many(
            'SELECT id, name, amount_cents, status FROM wf_goals_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL AND name LIKE :prefix ESCAPE CHAR(92)'
            . ' ORDER BY name, id LIMIT :limit',
            ['prefix' => $prefix, 'limit' => $limit],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'amount_cents' => (int) $row['amount_cents'],
                'status' => (string) $row['status'],
            ],
            $rows,
        );
    }

    /**
     * Un obiettivo dello spazio con il conto che lo alimenta, oppure null.
     *
     * @return array{id: int, public_id: string, name: string, amount_cents: int, due_on: ?string, account_id: ?int, status: string, created_at: string, version: int, account_name: ?string, account_currency: ?string, account_balance_cents: ?int}|null
     */
    public function find(int $id): ?array
    {
        $this->permit(Permissions::GOALS_READ);

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_goals_own g'
            . ' LEFT JOIN wf_accounts_own a ON a.id = g.account_id AND a.workspace_id = g.workspace_id'
            . ' WHERE g.workspace_id = :owner AND g.id = :id AND g.deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Crea un obiettivo e ne restituisce l'identificativo; il nome può ripetersi.
     *
     * @param string|null $dueOn la scadenza, oppure null
     * @param int|null    $accountId il conto legato, oppure null
     */
    public function create(string $name, int $amountCents, ?string $dueOn, ?int $accountId, bool $sample = false): int
    {
        $this->permit(Permissions::GOALS_WRITE);
        $this->requireOwnedAccount($accountId);

        return $this->add(
            'INSERT INTO wf_goals_own (workspace_id, public_id, name, amount_cents, due_on, account_id, sample)'
            . ' VALUES (:owner, :public, :name, :amount, :due, :account, :sample)',
            [
                'public' => $this->ids->next(),
                'name' => $name,
                'amount' => $amountCents,
                'due' => $dueOn,
                'account' => $accountId,
                'sample' => $sample ? 1 : 0,
            ],
        );
    }

    /**
     * Riscrive un obiettivo se la revisione è ancora quella letta; lo stato si cambia a parte.
     *
     * @param array{name: string, amountCents: int, dueOn: ?string, accountId: ?int} $fields
     */
    public function update(int $id, int $version, array $fields): void
    {
        $this->permit(Permissions::GOALS_WRITE);
        $this->requireOwnedAccount($fields['accountId']);

        $this->revise(
            'UPDATE wf_goals_own SET name = :name, amount_cents = :amount, due_on = :due,'
            . ' account_id = :account, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            [
                'id' => $id,
                'name' => $fields['name'],
                'amount' => $fields['amountCents'],
                'due' => $fields['dueOn'],
                'account' => $fields['accountId'],
            ],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Cambia lo stato di un obiettivo, solo se parte dallo stato atteso.
     *
     * @throws ValidationError se lo stato chiesto non esiste
     */
    public function setStatus(int $id, int $version, string $status): void
    {
        $this->permit(Permissions::GOALS_WRITE);

        if (!in_array($status, self::STATUSES, true)) {
            throw new ValidationError(['status'], 'Stato non previsto per un obiettivo.');
        }

        $this->revise(
            'UPDATE wf_goals_own SET status = :status, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version'
            . ' AND deleted_at IS NULL AND status <> :current',
            ['id' => $id, 'status' => $status, 'current' => $status],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Manda un obiettivo nel cestino se la revisione è ancora quella letta.
     *
     * @param string $moment l'istante di cancellazione, in UTC
     */
    public function delete(int $id, int $version, string $moment): void
    {
        $this->permit(Permissions::GOALS_WRITE);

        $this->revise(
            'UPDATE wf_goals_own SET deleted_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            ['id' => $id, 'moment' => $moment],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /** La revisione attuale dell'obiettivo, o null se non c'è. */
    private function versionOf(int $id): ?int
    {
        $row = $this->first(
            'SELECT version FROM wf_goals_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : (int) $row['version'];
    }

    /**
     * Un obiettivo cercato per identificativo pubblico, o null.
     *
     * @return array{id: int, public_id: string, name: string, amount_cents: int, due_on: ?string, account_id: ?int, status: string, created_at: string, version: int, account_name: ?string, account_currency: ?string, account_balance_cents: ?int}|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        $this->permit(Permissions::GOALS_READ);

        if (!PublicId::valid($publicId)) {
            return null;
        }

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_goals_own g'
            . ' LEFT JOIN wf_accounts_own a ON a.id = g.account_id AND a.workspace_id = g.workspace_id'
            . ' WHERE g.workspace_id = :owner AND g.public_id = :public AND g.deleted_at IS NULL LIMIT 1',
            ['public' => $publicId],
        );
    }
}
