<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\SavedView;
use Wf\Security\Permissions;

/**
 * Le viste di un elenco salvate con un nome da una persona.
 *
 * Salvare con un nome già usato sostituisce la vista.
 */
final class SavedViews extends Repository
{
    /**
     * Le viste salvate di un elenco, nell'ordine di creazione.
     *
     * @return list<array{id: int, name: string, query: string}>
     */
    public function forScreen(string $screen): array
    {
        $this->permit(Permissions::ACCOUNT_READ);

        $rows = $this->many(
            'SELECT id, name, query FROM wf_saved_views'
            . ' WHERE user_id = :owner AND screen = :screen ORDER BY id',
            ['screen' => $screen],
        );

        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'query' => (string) $row['query']],
            $rows,
        );
    }

    /** Quante viste ha salvato la persona su una schermata, per confrontarle con il limite. */
    public function countFor(string $screen): int
    {
        $this->permit(Permissions::ACCOUNT_READ);

        $row = $this->first(
            'SELECT COUNT(*) AS total FROM wf_saved_views WHERE user_id = :owner AND screen = :screen',
            ['screen' => $screen],
        );

        return $row === null ? 0 : (int) $row['total'];
    }

    /**
     * Salva una vista con il suo nome, sostituendo quella con lo stesso nome.
     *
     * @return bool se ha sostituito una vista esistente
     */
    public function save(string $screen, string $name, string $query): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->sweep(
            'INSERT INTO wf_saved_views (user_id, screen, name, slug, query)'
            . ' VALUES (:owner, :screen, :name, :slug, :query)'
            . ' ON DUPLICATE KEY UPDATE name = :again, query = :rewritten',
            [
                'screen' => $screen,
                'name' => $name,
                'slug' => SavedView::key($name),
                'query' => $query,
                'again' => $name,
                'rewritten' => $query,
            ],
        ) !== 1;
    }

    /** Toglie una vista e dice se c'era; quella di un altro conta come inesistente. */
    public function forget(int $id, string $screen): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->sweep(
            'DELETE FROM wf_saved_views WHERE id = :id AND user_id = :owner AND screen = :screen',
            ['id' => $id, 'screen' => $screen],
        ) === 1;
    }
}
