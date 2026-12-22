<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Permissions;
use Wf\Security\Session;

/**
 * Gli inviti a entrare in uno spazio.
 *
 * Si conserva l'impronta del collegamento; scaduto, ritirato e accettato sono condizioni del riscatto.
 */
final class Invitations extends WorkspaceRepository
{
    /** Gli eventi nel registro delle azioni. */
    public const SEND_EVENT = 'invitation.send';
    public const REVOKE_EVENT = 'invitation.revoke';
    public const ACCEPT_EVENT = 'invitation.accept';

    /** Quanto dura un invito: sette giorni. */
    public const LIFETIME_SECONDS = 604800;

    /** Quanti inviti manda uno spazio in un giorno, contando quelli ritirati: la loro lettera è già partita. */
    public const DAILY_MAX = 20;

    /** I secondi di un giorno. */
    private const DAY_SECONDS = 86400;

    /** La condizione di un invito ancora buono: chi l'ha mandato governa ancora lo spazio, e ha il conto aperto. */
    private const INVITER_STANDS = 'EXISTS (SELECT 1 FROM wf_memberships m JOIN wf_users g ON g.id = m.user_id'
        . ' WHERE m.workspace_id = i.workspace_id AND m.user_id = i.invited_by AND m.role = \'' . Permissions::OWNER . '\''
        . ' AND (m.role_expires_at IS NULL OR m.role_expires_at > :instant) AND g.closed_at IS NULL)';

    /** Perché un altro invito adesso non può partire, o null se può. */
    public function obstacle(int $now): ?InvitationObstacle
    {
        $this->permit(Permissions::MEMBERS_WRITE);

        $counts = $this->first(
            'SELECT (SELECT COUNT(*) FROM wf_memberships WHERE workspace_id = :owner)'
            . ' + COALESCE(SUM(accepted_at IS NULL AND revoked_at IS NULL AND expires_at > :moment), 0) AS seats,'
            . ' COALESCE(SUM(created_at > :yesterday), 0) AS today'
            . ' FROM wf_invitations WHERE workspace_id = :space',
            [
                'moment' => Session::stamp($now),
                'yesterday' => Session::stamp($now - self::DAY_SECONDS),
                'space' => $this->ownerId(),
            ],
        );

        return match (true) {
            (int) ($counts['seats'] ?? 0) >= Page::MAX_SIZE => InvitationObstacle::Full,
            (int) ($counts['today'] ?? 0) >= self::DAILY_MAX => InvitationObstacle::Daily,
            default => null,
        };
    }

    /**
     * Gli inviti ancora in attesa, con chi li ha mandati.
     *
     * @return list<array{id: int, email: string, inviter: string, expires: string}>
     */
    public function pending(int $now): array
    {
        $this->permit(Permissions::MEMBERS_READ);

        $rows = $this->many(
            'SELECT i.id, i.email, u.name AS inviter, i.expires_at'
            . ' FROM wf_invitations i JOIN wf_users u ON u.id = i.invited_by'
            . ' WHERE i.workspace_id = :owner AND i.accepted_at IS NULL AND i.revoked_at IS NULL'
            . ' AND i.expires_at > :moment AND ' . self::INVITER_STANDS . ' ORDER BY i.created_at, i.id',
            ['moment' => Session::stamp($now), 'instant' => Session::stamp($now)],
        );

        $pending = [];

        foreach ($rows as $row) {
            $pending[] = [
                'id' => (int) $row['id'],
                'email' => (string) $row['email'],
                'inviter' => (string) $row['inviter'],
                'expires' => (string) $row['expires_at'],
            ];
        }

        return $pending;
    }

    /**
     * Invita un indirizzo come ospite, ritirando l'invito precedente, e restituisce l'identificativo del nuovo.
     * Proprietari si diventa dopo, dall'elenco dei membri.
     */
    public function send(string $email, string $print, int $now): int
    {
        $this->permit(Permissions::MEMBERS_WRITE);

        return $this->atomic(function () use ($email, $print, $now): int {
            $this->sweep(
                'UPDATE wf_invitations SET revoked_at = :moment'
                . ' WHERE workspace_id = :owner AND email = :address'
                . ' AND accepted_at IS NULL AND revoked_at IS NULL',
                ['moment' => Session::stamp($now), 'address' => $email],
            );

            return $this->add(
                'INSERT INTO wf_invitations (workspace_id, email, role, token_hash, invited_by, expires_at)'
                . ' VALUES (:owner, :address, :role, :print, :inviter, :expires)',
                [
                    'address' => $email,
                    'role' => Permissions::GUEST,
                    'print' => $print,
                    'inviter' => $this->actorId(),
                    'expires' => Session::stamp($now + self::LIFETIME_SECONDS),
                ],
            );
        }, true);
    }

    /** Ritira un invito in attesa e dice se c'era; uno accettato non si ritira. */
    public function revoke(int $invitationId, int $now): bool
    {
        $this->permit(Permissions::MEMBERS_WRITE);

        return $this->sweep(
            'UPDATE wf_invitations SET revoked_at = :moment'
            . ' WHERE workspace_id = :owner AND id = :invitation'
            . ' AND accepted_at IS NULL AND revoked_at IS NULL',
            ['moment' => Session::stamp($now), 'invitation' => $invitationId],
        ) === 1;
    }

    /**
     * L'invito aperto da un collegamento, o null; porta il nome di chi ha invitato.
     *
     * @return array{id: int, workspace: int, email: string, space: string, inviter: string}|null
     */
    public static function open(PDO $pdo, string $print, int $now): ?array
    {
        $query = $pdo->prepare(
            'SELECT i.id, i.workspace_id, i.email, w.name, u.name AS inviter'
            . ' FROM wf_invitations i JOIN wf_workspaces w ON w.id = i.workspace_id'
            . ' JOIN wf_users u ON u.id = i.invited_by'
            . ' WHERE i.token_hash = :print AND i.accepted_at IS NULL AND i.revoked_at IS NULL'
            . ' AND i.expires_at > :moment AND ' . self::INVITER_STANDS . ' LIMIT 1',
        );
        $query->execute(['print' => $print, 'moment' => Session::stamp($now), 'instant' => Session::stamp($now)]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'workspace' => (int) $row['workspace_id'],
            'email' => (string) $row['email'],
            'space' => (string) $row['name'],
            'inviter' => (string) $row['inviter'],
        ];
    }

    /** Segna un invito come usato e dice se era ancora valido. */
    public static function consume(PDO $pdo, int $invitationId, int $now): bool
    {
        $moment = Session::stamp($now);
        $query = $pdo->prepare(
            'UPDATE wf_invitations i SET i.accepted_at = :accepted'
            . ' WHERE i.id = :invitation AND i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > :moment'
            . ' AND ' . self::INVITER_STANDS,
        );
        $query->execute(['accepted' => $moment, 'invitation' => $invitationId, 'moment' => $moment, 'instant' => $moment]);

        return $query->rowCount() === 1;
    }

    /** Toglie gli inviti scaduti e dice quanti. */
    public static function purgeExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('DELETE FROM wf_invitations WHERE expires_at <= ?');
        $query->execute([Session::stamp($now)]);

        return $query->rowCount();
    }

    /** Quanti inviti la pulizia toglierebbe adesso. */
    public static function pendingExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_invitations WHERE expires_at <= ?');
        $query->execute([Session::stamp($now)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }
}
