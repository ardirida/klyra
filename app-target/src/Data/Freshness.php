<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Security\Permissions;

/**
 * Quando sono cambiati l'ultima volta i dati di una proiezione.
 *
 * Il valore entra nella chiave della cache, perché i soli parametri non bastano.
 */
final class Freshness extends WorkspaceRepository
{
    /** L'istante dell'ultima modifica in UTC, o null se non c'è ancora niente. */
    public function moment(): ?string
    {
        $this->permit(Permissions::ACCOUNTS_READ);
        $this->permit(Permissions::RECURRING_READ);
        $this->permit(Permissions::SETTINGS_READ);

        $row = $this->first(
            'SELECT MAX(moment) AS moment FROM ('
            . ' SELECT MAX(updated_at) AS moment FROM wf_accounts_own WHERE workspace_id = :owner'
            . ' UNION ALL (SELECT updated_at FROM wf_recurring_own WHERE workspace_id = :recurringOwner'
            . ' ORDER BY updated_at DESC LIMIT 1)'
            . ' UNION ALL SELECT MAX(updated_at) FROM wf_settings_own WHERE workspace_id = :settingsOwner'
            . ') AS sources',
            [
                'recurringOwner' => $this->ownerId(),
                'settingsOwner' => $this->ownerId(),
            ],
        );

        $moment = $row['moment'] ?? null;

        return is_string($moment) ? $moment : null;
    }
}
