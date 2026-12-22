<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\Label;
use Wf\Domain\Movement;
use Wf\Security\Permissions;

/**
 * Le etichette dello spazio e il loro legame con i movimenti.
 *
 * Un'etichetta nasce dal movimento e sparisce quando nessun movimento la usa più.
 */
final class Labels extends WorkspaceRepository
{
    /** Le colonne di un'etichetta. */
    private const COLUMNS = 'id, name, slug';

    /**
     * Le etichette dello spazio con il numero di movimenti, in ordine alfabetico senza maiuscole.
     *
     * @return list<array{id: int, name: string, slug: string, movements: int}>
     */
    public function all(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT MIN(l.id) AS id, MIN(l.name) AS name, l.slug, COUNT(rl.recurring_id) AS movements'
            . ' FROM wf_labels_own l'
            . ' LEFT JOIN wf_recurring_labels_own rl ON rl.label_id = l.id'
            . ' WHERE l.workspace_id = :owner'
            . ' GROUP BY l.slug ORDER BY l.slug',
        );

        $labels = [];

        foreach ($rows as $row) {
            $labels[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'movements' => (int) $row['movements'],
            ];
        }

        return $labels;
    }

    /**
     * Le etichette di un movimento, nell'ordine in cui sono state aggiunte.
     *
     * @return list<string>
     */
    public function of(int $movementId): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT l.name FROM wf_recurring_labels_own rl'
            . ' JOIN wf_labels_own l ON l.id = rl.label_id'
            . ' WHERE rl.workspace_id = :owner AND rl.recurring_id = :movement'
            . ' ORDER BY rl.created_at, l.id',
            ['movement' => $movementId],
        );

        return array_map(static fn (array $row): string => (string) $row['name'], $rows);
    }

    /**
     * Dà a un movimento esattamente queste etichette, creando quelle nuove e togliendo quelle orfane.
     *
     * Due nomi uguali per la collazione danno un solo legame.
     *
     * @param list<string> $names
     */
    public function attach(int $movementId, array $names): void
    {
        $this->permit(Permissions::RECURRING_WRITE);

        $this->atomic(function () use ($movementId, $names): void {
            $this->sweep(
                'DELETE FROM wf_recurring_labels_own'
                . ' WHERE workspace_id = :owner AND recurring_id = :movement',
                ['movement' => $movementId],
            );

            $attached = [];

            foreach ($names as $name) {
                $label = $this->idOf($name);

                if (in_array($label, $attached, true)) {
                    continue;
                }

                $attached[] = $label;
                $this->change(
                    'INSERT INTO wf_recurring_labels_own (workspace_id, recurring_id, label_id)'
                    . ' VALUES (:owner, :movement, :label)',
                    ['movement' => $movementId, 'label' => $label],
                );
            }

            $this->forget();
        }, true);
    }

    /**
     * Quanto pesa ogni etichetta, sui movimenti attivi.
     *
     * @return list<array{label: string, frequency: string, movements: int, amount: int, share: int}>
     */
    public function groups(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT l.name, r.frequency, COUNT(*) AS movements,'
            . ' COALESCE(SUM(r.amount_cents), 0) AS amount,'
            . ' COALESCE(SUM(r.monthly_cents), 0) AS share'
            . ' FROM wf_recurring_labels_own rl'
            . ' JOIN wf_labels_own l ON l.id = rl.label_id'
            . ' JOIN wf_recurring_own r ON r.id = rl.recurring_id'
            . ' WHERE rl.workspace_id = :owner AND r.deleted_at IS NULL AND r.sample = 0'
            . ' AND r.direction = :outgoing AND r.status = :active'
            . ' GROUP BY l.id, l.name, r.frequency',
            ['outgoing' => Movement::OUTGOING, 'active' => Recurring::ACTIVE],
        );

        return array_map(
            static fn (array $row): array => [
                'label' => (string) $row['name'],
                'frequency' => (string) $row['frequency'],
                'movements' => (int) $row['movements'],
                'amount' => self::wholeCents($row['amount']),
                'share' => (int) $row['share'],
            ],
            $rows,
        );
    }

    /** L'etichetta con questo nome, creata se manca. */
    private function idOf(string $name): int
    {
        return $this->add(
            'INSERT INTO wf_labels_own (workspace_id, name, slug) VALUES (:owner, :name, :key)'
            . ' ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            ['name' => Label::tidy($name), 'key' => Label::key($name)],
        );
    }

    /** Toglie le etichette che nessun movimento usa più. */
    private function forget(): void
    {
        $this->sweep(
            'DELETE FROM wf_labels_own WHERE workspace_id = :owner'
            . ' AND id NOT IN (SELECT label_id FROM wf_recurring_labels_own)',
        );
    }
}
