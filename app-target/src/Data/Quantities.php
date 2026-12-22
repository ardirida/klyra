<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Security\Permissions;

/**
 * I contatori della barra laterale: conti aperti, movimenti e obiettivi in corso.
 *
 * Una sola istruzione per tutti e tre; le righe di esempio non si contano.
 */
final class Quantities extends WorkspaceRepository
{
    /**
     * Quanti conti, movimenti e obiettivi vivi ha lo spazio, per i numeri accanto alle voci del menu.
     *
     * @return array{accounts: int, movements: int, goals: int}
     */
    public function counts(): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);
        $this->permit(Permissions::RECURRING_READ);
        $this->permit(Permissions::GOALS_READ);

        $row = $this->first(
            'SELECT'
            . ' (SELECT COUNT(*) FROM wf_accounts_own WHERE workspace_id = :owner AND archived_at IS NULL AND sample = 0) AS accounts,'
            . ' (SELECT COUNT(*) FROM wf_recurring_own WHERE workspace_id = :movementsOwner AND deleted_at IS NULL AND sample = 0) AS movements,'
            . ' (SELECT COUNT(*) FROM wf_goals_own WHERE workspace_id = :goalsOwner AND deleted_at IS NULL AND sample = 0 AND status = :active) AS goals',
            [
                'movementsOwner' => $this->ownerId(),
                'goalsOwner' => $this->ownerId(),
                'active' => Goals::ACTIVE,
            ],
        );

        return [
            'accounts' => (int) ($row['accounts'] ?? 0),
            'movements' => (int) ($row['movements'] ?? 0),
            'goals' => (int) ($row['goals'] ?? 0),
        ];
    }
}
