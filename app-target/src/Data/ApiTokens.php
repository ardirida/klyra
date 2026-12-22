<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;

/**
 * Le chiavi dell'interfaccia di programmazione di uno spazio.
 *
 * Solo la lettura all'ingresso di una chiamata trova lo spazio dalla chiave.
 */
final class ApiTokens
{
    /** Gli eventi nel registro delle azioni. */
    public const CREATE_EVENT = 'api_token.create';
    public const REVOKE_EVENT = 'api_token.revoke';
    public const USE_EVENT = 'api_token.use';
    public const DENY_EVENT = 'api_token.deny';

    /** Il numero massimo di chiavi per spazio. */
    public const MAX_TOKENS = 20;

    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Le chiavi dello spazio con chi le ha create: prima le attive, poi le revocate, dalla più recente.
     *
     * @return list<array{id: int, name: string, holder: string, scopes: string, expires: string, lastUsed: ?string, revoked: ?string, created: string}>
     */
    public function ofWorkspace(int $workspaceId): array
    {
        $query = $this->pdo->prepare(
            'SELECT t.id, t.name, u.name AS holder, t.scopes, t.expires_at, t.last_used_at, t.revoked_at, t.created_at'
            . ' FROM wf_api_tokens t JOIN wf_users u ON u.id = t.user_id WHERE t.workspace_id = ?'
            . ' ORDER BY t.revoked_at IS NOT NULL, t.created_at DESC, t.id DESC'
            . ' LIMIT ' . Page::MAX_SIZE,
        );
        $query->execute([$workspaceId]);
        $tokens = [];

        foreach ($query->fetchAll() as $row) {
            $tokens[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'holder' => (string) $row['holder'],
                'scopes' => (string) $row['scopes'],
                'expires' => (string) $row['expires_at'],
                'lastUsed' => $row['last_used_at'] === null ? null : (string) $row['last_used_at'],
                'revoked' => $row['revoked_at'] === null ? null : (string) $row['revoked_at'],
                'created' => (string) $row['created_at'],
            ];
        }

        return $tokens;
    }

    /** Quante chiavi non revocate ha uno spazio, per confrontarle con il limite. */
    public function activeCount(int $workspaceId): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) FROM wf_api_tokens WHERE workspace_id = ? AND revoked_at IS NULL',
        );
        $query->execute([$workspaceId]);

        return (int) $query->fetchColumn();
    }

    /**
     * Crea una chiave e ne restituisce l'identificativo; il nome può ripetersi.
     *
     * @param array{workspace: int, user: int} $owner lo spazio e la persona per cui legge
     * @param string $scopes gli ambiti, separati da virgola
     */
    public function create(array $owner, string $name, string $hash, string $scopes, int $expiresAt): int
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_api_tokens (workspace_id, user_id, name, token_hash, scopes, expires_at)'
            . ' VALUES (:workspace, :user, :name, :hash, :scopes, :expires)',
        );
        $query->execute([
            'workspace' => $owner['workspace'],
            'user' => $owner['user'],
            'name' => $name,
            'hash' => $hash,
            'scopes' => $scopes,
            'expires' => gmdate('Y-m-d H:i:s', $expiresAt),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * La chiave presentata a una chiamata; vale solo finché chi l'ha creata è membro dello spazio.
     *
     * @return array{id: int, user: int, workspace: int, scopes: string, expires: int, revoked: bool, active: bool}|null
     */
    public function find(string $hash): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT t.id, t.user_id, t.workspace_id, t.scopes,'
            . ' t.expires_at, t.revoked_at, u.active'
            . ' FROM wf_api_tokens t JOIN wf_users u ON u.id = t.user_id'
            . ' JOIN wf_memberships m ON m.user_id = t.user_id AND m.workspace_id = t.workspace_id'
            . ' WHERE t.token_hash = ? LIMIT 1',
        );
        $query->execute([$hash]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'user' => (int) $row['user_id'],
            'workspace' => (int) $row['workspace_id'],
            'scopes' => (string) $row['scopes'],
            'expires' => \Wf\Security\Session::moment((string) $row['expires_at']),
            'revoked' => $row['revoked_at'] !== null,
            'active' => (int) $row['active'] === 1,
        ];
    }

    /** Segna l'ultimo uso di una chiave; una chiave revocata non torna attiva. */
    public function touch(int $id, int $now): void
    {
        $moment = gmdate('Y-m-d H:i:s', $now);
        $query = $this->pdo->prepare(
            'UPDATE wf_api_tokens SET last_used_at = :moment'
            . ' WHERE id = :id AND (last_used_at IS NULL OR last_used_at < :since) AND revoked_at IS NULL',
        );
        $query->execute(['moment' => $moment, 'id' => $id, 'since' => $moment]);
    }

    /** Riscrive l'impronta con la chiave dell'installazione in vigore, dopo un riconoscimento con una chiave ritirata. */
    public function rehash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE wf_api_tokens SET token_hash = :hash WHERE id = :id')
            ->execute(['hash' => $hash, 'id' => $id]);
    }

    /** Revoca ogni chiave creata da una persona e dice quante erano attive. */
    public function revokeAllOf(int $userId, int $now): int
    {
        $query = $this->pdo->prepare('UPDATE wf_api_tokens SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL');
        $query->execute([gmdate('Y-m-d H:i:s', $now), $userId]);

        return $query->rowCount();
    }

    /** Quante chiavi attive ha creato una persona. */
    public function activeOf(int $userId, int $now): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) FROM wf_api_tokens WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?',
        );
        $query->execute([$userId, gmdate('Y-m-d H:i:s', $now)]);

        return (int) $query->fetchColumn();
    }

    /** Revoca una chiave dello spazio e dice se c'era da revocare. */
    public function revoke(int $workspaceId, int $id, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_api_tokens SET revoked_at = :moment'
            . ' WHERE id = :id AND workspace_id = :workspace AND revoked_at IS NULL',
        );
        $query->execute(['moment' => gmdate('Y-m-d H:i:s', $now), 'id' => $id, 'workspace' => $workspaceId]);

        return $query->rowCount() === 1;
    }
}
