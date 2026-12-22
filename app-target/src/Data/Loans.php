<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Security\Permissions;

/**
 * I finanziamenti salvati: simulazioni con un nome, non debiti gestiti.
 *
 * Si conservano i parametri; il piano si ricalcola a ogni apertura.
 */
final class Loans extends WorkspaceRepository
{
    public const COLUMNS = 'id, public_id, name, principal_cents, rate_bp, term_months, fees_cents,'
        . ' starts_on, created_at, version';

    /** Le colonne mostrate nell'elenco. */
    public const LIST_COLUMNS = 'id, name, principal_cents, rate_bp, term_months, fees_cents, starts_on';

    public const CURSOR_PARTS = 1;

    /**
     * L'elenco dei finanziamenti, una pagina per volta, in ordine di inserimento.
     *
     * @return array{rows: list<array{id: int, name: string, principal_cents: int, rate_bp: int, term_months: int, fees_cents: int, starts_on: ?string}>, next: string|null, size: int, reduced: bool}
     */
    public function page(?string $cursor, ?int $size): array
    {
        $this->permit(Permissions::LOANS_READ);

        $limit = Page::size($size);
        $after = Page::decode($cursor, self::CURSOR_PARTS);
        $params = ['limit' => $limit + 1];

        $sql = 'SELECT ' . self::LIST_COLUMNS . ' FROM wf_loans_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL';

        if ($after !== null) {
            $sql .= ' AND id > :afterId';
            $params['afterId'] = $after[0];
        }

        $sql .= ' ORDER BY id LIMIT :limit';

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

    /** Quanti finanziamenti ci sono. */
    public function count(): int
    {
        $this->permit(Permissions::LOANS_READ);

        $row = $this->first(
            'SELECT COUNT(*) AS loans FROM wf_loans_own WHERE workspace_id = :owner AND deleted_at IS NULL',
        );

        return $row === null ? 0 : (int) $row['loans'];
    }

    /**
     * Un finanziamento dello spazio, oppure null.
     *
     * @return array{id: int, public_id: string, name: string, principal_cents: int, rate_bp: int, term_months: int, fees_cents: int, starts_on: ?string, created_at: ?string, version: int}|null
     */
    public function find(int $id): ?array
    {
        $this->permit(Permissions::LOANS_READ);

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_loans_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Crea un finanziamento e ne restituisce l'identificativo; il nome può ripetersi.
     *
     * @param array{name: string, principalCents: int, rateBp: int, termMonths: int, feesCents: int, startsOn: ?string} $fields
     *        `startsOn` è il giorno della prima rata, oppure null
     */
    public function create(array $fields): int
    {
        $this->permit(Permissions::LOANS_WRITE);

        return $this->add(
            'INSERT INTO wf_loans_own (workspace_id, public_id, name, principal_cents, rate_bp, term_months,'
            . ' fees_cents, starts_on)'
            . ' VALUES (:owner, :public, :name, :principal, :rate, :term, :fees, :starts)',
            [
                'public' => $this->ids->next(),
                'name' => $fields['name'],
                'principal' => $fields['principalCents'],
                'rate' => $fields['rateBp'],
                'term' => $fields['termMonths'],
                'fees' => $fields['feesCents'],
                'starts' => $fields['startsOn'],
            ],
        );
    }

    /**
     * Riscrive un finanziamento se la revisione è ancora quella letta.
     *
     * @param array{name: string, principalCents: int, rateBp: int, termMonths: int, feesCents: int, startsOn: ?string} $fields
     */
    public function update(int $id, int $version, array $fields): void
    {
        $this->permit(Permissions::LOANS_WRITE);

        $this->revise(
            'UPDATE wf_loans_own SET name = :name, principal_cents = :principal, rate_bp = :rate,'
            . ' term_months = :term, fees_cents = :fees, starts_on = :starts, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            [
                'id' => $id,
                'name' => $fields['name'],
                'principal' => $fields['principalCents'],
                'rate' => $fields['rateBp'],
                'term' => $fields['termMonths'],
                'fees' => $fields['feesCents'],
                'starts' => $fields['startsOn'],
            ],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Manda un finanziamento nel cestino se la revisione è ancora quella letta.
     *
     * @param string $moment l'istante di cancellazione, in UTC
     */
    public function delete(int $id, int $version, string $moment): void
    {
        $this->permit(Permissions::LOANS_WRITE);

        $this->revise(
            'UPDATE wf_loans_own SET deleted_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            ['id' => $id, 'moment' => $moment],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /** La revisione attuale del finanziamento, o null se non c'è. */
    private function versionOf(int $id): ?int
    {
        $row = $this->first(
            'SELECT version FROM wf_loans_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : (int) $row['version'];
    }

    /**
     * Un finanziamento cercato per identificativo pubblico, o null.
     *
     * @return array{id: int, public_id: string, name: string, principal_cents: int, rate_bp: int, term_months: int, fees_cents: int, starts_on: ?string, created_at: ?string, version: int}|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        $this->permit(Permissions::LOANS_READ);

        if (!PublicId::valid($publicId)) {
            return null;
        }

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_loans_own'
            . ' WHERE workspace_id = :owner AND public_id = :public AND deleted_at IS NULL LIMIT 1',
            ['public' => $publicId],
        );
    }
}
