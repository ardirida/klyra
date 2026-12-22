<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;

/** Le chiavi di accesso legate ai dispositivi di una persona. */
final class Passkeys
{
    /** Gli eventi nel registro delle azioni. */
    public const ADD_EVENT = 'passkey.add';
    public const REMOVE_EVENT = 'passkey.remove';
    public const SIGN_IN_EVENT = 'passkey.signin';
    public const CLONE_EVENT = 'passkey.clone';

    /** Il numero massimo di chiavi per persona. */
    public const MAX_KEYS = 10;

    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Le chiavi di una persona, dalla più recente.
     *
     * @return list<array{id: int, name: string, credentialId: string, transports: ?string, backedUp: bool, created: string, lastUsed: ?string}>
     */
    public function of(int $userId): array
    {
        $query = $this->pdo->prepare(
            'SELECT id, name, credential_id, transports, backed_up, created_at, last_used_at'
            . ' FROM wf_passkeys WHERE user_id = ? ORDER BY created_at DESC, id DESC',
        );
        $query->execute([$userId]);
        $keys = [];

        foreach ($query->fetchAll() as $row) {
            $keys[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'credentialId' => (string) $row['credential_id'],
                'transports' => $row['transports'] === null ? null : (string) $row['transports'],
                'backedUp' => (int) $row['backed_up'] === 1,
                'created' => (string) $row['created_at'],
                'lastUsed' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
            ];
        }

        return $keys;
    }

    /** Quante chiavi del dispositivo ha una persona. */
    public function countOf(int $userId): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM wf_passkeys WHERE user_id = ?');
        $query->execute([$userId]);

        return (int) $query->fetchColumn();
    }

    /**
     * La chiave presentata all'ingresso, con quello che serve a decidere se apre.
     *
     * @return array{id: int, user: int, publicKey: string, algorithm: int, signCount: int, active: bool, verified: bool}|null
     */
    public function find(string $credentialId): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT k.id, k.user_id, k.public_key, k.algorithm, k.sign_count, u.active, u.email_verified_at'
            . ' FROM wf_passkeys k JOIN wf_users u ON u.id = k.user_id'
            . ' WHERE k.credential_id = ? LIMIT 1',
        );
        $query->execute([$credentialId]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'user' => (int) $row['user_id'],
            'publicKey' => (string) $row['public_key'],
            'algorithm' => (int) $row['algorithm'],
            'signCount' => (int) $row['sign_count'],
            'active' => (int) $row['active'] === 1,
            'verified' => $row['email_verified_at'] !== null,
        ];
    }

    /**
     * Aggiunge una chiave e dice se è entrata: no se l'identificativo è già usato.
     *
     * @param array{credentialId: string, publicKey: string, algorithm: int, signCount: int, aaguid: ?string, transports: ?string, backedUp: bool, name: string} $key
     */
    public function add(int $userId, array $key): bool
    {
        if ($this->find($key['credentialId']) !== null) {
            return false;
        }

        $query = $this->pdo->prepare(
            'INSERT INTO wf_passkeys'
            . ' (user_id, credential_id, public_key, algorithm, sign_count, aaguid, transports, backed_up, name)'
            . ' VALUES (:user, :credential, :publicKey, :algorithm, :signCount, :aaguid, :transports, :backedUp, :name)',
        );
        try {
            $query->execute([
                'user' => $userId,
                'credential' => $key['credentialId'],
                'publicKey' => $key['publicKey'],
                'algorithm' => $key['algorithm'],
                'signCount' => $key['signCount'],
                'aaguid' => $key['aaguid'],
                'transports' => $key['transports'],
                'backedUp' => $key['backedUp'] ? 1 : 0,
                'name' => $key['name'],
            ]);
        } catch (\PDOException $failure) {
            if (($failure->errorInfo[1] ?? null) === 1062) {
                return false;
            }

            throw $failure;
        }

        return $query->rowCount() === 1;
    }

    /** Segna un ingresso con la chiave; il contatore si scrive solo se avanza. */
    public function used(int $id, int $signCount, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_passkeys SET sign_count = :count, last_used_at = :moment'
            . ' WHERE id = :id AND sign_count <= :floor',
        );
        $query->execute([
            'count' => $signCount,
            'moment' => gmdate('Y-m-d H:i:s', $now),
            'id' => $id,
            'floor' => $signCount,
        ]);

        return $query->rowCount() === 1;
    }

    /** Toglie una chiave della persona e dice se c'era. */
    public function remove(int $userId, int $id): bool
    {
        $query = $this->pdo->prepare('DELETE FROM wf_passkeys WHERE id = ? AND user_id = ?');
        $query->execute([$id, $userId]);

        return $query->rowCount() === 1;
    }
}
