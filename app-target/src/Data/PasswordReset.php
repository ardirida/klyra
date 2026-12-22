<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Security\Session;

/**
 * Il recupero della password dimenticata, in due passi.
 *
 * Il collegamento apre solo la scelta della password nuova; indirizzi non confermati e conti chiusi non si recuperano.
 */
final class PasswordReset
{
    /** Gli eventi dei due passi nel registro delle azioni. */
    public const REQUEST_EVENT = 'recovery.request';
    public const RESET_EVENT = 'recovery.reset';

    /** Riceve la connessione, il deposito dei collegamenti e il registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Tokens $tokens,
        private readonly EventLog $events,
    ) {
    }

    /**
     * Chi è il titolare dell'indirizzo, o null se l'indirizzo non è noto.
     *
     * @return array{id: int, name: string, ready: bool, keysOnly: bool}|null
     */
    public function lookup(string $email): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT id, name, active, email_verified_at, password_disabled_at FROM wf_users WHERE email = ? LIMIT 1',
        );
        $query->execute([$email]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return null;
        }

        $usable = (int) $row['active'] === 1 && $row['email_verified_at'] !== null;
        $keysOnly = $row['password_disabled_at'] !== null;

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'ready' => $usable && !$keysOnly,
            'keysOnly' => $usable && $keysOnly,
        ];
    }

    /**
     * Emette il collegamento e toglie quelli precedenti, in una transazione.
     *
     * @param array{print: string, expires: int} $link
     */
    public function issue(int $userId, array $link, string $type): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->tokens->revoke($userId, $type);
            $this->tokens->issue($userId, $type, $link['print'], $link['expires']);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::REQUEST_EVENT, EventLog::SUCCESS, $userId);
    }

    /** Consuma il collegamento e scrive la password nuova; restituisce il conto, o null se il collegamento non vale. */
    public function complete(string $print, string $type, string $passwordHash, int $now): ?int
    {
        $this->pdo->beginTransaction();

        try {
            $userId = $this->tokens->claim($print, $type, $now);

            if ($userId === null) {
                $this->pdo->rollBack();
                $this->events->record(self::RESET_EVENT, EventLog::DENIED);

                return null;
            }

            $update = $this->pdo->prepare(
                'UPDATE wf_users SET password_hash = ?, password_changed_at = ?'
                . ' WHERE id = ? AND active = 1 AND email_verified_at IS NOT NULL',
            );
            $update->execute([$passwordHash, Session::stamp($now), $userId]);

            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();
                $this->events->record(self::RESET_EVENT, EventLog::DENIED, $userId);

                return null;
            }

            $this->tokens->revoke($userId, $type);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::RESET_EVENT, EventLog::SUCCESS, $userId);

        return $userId;
    }

    /** Registra la richiesta per un indirizzo senza conto utilizzabile, come le altre, per non rivelare quali conti esistono. */
    public function noteMiss(): void
    {
        $this->events->record(self::REQUEST_EVENT, EventLog::DENIED);
    }
}
