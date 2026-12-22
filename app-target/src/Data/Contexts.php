<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Security\Permissions;

/**
 * I dispositivi da cui una persona è già entrata, per avvisarla di un accesso nuovo.
 *
 * Si conserva l'impronta della stringa del browser, non l'indirizzo di rete.
 */
final class Contexts extends Repository
{
    /**
     * Registra il dispositivo e dice se è nuovo.
     *
     * @param string|null $agentPrint l'impronta della stringa del browser
     */
    public function remember(?string $agentPrint, int $now): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        if ($agentPrint === null) {
            return false;
        }

        $moment = gmdate('Y-m-d H:i:s', $now);

        return $this->sweep(
            'INSERT INTO wf_known_contexts (user_id, agent_hash, first_seen_at, last_seen_at)'
            . ' VALUES (:owner, :agent, :seen, :now)'
            . ' ON DUPLICATE KEY UPDATE last_seen_at = :again',
            ['agent' => $agentPrint, 'seen' => $moment, 'now' => $moment, 'again' => $moment],
        ) === 1;
    }

    /** Per quanti mesi si ricorda un dispositivo non più visto. */
    public const RETENTION_MONTHS = 24;

    /**
     * Toglie i dispositivi non visti da più mesi della finestra e dice quanti.
     *
     * @param int $months la finestra, in mesi
     */
    public static function forgetUnseen(\PDO $pdo, int $now, int $months): int
    {
        $query = $pdo->prepare(
            'DELETE FROM wf_known_contexts /* ogni proprietario */'
            . ' WHERE last_seen_at < CAST(? AS DATETIME) - INTERVAL ? MONTH'
        );
        $query->execute([gmdate('Y-m-d H:i:s', $now), $months]);

        return $query->rowCount();
    }

    /**
     * Quanti dispositivi la pulizia toglierebbe adesso.
     *
     * @param int $months la finestra, in mesi
     */
    public static function unseen(\PDO $pdo, int $now, int $months): int
    {
        $query = $pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_known_contexts /* ogni proprietario */'
            . ' WHERE last_seen_at < CAST(? AS DATETIME) - INTERVAL ? MONTH'
        );
        $query->execute([gmdate('Y-m-d H:i:s', $now), $months]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }
}
