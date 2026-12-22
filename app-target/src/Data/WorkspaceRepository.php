<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Core\NotFoundError;
use Wf\Security\Membership;

/**
 * Base dei depositi le cui righe appartengono a uno spazio.
 *
 * Riceve l'appartenenza e non un intero, e dichiara lo spazio anche al database.
 */
abstract class WorkspaceRepository extends Repository
{
    /** Riceve l'appartenenza di chi agisce: le righe sono quelle del suo spazio, i permessi quelli del suo ruolo. */
    public function __construct(
        private readonly PDO&WorkspaceAware $connection,
        private readonly Membership $membership,
        protected readonly PublicIdSource $ids = new RandomPublicIds(),
    ) {
        parent::__construct($connection, $membership->workspaceId, $membership->role);
    }

    /**
     * Verifica che il conto nominato sia dello spazio di chi scrive.
     *
     * @throws NotFoundError se il conto non esiste o è di un altro spazio
     */
    protected function requireOwnedAccount(?int $accountId): void
    {
        if ($accountId === null) {
            return;
        }

        $account = $this->first(
            'SELECT id FROM wf_accounts_own WHERE workspace_id = :owner AND id = :account LIMIT 1',
            ['account' => $accountId],
        );

        if ($account === null) {
            throw new NotFoundError('Conto assente o di un altro proprietario.');
        }
    }

    /** Dichiara lo spazio alla connessione prima di ogni istruzione. */
    protected function beforeStatement(): void
    {
        $this->connection->useWorkspace($this->membership->workspaceId);
    }

    /** Chi sta agendo nello spazio. */
    protected function actorId(): int
    {
        return $this->membership->userId;
    }
}
