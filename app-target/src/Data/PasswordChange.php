<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Security\SessionStore;

/**
 * Il cambio della password di chi è già entrato.
 *
 * Le tre scritture stanno in una transazione: a metà resterebbero sessioni o password sbagliate.
 */
final class PasswordChange
{
    /** L'evento del cambio nel registro delle azioni. */
    public const EVENT = 'password.change';

    /** Riceve i depositi che un cambio di password tocca: persone, sessioni e registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionStore $sessions,
        private readonly Users $users,
        private readonly EventLog $events,
    ) {
    }

    /** Scrive la password, chiude le altre sessioni e rinnova quella corrente; null se il conto è stato chiuso. */
    public function apply(int $userId, string $passwordHash, string $print, int $now): ?string
    {
        $this->pdo->beginTransaction();

        try {
            $closed = $this->sessions->closeOthers($userId, $print);
            $swap = $this->sessions->swap($print);

            if (!$this->users->changePassword($userId, $passwordHash, $now)) {
                $this->pdo->rollBack();
                $this->events->record(self::EVENT, EventLog::DENIED, $userId);

                return null;
            }

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::EVENT, EventLog::SUCCESS, $userId);
        $this->events->record(SessionStore::ROTATE_EVENT, EventLog::SUCCESS, $userId);

        if ($closed > 0) {
            $this->events->record(SessionStore::REVOKE_EVENT, EventLog::SUCCESS, $userId);
        }

        return $swap['identifier'];
    }
}
