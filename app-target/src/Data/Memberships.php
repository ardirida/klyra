<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Fields;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\Session;

/**
 * I membri di uno spazio: la lettura che apre ogni richiesta e le scritture sui membri.
 *
 * L'ultimo proprietario non si toglie. La proprietà con una scadenza vale come ruolo a tempo finché dura, poi come sola
 * lettura; quella senza scadenza è la sola che decide di chi è lo spazio, e la perde chi chiude il conto.
 */
final class Memberships extends WorkspaceRepository
{
    /** Gli eventi nel registro delle azioni. */
    public const JOIN_EVENT = 'member.join';
    public const ROLE_EVENT = 'member.role';
    public const REMOVE_EVENT = 'member.remove';
    public const REQUEST_EVENT = 'member.request';

    /** L'espressione del ruolo in vigore: quello scritto, o quello che vale prima e dopo la sua scadenza. */
    private const EFFECTIVE_ROLE = 'CASE WHEN m.role_expires_at IS NULL THEN m.role'
        . ' WHEN m.role_expires_at > :now THEN :deputy ELSE :fallback END';

    /** La condizione di chi possiede lo spazio senza scadenza. */
    private const LASTING_OWNER = 'm.role = \'' . Permissions::OWNER . '\' AND m.role_expires_at IS NULL';

    /** L'appartenenza di una persona all'inizio della richiesta; null vuol dire nessuno spazio. */
    public static function lookup(PDO $pdo, int $userId, int $now): ?Membership
    {
        $query = $pdo->prepare(
            'SELECT m.workspace_id, m.user_id, ' . self::EFFECTIVE_ROLE . ' AS role'
            . ' FROM wf_memberships m WHERE m.user_id = :person LIMIT 1',
        );
        $query->execute(['person' => $userId] + self::rolesAt($now));
        $row = $query->fetch();

        return is_array($row) ? Membership::fromRow($row) : null;
    }

    /**
     * I valori che l'espressione del ruolo in vigore aspetta.
     *
     * @return array{now: string, deputy: string, fallback: string}
     */
    private static function rolesAt(int $now): array
    {
        return ['now' => Session::stamp($now), 'deputy' => Permissions::DEPUTY, 'fallback' => Permissions::GUEST];
    }

    /**
     * I membri dello spazio, dal proprietario e poi dal più antico; agli ospiti manca l'indirizzo.
     *
     * @return list<array{id: int, user: int, name: string, email?: string, role: string, since: string, until: ?int, requested: ?int, closed: ?int}>
     */
    public function all(int $now): array
    {
        $this->permit(Permissions::MEMBERS_READ);

        $rows = $this->many(
            'SELECT m.id, m.user_id, ' . self::EFFECTIVE_ROLE . ' AS role, m.role_expires_at, m.access_requested_at,'
            . ' m.created_at, u.name, u.email, u.closed_at'
            . ' FROM wf_memberships m JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE m.workspace_id = :owner'
            . ' ORDER BY role = :first DESC, m.created_at, m.id',
            ['first' => Permissions::OWNER] + self::rolesAt($now),
        );

        $members = [];

        foreach ($rows as $row) {
            $members[] = (array) $this->delivered(Fields::MEMBERS, [
                'id' => (int) $row['id'],
                'user' => (int) $row['user_id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
                'since' => (string) $row['created_at'],
                'until' => self::momentOrNull($row['role_expires_at'], (string) $row['role']),
                'requested' => self::momentOrNull($row['access_requested_at']),
                'closed' => self::momentOrNull($row['closed_at']),
            ]);
        }

        return $members;
    }

    /** La scadenza del ruolo, solo finché il ruolo è ancora quello che scade. */
    private static function momentOrNull(mixed $stored, ?string $role = null): ?int
    {
        if (!is_string($stored) || $stored === '' || $role === Permissions::GUEST) {
            return null;
        }

        return Session::moment($stored);
    }

    /** Quanti membri ha lo spazio. */
    public function total(): int
    {
        $this->permit(Permissions::MEMBERS_READ);

        $row = $this->first('SELECT COUNT(*) AS total FROM wf_memberships WHERE workspace_id = :owner');

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Chi decide di chi è lo spazio: i proprietari senza scadenza e con il conto aperto, con nome e indirizzo.
     *
     * @return list<array{user: int, name: string, email: string}>
     */
    public function owners(): array
    {
        $this->permit(Permissions::MEMBERS_READ);

        $rows = $this->many(
            'SELECT m.user_id, u.name, u.email'
            . ' FROM wf_memberships m JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE m.workspace_id = :owner AND ' . self::LASTING_OWNER . ' AND u.closed_at IS NULL',
        );

        $owners = [];

        foreach ($rows as $row) {
            $owners[] = [
                'user' => (int) $row['user_id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
            ];
        }

        return $owners;
    }

    /** Il nome dello spazio, stringa vuota se non c'è. */
    public function workspaceName(): string
    {
        $this->permit(Permissions::MEMBERS_READ);

        $row = $this->first(
            'SELECT name FROM wf_workspaces WHERE id = :owner LIMIT 1',
        );

        return (string) ($row['name'] ?? '');
    }

    /** L'appartenenza di chi agisce, o null se è stato tolto. */
    public function own(): ?int
    {
        $this->permit(Permissions::MEMBERS_READ);

        $row = $this->first(
            'SELECT id FROM wf_memberships WHERE workspace_id = :owner AND user_id = :person LIMIT 1',
            ['person' => $this->actorId()],
        );

        return $row === null ? null : (int) $row['id'];
    }

    /**
     * Il ruolo di chi agisce, la sua scadenza e la domanda di scrivere, o null.
     *
     * @return array{role: string, until: ?int, requested: ?int}|null
     */
    public function status(int $now): ?array
    {
        $this->permit(Permissions::MEMBERS_READ);

        $row = $this->first(
            'SELECT ' . self::EFFECTIVE_ROLE . ' AS role, m.role_expires_at, m.access_requested_at'
            . ' FROM wf_memberships m WHERE m.workspace_id = :owner AND m.user_id = :person LIMIT 1',
            ['person' => $this->actorId()] + self::rolesAt($now),
        );

        if ($row === null) {
            return null;
        }

        return [
            'role' => (string) $row['role'],
            'until' => self::momentOrNull($row['role_expires_at'], (string) $row['role']),
            'requested' => self::momentOrNull($row['access_requested_at']),
        ];
    }

    /** Registra la domanda di poter scrivere e dice se è nuova. */
    public function requestAccess(int $now): bool
    {
        $this->permit(Permissions::MEMBERS_READ);

        return $this->sweep(
            'UPDATE wf_memberships m SET m.access_requested_at = :asked'
            . ' WHERE m.workspace_id = :owner AND m.user_id = :person AND m.access_requested_at IS NULL'
            . ' AND (' . self::EFFECTIVE_ROLE . ') = :reader',
            [
                'asked' => Session::stamp($now),
                'person' => $this->actorId(),
                'reader' => Permissions::GUEST,
            ] + self::rolesAt($now),
        ) === 1;
    }

    /**
     * Dà la proprietà a un altro membro o gliela toglie, e dice se è cambiata; l'ultimo proprietario resta.
     *
     * Nessuno decide il proprio ruolo, e chi ha chiuso il conto non riceve la proprietà: si porterebbe via lo spazio.
     *
     * @param ?int $until quando la proprietà finisce da sola, o null
     */
    public function changeRole(int $membershipId, string $role, int $expected, ?int $until = null): bool
    {
        $this->permit(Permissions::OWNERSHIP_WRITE);

        $expiry = $role === Permissions::OWNER && $until !== null ? Session::stamp($until) : null;

        return $this->atomic(function () use ($membershipId, $role, $expected, $expiry): bool {
            if ($this->lastOwner($membershipId)) {
                return false;
            }

            return $this->sweep(
                'UPDATE wf_memberships m JOIN wf_users u ON u.id = m.user_id AND u.closed_at IS NULL'
                . ' SET m.role = :role, m.role_expires_at = :until, m.access_requested_at = NULL, m.version = m.version + 1'
                . ' WHERE m.workspace_id = :owner AND m.id = :member AND m.version = :version AND m.user_id <> :actor',
                [
                    'role' => $role,
                    'until' => $expiry,
                    'member' => $membershipId,
                    'version' => $expected,
                    'actor' => $this->actorId(),
                ],
            ) === 1;
        }, true);
    }

    /** Toglie un membro e ne revoca le chiavi dell'API per lo spazio; l'ultimo proprietario resta. */
    public function remove(int $membershipId, int $now): bool
    {
        $this->permit(Permissions::MEMBERS_WRITE);

        return $this->atomic(function () use ($membershipId, $now): bool {
            if ($this->lastOwner($membershipId)) {
                return false;
            }

            $this->sweep(
                'UPDATE wf_api_tokens SET revoked_at = :moment'
                . ' WHERE workspace_id = :owner AND revoked_at IS NULL AND user_id ='
                . ' (SELECT m.user_id FROM wf_memberships m WHERE m.workspace_id = :space AND m.id = :member)',
                ['moment' => Session::stamp($now), 'space' => $this->ownerId(), 'member' => $membershipId],
            );

            return $this->sweep(
                'DELETE FROM wf_memberships WHERE workspace_id = :owner AND id = :member',
                ['member' => $membershipId],
            ) === 1;
        }, true);
    }

    /** Se l'appartenenza è l'ultima proprietaria dello spazio, con le righe bloccate. */
    private function lastOwner(int $membershipId): bool
    {
        $candidates = $this->many(
            'SELECT m.id FROM wf_memberships m JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE m.workspace_id = :owner AND ' . self::LASTING_OWNER . ' AND u.closed_at IS NULL',
        );

        $ids = array_map(static fn (array $candidate): int => (int) $candidate['id'], $candidates);
        $ids[] = $membershipId;
        $ids = array_values(array_unique($ids));
        sort($ids);

        $owners = [];

        foreach ($ids as $id) {
            $row = $this->first(
                'SELECT m.id FROM wf_memberships m'
                . ' WHERE m.workspace_id = :owner AND m.id = :member AND ' . self::LASTING_OWNER . ' FOR UPDATE',
                ['member' => $id],
            );

            if ($row !== null) {
                $owners[] = (int) $row['id'];
            }
        }

        return $owners === [$membershipId];
    }

    /**
     * La persona e il ruolo di un'appartenenza dello spazio, o null.
     *
     * @return array{user: int, role: string, version: int, name: string, until: ?int, requested: ?int, closed: ?int}|null
     */
    public function find(int $membershipId, int $now): ?array
    {
        $this->permit(Permissions::MEMBERS_READ);

        $row = $this->first(
            'SELECT m.user_id, ' . self::EFFECTIVE_ROLE . ' AS role, m.role_expires_at, m.access_requested_at,'
            . ' m.version, u.name, u.closed_at'
            . ' FROM wf_memberships m JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE m.workspace_id = :owner AND m.id = :member LIMIT 1',
            ['member' => $membershipId] + self::rolesAt($now),
        );

        if ($row === null) {
            return null;
        }

        return [
            'user' => (int) $row['user_id'],
            'role' => (string) $row['role'],
            'version' => (int) $row['version'],
            'name' => (string) $row['name'],
            'until' => self::momentOrNull($row['role_expires_at'], (string) $row['role']),
            'requested' => self::momentOrNull($row['access_requested_at']),
            'closed' => self::momentOrNull($row['closed_at']),
        ];
    }

    /**
     * Crea uno spazio con il fondatore come proprietario, dentro la transazione di chi chiama.
     *
     * @return int l'identificativo dello spazio
     */
    public static function found(PDO $pdo, int $userId, string $name): int
    {
        $insert = $pdo->prepare('INSERT INTO wf_workspaces (name) VALUES (?)');
        $insert->execute([$name]);

        $workspaceId = (int) $pdo->lastInsertId();

        $member = $pdo->prepare(
            'INSERT INTO wf_memberships (workspace_id, user_id, role) VALUES (?, ?, ?)',
        );
        $member->execute([$workspaceId, $userId, Permissions::OWNER]);

        return $workspaceId;
    }

    /**
     * Gli spazi che una persona possiede senza scadenza, e che si cancellano con lei.
     *
     * @return list<int>
     */
    public static function ownedBy(PDO $pdo, int $userId): array
    {
        $query = $pdo->prepare('SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = ? AND ' . self::LASTING_OWNER);
        $query->execute([$userId]);

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Cancella gli spazi di chi li possedeva e ha chiuso il conto oltre la finestra, prima delle persone.
     *
     * @param string $before l'istante limite delle chiusure
     * @return int quanti spazi sono stati cancellati
     */
    public static function purgeOwnedBy(PDO $pdo, string $before): int
    {
        $due = 'SELECT w.id FROM wf_workspaces w'
            . ' JOIN wf_memberships m ON m.workspace_id = w.id AND ' . self::LASTING_OWNER
            . ' JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE u.closed_at IS NOT NULL AND u.closed_at <= ?';

        $found = $pdo->prepare($due);
        $found->execute([$before]);
        $spaces = array_values(array_unique(array_map(intval(...), $found->fetchAll(PDO::FETCH_COLUMN))));

        self::emptySpaces($pdo, $spaces);

        $query = $pdo->prepare('DELETE FROM wf_workspaces WHERE id IN (SELECT id FROM (' . $due . ') AS due)');
        $query->execute([$before]);

        return $query->rowCount();
    }

    /**
     * Svuota gli spazi delle righe con denaro, nell'ordine imposto dalle chiavi, dichiarando ogni spazio.
     *
     * @param list<int> $spaces
     * @throws \RuntimeException se la connessione non sa dichiarare lo spazio
     */
    public static function emptySpaces(PDO $pdo, array $spaces): void
    {
        if ($spaces === []) {
            return;
        }

        if (!$pdo instanceof WorkspaceAware) {
            throw new \RuntimeException('Cancellazione di spazi su una connessione che non sa dichiarare lo spazio.');
        }

        $detach = $pdo->prepare('DELETE FROM wf_recurring_all WHERE workspace_id = ?');

        foreach ($spaces as $space) {
            $detach->execute([$space]);
            $pdo->useWorkspace($space);

            foreach (['wf_goals_own', 'wf_scenarios_own', 'wf_loans_own', 'wf_settings_own', 'wf_accounts_own'] as $door) {
                $removal = $pdo->prepare('DELETE FROM ' . $door . ' WHERE workspace_id = ?');
                $removal->execute([$space]);
            }
        }
    }

    /**
     * Aggiunge una persona allo spazio con un ruolo.
     *
     * @return int l'identificativo dell'appartenenza
     */
    public function join(int $userId, string $role): int
    {
        $this->permit(Permissions::MEMBERS_WRITE);

        Permissions::of($role);

        return $this->add(
            'INSERT INTO wf_memberships (workspace_id, user_id, role)'
            . ' VALUES (:owner, :person, :role)',
            ['person' => $userId, 'role' => $role],
        );
    }
}
