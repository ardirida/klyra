<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\Approval;
use Wf\Security\Permissions;
use Wf\Security\Session;

/**
 * Le richieste che aspettano il consenso di un secondo proprietario.
 *
 * Una sola richiesta viva per spazio, operazione e appartenenza; usata, la riga sparisce.
 */
final class Approvals extends WorkspaceRepository
{
    /** Gli eventi nel registro delle azioni. */
    public const REQUEST_EVENT = 'approval.request';
    public const GRANT_EVENT = 'approval.grant';
    public const WITHDRAW_EVENT = 'approval.withdraw';

    /** La forma di un identificativo di richiesta. */
    public const IDENTIFIER_SHAPE = '/^[1-9][0-9]{0,9}$/';

    /** Le colonne di una richiesta. */
    private const COLUMNS = 'id, operation, target, requested_by, expires_at, granted_by';

    /**
     * La richiesta viva, cioè non scaduta, per questa terna, o null.
     *
     * @return array{id: int, operation: string, target: int, requester: int, granter: ?int, expires: int}|null
     */
    public function live(string $operation, int $target, int $now): ?array
    {
        $this->permit(Permissions::APPROVALS_READ);

        return $this->liveRow($operation, $target, $now, false);
    }

    /**
     * Apre una richiesta o restituisce quella esistente, dicendo se è nuova.
     *
     * @return array{request: array{id: int, operation: string, target: int, requester: int, granter: ?int, expires: int}, fresh: bool}
     */
    public function open(string $operation, int $target, int $now): array
    {
        $this->permit(Permissions::APPROVALS_WRITE);

        $requester = $this->actorId();

        return $this->atomic(function () use ($operation, $target, $now, $requester): array {
            $this->sweep(
                'DELETE FROM wf_approvals_own'
                . ' WHERE workspace_id = :owner AND operation = :operation AND target = :subject'
                . ' AND expires_at <= :moment',
                ['operation' => $operation, 'subject' => $target, 'moment' => Session::stamp($now)],
            );

            $found = $this->liveRow($operation, $target, $now, true);

            if ($found !== null) {
                return ['request' => $found, 'fresh' => false];
            }

            $expires = Approval::expiryOf($now);

            $id = $this->add(
                'INSERT INTO wf_approvals_own'
                . ' (workspace_id, operation, target, requested_by, requested_at, expires_at)'
                . ' VALUES (:owner, :operation, :subject, :requester, :moment, :expires)',
                [
                    'operation' => $operation,
                    'subject' => $target,
                    'requester' => $requester,
                    'moment' => Session::stamp($now),
                    'expires' => Session::stamp($expires),
                ],
            );

            return [
                'request' => [
                    'id' => $id,
                    'operation' => $operation,
                    'target' => $target,
                    'requester' => $requester,
                    'granter' => null,
                    'expires' => $expires,
                ],
                'fresh' => true,
            ];
        }, true);
    }

    /** Concede una richiesta e dice se c'era da concedere; chi l'ha chiesta non può concederla, e concede solo chi possiede. */
    public function grant(int $requestId, int $now): bool
    {
        $this->permit(Permissions::OWNERSHIP_WRITE);

        $granter = $this->actorId();
        $moment = Session::stamp($now);

        return $this->sweep(
            'UPDATE wf_approvals_own'
            . ' SET granted_by = :granter, granted_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :request AND granted_at IS NULL'
            . ' AND requested_by <> :asker AND expires_at > :deadline',
            [
                'granter' => $granter,
                'asker' => $granter,
                'moment' => $moment,
                'deadline' => $moment,
                'request' => $requestId,
            ],
        ) === 1;
    }

    /** Toglie una richiesta, anche concessa, e dice se c'era. */
    public function withdraw(int $requestId): bool
    {
        $this->permit(Permissions::APPROVALS_WRITE);

        return $this->sweep(
            'DELETE FROM wf_approvals_own WHERE workspace_id = :owner AND id = :request',
            ['request' => $requestId],
        ) === 1;
    }

    /** Usa la richiesta concessa, una volta sola, e dice se c'era. */
    public function spend(string $operation, int $target, int $now): bool
    {
        $this->permit(Permissions::APPROVALS_WRITE);

        return $this->sweep(
            'DELETE FROM wf_approvals_own'
            . ' WHERE workspace_id = :owner AND operation = :operation AND target = :subject'
            . ' AND requested_by = :requester AND granted_at IS NOT NULL AND expires_at > :moment',
            [
                'operation' => $operation,
                'subject' => $target,
                'requester' => $this->actorId(),
                'moment' => Session::stamp($now),
            ],
        ) === 1;
    }

    /**
     * Le richieste vive dello spazio con i nomi delle persone coinvolte, dalla più vecchia.
     *
     * @return list<array{id: int, operation: string, target: int, requester: int, requesterName: string, granter: ?int, granterName: string, subjectName: string, expires: int, expiresAt: string}>
     */
    public function all(int $now): array
    {
        $this->permit(Permissions::APPROVALS_READ);

        $rows = $this->many(
            'SELECT a.id, a.operation, a.target, a.requested_by, a.expires_at, a.granted_by,'
            . ' asker.name AS requester_name, giver.name AS granter_name, subject.name AS subject_name'
            . ' FROM wf_approvals_own a'
            . ' JOIN wf_users asker ON asker.id = a.requested_by'
            . ' LEFT JOIN wf_users giver ON giver.id = a.granted_by'
            . ' JOIN wf_memberships m ON m.id = a.target'
            . ' JOIN wf_users subject ON subject.id = m.user_id'
            . ' WHERE a.workspace_id = :owner AND a.expires_at > :moment'
            . ' ORDER BY a.requested_at, a.id',
            ['moment' => Session::stamp($now)],
        );

        $requests = [];

        foreach ($rows as $row) {
            $requests[] = [
                'id' => (int) $row['id'],
                'operation' => (string) $row['operation'],
                'target' => (int) $row['target'],
                'requester' => (int) $row['requested_by'],
                'requesterName' => (string) $row['requester_name'],
                'granter' => $row['granted_by'] === null ? null : (int) $row['granted_by'],
                'granterName' => (string) ($row['granter_name'] ?? ''),
                'subjectName' => (string) $row['subject_name'],
                'expires' => Session::moment((string) $row['expires_at']),
                'expiresAt' => (string) $row['expires_at'],
            ];
        }

        return $requests;
    }

    /**
     * La richiesta viva per una terna, bloccata se chi chiama sta per scrivere.
     *
     * @return array{id: int, operation: string, target: int, requester: int, granter: ?int, expires: int}|null
     */
    private function liveRow(string $operation, int $target, int $now, bool $locked): ?array
    {
        $row = $this->first(
            'SELECT ' . self::COLUMNS . ' FROM wf_approvals_own'
            . ' WHERE workspace_id = :owner AND operation = :operation AND target = :subject'
            . ' AND expires_at > :moment LIMIT 1' . ($locked ? ' FOR UPDATE' : ''),
            ['operation' => $operation, 'subject' => $target, 'moment' => Session::stamp($now)],
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'operation' => (string) $row['operation'],
            'target' => (int) $row['target'],
            'requester' => (int) $row['requested_by'],
            'granter' => $row['granted_by'] === null ? null : (int) $row['granted_by'],
            'expires' => Session::moment((string) $row['expires_at']),
        ];
    }
}
