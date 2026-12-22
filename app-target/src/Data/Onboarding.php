<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\Movement;
use Wf\Security\Permissions;

/**
 * Lo stato dell'avvio guidato e le righe di esempio dello spazio.
 *
 * Le righe di esempio si tolgono in ordine: movimenti, legami con i conti, conti.
 */
final class Onboarding extends WorkspaceRepository
{
    /**
     * I passi fatti, letti dai dati: gli esempi non contano.
     *
     * @return array{account: bool, expense: bool}
     */
    public function progress(): array
    {
        $this->permit(Permissions::ACCOUNTS_READ);
        $this->permit(Permissions::RECURRING_READ);

        $accounts = $this->first(
            'SELECT COUNT(*) AS total FROM wf_accounts_own'
            . ' WHERE workspace_id = :owner AND sample = 0 AND archived_at IS NULL',
        );
        $expenses = $this->first(
            'SELECT COUNT(*) AS total FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND sample = 0 AND deleted_at IS NULL AND direction = :outgoing',
            ['outgoing' => Movement::OUTGOING],
        );

        return [
            'account' => (int) ($accounts['total'] ?? 0) > 0,
            'expense' => (int) ($expenses['total'] ?? 0) > 0,
        ];
    }

    /**
     * Quante righe di esempio ci sono, cestino compreso.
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
            . ' (SELECT COUNT(*) FROM wf_accounts_own WHERE workspace_id = :owner AND sample = 1) AS accounts,'
            . ' (SELECT COUNT(*) FROM wf_recurring_own WHERE workspace_id = :movementsOwner AND sample = 1) AS movements,'
            . ' (SELECT COUNT(*) FROM wf_goals_own WHERE workspace_id = :goalsOwner AND sample = 1) AS goals',
            [
                'movementsOwner' => $this->ownerId(),
                'goalsOwner' => $this->ownerId(),
            ],
        );

        return [
            'accounts' => (int) ($row['accounts'] ?? 0),
            'movements' => (int) ($row['movements'] ?? 0),
            'goals' => (int) ($row['goals'] ?? 0),
        ];
    }

    /**
     * Toglie tutte le righe di esempio dello spazio in una transazione e dice quante.
     *
     * @return array{accounts: int, movements: int, goals: int, detached: int}
     */
    public function uproot(): array
    {
        $this->permit(Permissions::ACCOUNTS_WRITE);
        $this->permit(Permissions::RECURRING_WRITE);
        $this->permit(Permissions::GOALS_WRITE);

        return $this->atomic(function (): array {
            $movements = $this->sweep(
                'DELETE FROM wf_recurring_own WHERE workspace_id = :owner AND sample = 1',
            );

            $detached = $this->sweep(
                'UPDATE wf_recurring_own SET account_id = NULL'
                . ' WHERE workspace_id = :owner AND sample = 0 AND account_id IN'
                . ' (SELECT id FROM wf_accounts_own WHERE sample = 1)',
            );

            $goals = $this->sweep(
                'DELETE FROM wf_goals_own WHERE workspace_id = :owner AND sample = 1',
            );
            $this->sweep(
                'UPDATE wf_goals_own SET account_id = NULL'
                . ' WHERE workspace_id = :owner AND sample = 0 AND account_id IN'
                . ' (SELECT id FROM wf_accounts_own WHERE sample = 1)',
            );
            $accounts = $this->sweep(
                'DELETE FROM wf_accounts_own WHERE workspace_id = :owner AND sample = 1',
            );

            return [
                'accounts' => $accounts,
                'movements' => $movements,
                'goals' => $goals,
                'detached' => $detached,
            ];
        }, true);
    }
}
