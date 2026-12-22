<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;

/**
 * Chi agisce, in quale spazio e con quale ruolo, sempre insieme.
 *
 * Passare questo oggetto invece di un intero impedisce di scambiare la persona con lo spazio.
 */
final class Membership
{
    /**
     * Lo spazio, la persona e il suo ruolo in quello spazio.
     *
     * @throws RuntimeException se un identificativo è fuori intervallo o il ruolo non esiste
     */
    public function __construct(
        public readonly int $workspaceId,
        public readonly int $userId,
        public readonly string $role,
    ) {
        if ($workspaceId < 1) {
            throw new RuntimeException('Appartenenza senza spazio.');
        }

        if ($userId < 1) {
            throw new RuntimeException('Appartenenza senza persona.');
        }

        Permissions::of($role);
    }

    /** Se il ruolo concede un permesso. */
    public function allows(string $permission): bool
    {
        return Permissions::allows($this->role, $permission);
    }

    /**
     * L'appartenenza descritta da una riga del database.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['workspace_id'],
            (int) $row['user_id'],
            (string) $row['role'],
        );
    }
}
