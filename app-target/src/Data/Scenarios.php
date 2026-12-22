<?php
declare(strict_types=1);

namespace Wf\Data;

use JsonException;
use Wf\Domain\Scenario;
use Wf\Security\Permissions;

/**
 * Gli scenari salvati dello spazio, cioè le domande «e se invece».
 *
 * Gli scostamenti stanno in una colonna JSON; il nome è unico fra gli scenari fuori dal cestino.
 */
final class Scenarios extends WorkspaceRepository
{
    public const COLUMNS = 'id, public_id, name, params_json, created_at, version';

    public const CURSOR_PARTS = 1;

    /** La profondità massima del JSON. */
    public const PARAMS_DEPTH = 8;

    /** La versione della forma degli scostamenti e la chiave che la porta. */
    public const PARAMS_FORMAT = 1;
    public const FORMAT_KEY = 'format';

    /**
     * L'elenco degli scenari, una pagina per volta, in ordine di inserimento.
     *
     * @return array{rows: list<array{id: int, public_id: string, name: string, params_json: string, created_at: string, version: int}>, next: string|null, size: int, reduced: bool}
     */
    public function page(?string $cursor, ?int $size): array
    {
        $this->permit(Permissions::SCENARIOS_READ);

        $limit = Page::size($size);
        $after = Page::decode($cursor, self::CURSOR_PARTS);
        $params = ['limit' => $limit + 1];

        $sql = 'SELECT ' . self::COLUMNS . ' FROM wf_scenarios_own'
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

    /**
     * Tutti gli scenari, senza pagine, per le scelte: il limite li tiene pochi.
     *
     * @return list<array{id: int, name: string}>
     */
    public function choices(): array
    {
        $this->permit(Permissions::SCENARIOS_READ);

        $rows = $this->many(
            'SELECT id, name FROM wf_scenarios_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL ORDER BY id',
        );

        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $rows,
        );
    }

    /** Quanti scenari ci sono. */
    public function count(): int
    {
        $this->permit(Permissions::SCENARIOS_READ);

        $row = $this->first(
            'SELECT COUNT(*) AS scenarios FROM wf_scenarios_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL',
        );

        return $row === null ? 0 : (int) $row['scenarios'];
    }

    /**
     * Uno scenario dello spazio, oppure null.
     *
     * @return array{id: int, public_id: string, name: string, params_json: string, created_at: string, version: int}|null
     */
    public function find(int $id): ?array
    {
        $this->permit(Permissions::SCENARIOS_READ);

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_scenarios_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Se il nome è già di un altro scenario fuori dal cestino.
     *
     * @param int|null $exceptId lo scenario che si sta riscrivendo
     */
    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        $this->permit(Permissions::SCENARIOS_READ);

        $sql = 'SELECT id FROM wf_scenarios_own WHERE workspace_id = :owner AND name = :name AND deleted_at IS NULL';
        $params = ['name' => $name];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :except';
            $params['except'] = $exceptId;
        }

        return $this->first($sql . ' LIMIT 1', $params) !== null;
    }

    /**
     * Crea uno scenario e ne restituisce l'identificativo.
     *
     * @param array<string, int> $shifts gli scostamenti dai parametri di base
     */
    public function create(string $name, array $shifts): int
    {
        $this->permit(Permissions::SCENARIOS_WRITE);

        return $this->add(
            'INSERT INTO wf_scenarios_own (workspace_id, public_id, name, params_json)'
            . ' VALUES (:owner, :public, :name, :params)',
            ['public' => $this->ids->next(), 'name' => $name, 'params' => self::encode($shifts)],
        );
    }

    /**
     * Riscrive uno scenario se la revisione è ancora quella letta.
     *
     * @param array<string, int> $shifts
     */
    public function update(int $id, int $version, string $name, array $shifts): void
    {
        $this->permit(Permissions::SCENARIOS_WRITE);

        $this->revise(
            'UPDATE wf_scenarios_own SET name = :name, params_json = :params, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            ['id' => $id, 'name' => $name, 'params' => self::encode($shifts)],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Manda uno scenario nel cestino se la revisione è ancora quella letta; il nome si libera subito.
     *
     * @param string $moment l'istante di cancellazione, in UTC
     */
    public function delete(int $id, int $version, string $moment): void
    {
        $this->permit(Permissions::SCENARIOS_WRITE);

        $this->revise(
            'UPDATE wf_scenarios_own SET deleted_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            ['id' => $id, 'moment' => $moment],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Gli scostamenti di una riga; un JSON illeggibile vale come nessuno e lascia una riga nel registro.
     *
     * @param array<string, mixed> $row
     * @return array<string, int>
     */
    public static function shiftsOf(array $row): array
    {
        $written = $row['params_json'] ?? null;

        if (!is_string($written)) {
            self::reportUnreadable($row, 'colonna assente o non testuale');

            return Scenario::unchanged();
        }

        try {
            $decoded = json_decode($written, true, self::PARAMS_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $refused) {
            self::reportUnreadable($row, $refused->getMessage());

            return Scenario::unchanged();
        }

        if (!is_array($decoded)) {
            self::reportUnreadable($row, 'JSON di un\'altra forma');

            return Scenario::unchanged();
        }

        $format = $decoded[self::FORMAT_KEY] ?? self::PARAMS_FORMAT;

        if (!is_int($format) || $format < 1 || $format > self::PARAMS_FORMAT) {
            self::reportUnreadable($row, 'forma degli scostamenti non conosciuta: ' . json_encode($format));

            return Scenario::unchanged();
        }

        foreach (Scenario::SHIFTS as $name) {
            if (array_key_exists($name, $decoded) && !is_int($decoded[$name])) {
                self::reportUnreadable($row, 'scostamento ' . $name . ' non intero');

                break;
            }
        }

        return Scenario::read($decoded);
    }

    /**
     * Registra che la colonna degli scostamenti non si legge, senza il suo contenuto.
     *
     * @param array<string, mixed> $row
     */
    private static function reportUnreadable(array $row, string $reason): void
    {
        error_log('wf: scostamenti dello scenario ' . (string) ($row['id'] ?? '?') . ' non leggibili, mostrato il caso base: ' . $reason);
    }

    /**
     * Gli scostamenti nella forma della colonna, ricondotti ai limiti del modello.
     *
     * @param array<string, int> $shifts
     */
    private static function encode(array $shifts): string
    {
        return json_encode([self::FORMAT_KEY => self::PARAMS_FORMAT] + Scenario::read($shifts), JSON_THROW_ON_ERROR);
    }

    /** La revisione attuale dello scenario, o null se non c'è. */
    private function versionOf(int $id): ?int
    {
        $row = $this->first(
            'SELECT version FROM wf_scenarios_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : (int) $row['version'];
    }

    /**
     * Uno scenario cercato per identificativo pubblico, o null.
     *
     * @return array{id: int, public_id: string, name: string, params_json: string, created_at: string, version: int}|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        $this->permit(Permissions::SCENARIOS_READ);

        if (!PublicId::valid($publicId)) {
            return null;
        }

        return $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_scenarios_own'
            . ' WHERE workspace_id = :owner AND public_id = :public AND deleted_at IS NULL LIMIT 1',
            ['public' => $publicId],
        );
    }
}
