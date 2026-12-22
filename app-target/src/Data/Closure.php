<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Security\Permissions;
use Wf\Security\Session;
use Wf\Security\SessionStore;
use Wf\Security\Token;

/**
 * La chiusura di un conto, il suo annullamento e la cancellazione dopo la finestra.
 *
 * La cancellazione porta via anche gli spazi fondati; il registro delle azioni resta.
 */
final class Closure extends Repository
{
    /** Il tipo del collegamento che annulla una chiusura. */
    public const RESTORE_TYPE = Token::ACCOUNT_RESTORE;

    /** I giorni fra la chiusura e la cancellazione. */
    public const GRACE_DAYS = 30;

    /** I secondi di un giorno. */
    public const DAY_SECONDS = 86400;

    /** La finestra in secondi. */
    public const GRACE_SECONDS = self::GRACE_DAYS * self::DAY_SECONDS;

    /** Quanti giorni prima della cancellazione parte il promemoria. */
    public const REMINDER_DAYS = 7;

    /** L'evento del promemoria partito. */
    public const REMINDER_EVENT = 'account.remind';

    /** Riceve la persona che chiude il conto e i depositi di sessioni e collegamenti, che si chiudono con lui. */
    public function __construct(
        PDO $pdo,
        int $ownerId,
        string $role,
        private readonly SessionStore $sessions,
        private readonly Tokens $tokens,
    ) {
        parent::__construct($pdo, $ownerId, $role);
    }

    /**
     * Chiude il conto, registra il collegamento di annullamento e chiude le sessioni, in una transazione.
     *
     * @param string $print l'impronta del collegamento
     * @return bool se il conto è stato chiuso da questa chiamata
     */
    public function close(string $print, int $now): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->atomic(function () use ($print, $now): bool {
            $closed = $this->sweep(
                'UPDATE wf_users SET active = 0, closed_at = :moment'
                . ' WHERE id = :owner AND active = 1 AND closed_at IS NULL',
                ['moment' => Session::stamp($now)],
            ) === 1;

            if (!$closed) {
                return false;
            }

            $this->tokens->issue(
                $this->ownerId(),
                self::RESTORE_TYPE,
                $print,
                $now + self::GRACE_SECONDS,
            );

            $this->sessions->closeOthers($this->ownerId());

            return true;
        }, true);
    }

    /** Riapre un conto chiuso; il collegamento lo consuma chi chiama. */
    public function restore(): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->sweep(
            'UPDATE wf_users SET active = 1, closed_at = NULL, closure_reminded_at = NULL'
            . ' WHERE id = :owner AND closed_at IS NOT NULL',
        ) === 1;
    }

    /**
     * Cancella i conti con la finestra scaduta e dice quanti.
     *
     * @return int quante persone sono state cancellate
     */
    public static function purgeDue(PDO $pdo, int $now): int
    {
        $before = Session::stamp($now - self::GRACE_SECONDS);

        $next = $pdo->prepare(
            'SELECT closed_at FROM wf_users WHERE closed_at IS NOT NULL AND closed_at <= ?'
            . ' ORDER BY closed_at LIMIT 1'
        );
        $gone = 0;

        while (true) {
            $next->execute([$before]);
            $moment = $next->fetchColumn();
            $next->closeCursor();

            if (!is_string($moment)) {
                return $gone;
            }

            $removed = self::purgeUpTo($pdo, $moment);

            if ($removed === 0) {
                return $gone;
            }

            $gone += $removed;
        }
    }

    /**
     * Cancella in una transazione i conti chiusi fino a questo istante, con gli spazi fondati.
     *
     * @return int quante persone sono state cancellate
     */
    private static function purgeUpTo(PDO $pdo, string $before): int
    {
        $opened = !$pdo->inTransaction();

        if ($opened) {
            $pdo->beginTransaction();
        }

        try {
            Memberships::purgeOwnedBy($pdo, $before);

            $query = $pdo->prepare('DELETE FROM wf_users WHERE closed_at IS NOT NULL AND closed_at <= ?');
            $query->execute([$before]);
            $gone = $query->rowCount();

            if ($opened) {
                $pdo->commit();
            }
        } catch (Throwable $failure) {
            if ($opened && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $failure;
        }

        return $gone;
    }

    /** Quanti conti la cancellazione toglierebbe adesso. */
    public static function pendingDue(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_users WHERE closed_at IS NOT NULL AND closed_at <= ?'
        );
        $query->execute([Session::stamp($now - self::GRACE_SECONDS)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /** Il giorno in cui spariscono i dati di un conto chiuso. */
    public static function removalAt(int $closedAt): int
    {
        return $closedAt + self::GRACE_SECONDS;
    }

    /** Da quando può partire il promemoria della cancellazione. */
    public static function reminderAt(int $closedAt): int
    {
        return self::removalAt($closedAt) - self::REMINDER_DAYS * self::DAY_SECONDS;
    }

    /**
     * I conti chiusi che aspettano il promemoria, dal più vecchio, un lotto per volta.
     *
     * @return list<array{id: int, email: string, name: string, closedAt: int}>
     */
    public static function remindersDue(PDO $pdo, int $now, int $limit): array
    {
        $query = $pdo->prepare(
            'SELECT id, email, name, closed_at FROM wf_users'
            . ' WHERE closed_at IS NOT NULL AND closed_at <= ? AND closed_at > ? AND closure_reminded_at IS NULL'
            . ' ORDER BY closed_at, id LIMIT ?'
        );
        $query->bindValue(1, Session::stamp($now - self::GRACE_SECONDS + self::REMINDER_DAYS * self::DAY_SECONDS));
        $query->bindValue(2, Session::stamp($now - self::GRACE_SECONDS));
        $query->bindValue(3, max(1, $limit), PDO::PARAM_INT);
        $query->execute();
        $due = [];

        foreach ($query->fetchAll() as $row) {
            if (!is_array($row) || !is_numeric($row['id'] ?? null) || !is_string($row['closed_at'] ?? null)) {
                continue;
            }

            $due[] = [
                'id' => (int) $row['id'],
                'email' => is_string($row['email'] ?? null) ? $row['email'] : '',
                'name' => is_string($row['name'] ?? null) ? $row['name'] : '',
                'closedAt' => Session::moment($row['closed_at']),
            ];
        }

        return $due;
    }

    /**
     * Segna partito il promemoria, solo per la stessa chiusura e una volta sola.
     *
     * @return bool se il segno è stato scritto da questa chiamata
     */
    public static function markReminded(PDO $pdo, int $userId, int $closedAt, int $now): bool
    {
        $query = $pdo->prepare(
            'UPDATE wf_users SET closure_reminded_at = ?'
            . ' WHERE id = ? AND closed_at = ? AND closure_reminded_at IS NULL'
        );
        $query->execute([Session::stamp($now), $userId, Session::stamp($closedAt)]);

        return $query->rowCount() === 1;
    }
}
