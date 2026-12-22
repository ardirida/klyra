<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Security\Session;

/**
 * Quello che l'installazione chiede al database: privilegi, conti esistenti, primo conto.
 *
 * Il primo conto nasce con l'indirizzo già verificato: chi installa possiede il server.
 */
final class Installation
{
    /** L'evento della nascita dell'installazione. */
    public const EVENT = 'installation.complete';

    /** Riceve la connessione dell'applicazione e il registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly EventLog $events,
    ) {
    }

    /**
     * I privilegi dell'utente di questa connessione, o null se il database non risponde.
     *
     * @return list<string>|null
     */
    public function grants(): ?array
    {
        try {
            $rows = $this->pdo->query('SHOW GRANTS FOR CURRENT_USER()');

            if ($rows === false) {
                return null;
            }

            $lines = [];

            foreach ($rows->fetchAll(PDO::FETCH_NUM) as $row) {
                $lines[] = (string) ($row[0] ?? '');
            }

            return $lines;
        } catch (\PDOException) {
            return null;
        }
    }

    /** Quanti conti esistono già. */
    public function accounts(): int
    {
        $rows = $this->pdo->query('SELECT COUNT(*) FROM wf_users');

        return $rows === false ? 0 : (int) $rows->fetchColumn();
    }

    /**
     * Crea il conto del proprietario, il suo spazio e le impostazioni, in una sola transazione.
     *
     * @return int l'identificativo del conto
     */
    public function createOwner(string $email, string $name, string $passwordHash, int $now): int
    {
        $this->pdo->beginTransaction();

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO wf_users (email, name, password_hash, active, email_verified_at)'
                . ' VALUES (?, ?, ?, 1, ?)',
            );
            $insert->execute([$email, $name, $passwordHash, Session::stamp($now)]);

            $userId = (int) $this->pdo->lastInsertId();

            $workspaceId = Memberships::found($this->pdo, $userId, $name);

            $settings = $this->pdo->prepare('INSERT INTO wf_settings_all (workspace_id) VALUES (?)');
            $settings->execute([$workspaceId]);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::EVENT, EventLog::SUCCESS, $userId);

        return $userId;
    }
}
