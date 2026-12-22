<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\Quota;
use Wf\Security\Permissions;

/**
 * I conti dello spazio.
 *
 * Un conto non si cancella, si archivia; l'ordine degli elenchi è sempre totale.
 */
final class Accounts extends WorkspaceRepository
{
    /** Le colonne lette. */
    public const COLUMNS = 'id, public_id, name, type, liquid, currency, balance_cents,'
        . ' sort_order, archived_at, created_at, updated_at, version';

    /** Le colonne dell'elenco, con quelle che servono al segnalibro. */
    public const LIST_COLUMNS = 'id, name, type, liquid, currency, balance_cents, sort_order';

    /**
     * Le chiavi di ordinamento dell'elenco e le loro colonne indicizzate.
     *
     * @var array<string, string>
     */
    public const SORTS = [
        self::SORT_POSITION => 'sort_order',
        self::SORT_BALANCE => 'balance_cents',
    ];

    public const SORT_POSITION = AccountSortKey::Position->value;
    public const SORT_BALANCE = AccountSortKey::Balance->value;

    /**
     * Le sequenze di ordinamento che un indice regge, con il nome dell'indice.
     *
     * @var list<array{keys: list<string>, index: string}>
     */
    public const SORT_SEQUENCES = [
        ['keys' => [self::SORT_POSITION], 'index' => 'idx_accounts_space_order'],
        ['keys' => [self::SORT_BALANCE, self::SORT_POSITION], 'index' => 'idx_accounts_sort_balance'],
    ];

    /** L'ordinamento predefinito. */
    public const SORT_DEFAULT = [['key' => self::SORT_POSITION, 'descending' => false]];

    /**
     * L'elenco dei conti aperti o archiviati, una pagina per volta.
     *
     * @param bool $archived se leggere gli archiviati
     * @param list<array{key: string, descending: bool}> $sort l'ordinamento, vuoto per il predefinito
     * @return array{rows: list<array{id: int, name: string, type: string, liquid: int, currency: string, balance_cents: int, sort_order: ?int}>, next: string|null, size: int, reduced: bool}
     */
    public function page(?string $cursor, ?int $size, bool $archived = false, array $sort = []): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $sort = $sort === [] ? self::SORT_DEFAULT : $sort;
        $descending = $sort[0]['descending'];
        $tail = array_map(
            static fn (string $key): string => self::SORTS[$key],
            Keyset::requireTail($sort, self::SORT_SEQUENCES),
        );

        $limit = Page::size($size);
        $after = Page::decode($cursor, count($tail) + 1);
        $params = ['limit' => $limit + 1];

        $sql = 'SELECT ' . self::LIST_COLUMNS . ' FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND archived_at IS '
            . ($archived ? 'NOT NULL' : 'NULL');

        if ($after !== null) {
            $sql .= ' AND ' . Keyset::after($tail, 'id', $descending, $after, $params);
        }

        $sql .= ' ORDER BY ' . Keyset::order($tail, 'id', $descending) . ' LIMIT :limit';

        $rows = $this->many($sql, $params);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $last = $more ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null ? null : Page::encode(Keyset::bookmark($tail, 'id', $last)),
            'size' => $limit,
            'reduced' => Page::reduced($size),
        ];
    }

    /**
     * Quanti conti seleziona il filtro e il loro totale, per valuta.
     *
     * @return list<array{currency: string, accounts: int, balance: int}>
     */
    public function totals(bool $archived = false): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT currency, COUNT(*) AS accounts, SUM(balance_cents) AS balance'
            . ' FROM wf_accounts_own WHERE workspace_id = :owner AND archived_at IS '
            . ($archived ? 'NOT NULL' : 'NULL')
            . ' GROUP BY currency',
        );

        $totals = [];

        foreach ($rows as $row) {
            $totals[] = [
                'currency' => (string) $row['currency'],
                'accounts' => (int) $row['accounts'],
                'balance' => self::wholeCents($row['balance']),
            ];
        }

        return $totals;
    }

    /**
     * Se un indice regge questo ordinamento. Pura.
     *
     * @param list<array{key: string, descending: bool}> $sort
     */
    public static function serves(array $sort): bool
    {
        return Keyset::tailFor($sort, self::SORT_SEQUENCES) !== null;
    }

    /**
     * I saldi raggruppati per valuta e disponibilità, archiviati esclusi.
     *
     * @return list<array{currency: string, liquid: int, accounts: int, balance: int}>
     */
    public function groups(): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT currency, liquid, COUNT(*) AS accounts, COALESCE(SUM(balance_cents), 0) AS balance'
            . ' FROM wf_accounts_own WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0'
            . ' GROUP BY currency, liquid',
        );

        return array_map(
            static fn (array $row): array => [
                'currency' => (string) $row['currency'],
                'liquid' => (int) $row['liquid'],
                'accounts' => (int) $row['accounts'],

                'balance' => self::wholeCents($row['balance']),
            ],
            $rows,
        );
    }

    /**
     * I conti aperti nell'ordine scelto dalla persona, per la scheda del quadro, senza gli esempi.
     *
     * @return list<array{id: int, name: string, liquid: int, currency: string, balance: int, version: int, updated: string}>
     */
    public function listed(int $limit): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT id, name, liquid, currency, balance_cents, version, updated_at FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0'
            . ' ORDER BY sort_order IS NULL, sort_order, id LIMIT :limit',
            ['limit' => $limit],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'liquid' => (int) $row['liquid'],
                'currency' => (string) $row['currency'],
                'balance' => (int) $row['balance_cents'],
                'version' => (int) $row['version'],
                'updated' => substr((string) $row['updated_at'], 0, 10),
            ],
            $rows,
        );
    }

    /**
     * Riscrive insieme i saldi di più conti: tutti o nessuno.
     *
     * @param list<array{id: int, version: int, balanceCents: int}> $balances
     * @throws \Wf\Core\ConflictError se un conto è cambiato dopo la lettura
     * @throws \Wf\Core\NotFoundError se un conto non è dello spazio
     */
    public function updateBalances(array $balances): void
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        $this->atomic(function () use ($balances): void {
            foreach ($balances as $balance) {
                $this->revise(
                    'UPDATE wf_accounts_own SET balance_cents = :balance, version = version + 1'
                    . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND archived_at IS NULL',
                    ['id' => $balance['id'], 'balance' => $balance['balanceCents']],
                    $balance['version'],
                    fn (): ?int => $this->versionOf($balance['id']),
                );
            }
        }, true);
    }

    /**
     * I conti aperti in rosso, dal più negativo.
     *
     * @return list<array{id: int, name: string, currency: string, balance: int}>
     */
    public function overdrawn(int $limit): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT id, name, currency, balance_cents FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0 AND balance_cents < 0'
            . ' ORDER BY balance_cents, id LIMIT :limit',
            ['limit' => $limit],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'currency' => (string) $row['currency'],
                'balance' => (int) $row['balance_cents'],
            ],
            $rows,
        );
    }

    /** Quanti conti aperti ha lo spazio, con le righe bloccate: va chiamata nella transazione che apre un conto. */
    public function heldForUpdate(): int
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        return count($this->many(
            'SELECT id FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0 FOR UPDATE',
        ));
    }

    /**
     * I conti aperti per una scelta, senza pagine.
     *
     * @return list<array{id: int, name: string, currency: string}>
     */
    public function choices(): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT id, name, currency FROM wf_accounts_own WHERE workspace_id = :owner AND archived_at IS NULL'
            . ' ORDER BY sort_order, id LIMIT :limit',
            ['limit' => Quota::ACCOUNTS],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'currency' => (string) $row['currency'],
            ],
            $rows,
        );
    }

    /**
     * I conti per l'interfaccia di programmazione, dai più recenti.
     *
     * @return list<array{public_id: string, name: string, type: string, liquid: int, currency: string, balance_cents: int}>
     */
    public function apiList(int $limit): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        return $this->many(
            'SELECT public_id, name, type, liquid, currency, balance_cents FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0'
            . ' ORDER BY created_at DESC, id DESC LIMIT :limit',
            ['limit' => $limit],
        );
    }

    /**
     * I conti il cui nome comincia con il testo cercato, archiviati compresi.
     *
     * @param string $prefix il testo già pronto per il confronto, con il jolly in coda
     * @return list<array{id: int, name: string, currency: string, balance_cents: int, archived: bool}>
     */
    public function search(string $prefix, int $limit): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        $rows = $this->many(
            'SELECT id, name, currency, balance_cents, archived_at FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND name LIKE :prefix ESCAPE CHAR(92)'
            . ' ORDER BY name, id LIMIT :limit',
            ['prefix' => $prefix, 'limit' => $limit],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'currency' => (string) $row['currency'],
                'balance_cents' => (int) $row['balance_cents'],
                'archived' => $row['archived_at'] !== null,
            ],
            $rows,
        );
    }

    /**
     * Un conto, anche archiviato, o null.
     *
     * @return array{id: int, public_id: string, name: string, type: string, liquid: int, currency: string, balance_cents: int, sort_order: ?int, archived_at: ?string, created_at: ?string, updated_at: ?string, version: int}|null
     */
    public function find(int $id): ?array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_accounts_own WHERE workspace_id = :owner AND id = :id LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Apre un conto e ne restituisce l'identificativo.
     *
     * @param array{name: string, type: string, liquid: int, currency: string, balanceCents: int, position: int} $fields
     *        `liquid` vale 1 se il denaro è disponibile subito
     */
    public function create(array $fields, bool $sample = false): int
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        return $this->add(
            'INSERT INTO wf_accounts_own (workspace_id, public_id, name, type, liquid, currency, balance_cents,'
            . ' sort_order, sample)'
            . ' VALUES (:owner, :public, :name, :type, :liquid, :currency, :balance, :position, :sample)',
            [
                'public' => $this->ids->next(),
                'name' => $fields['name'],
                'type' => $fields['type'],
                'liquid' => $fields['liquid'],
                'currency' => $fields['currency'],
                'balance' => $fields['balanceCents'],
                'position' => $fields['position'],
                'sample' => $sample ? 1 : 0,
            ],
        );
    }

    /**
     * Riscrive un conto se la revisione è ancora quella letta.
     *
     * @param array{name: string, type: string, liquid: int, currency: string, balanceCents: int, position: int} $fields
     */
    public function update(int $id, int $version, array $fields): void
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        $this->revise(
            'UPDATE wf_accounts_own SET name = :name, type = :type, liquid = :liquid, currency = :currency,'
            . ' balance_cents = :balance, sort_order = :position, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version',
            [
                'id' => $id,
                'name' => $fields['name'],
                'type' => $fields['type'],
                'liquid' => $fields['liquid'],
                'currency' => $fields['currency'],
                'balance' => $fields['balanceCents'],
                'position' => $fields['position'],
            ],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Archivia un conto, una volta sola.
     *
     * @param string $moment l'istante in UTC
     */
    public function archive(int $id, int $version, string $moment): void
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        $this->revise(
            'UPDATE wf_accounts_own SET archived_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND archived_at IS NULL',
            ['id' => $id, 'moment' => $moment],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /** Riporta un conto negli elenchi. */
    public function restore(int $id, int $version): void
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);

        $this->revise(
            'UPDATE wf_accounts_own SET archived_at = NULL, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND archived_at IS NOT NULL',
            ['id' => $id],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /** La revisione attuale del conto, o null se non c'è. */
    private function versionOf(int $id): ?int
    {
        $row = $this->first(
            'SELECT version FROM wf_accounts_own WHERE workspace_id = :owner AND id = :id LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : (int) $row['version'];
    }

    /**
     * Un conto cercato per identificativo pubblico, o null.
     *
     * @return array{id: int, public_id: string, name: string, type: string, liquid: int, currency: string, balance_cents: int, sort_order: ?int, archived_at: ?string, created_at: ?string, updated_at: ?string, version: int}|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        $this->permit(Permissions::ACCOUNTS_READ);

        if (!PublicId::valid($publicId)) {
            return null;
        }

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND public_id = :public LIMIT 1',
            ['public' => $publicId],
        );
    }
}
