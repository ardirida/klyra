<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Session;

/**
 * I collegamenti a uso singolo dei flussi a più passi.
 *
 * Si conserva solo l'impronta; il consumo è un'unica scrittura condizionata.
 */
final class Tokens
{
    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Registra un collegamento nuovo, dentro la transazione di chi chiama. */
    public function issue(int $userId, string $type, string $print, int $expiresAt): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_tokens (user_id, type, token_hash, expires_at) VALUES (?, ?, ?, ?)',
        );
        $query->execute([$userId, $type, $print, Session::stamp($expiresAt)]);
    }

    /** Consuma un collegamento e dice di chi era; null se inesistente, scaduto o già usato. */
    public function claim(string $print, string $type, int $now): ?int
    {
        $moment = Session::stamp($now);

        $update = $this->pdo->prepare(
            'UPDATE wf_tokens SET used_at = ?'
            . ' WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ?',
        );
        $update->execute([$moment, $print, $type, $moment]);

        if ($update->rowCount() !== 1) {
            return null;
        }

        $read = $this->pdo->prepare('SELECT user_id FROM wf_tokens WHERE token_hash = ? LIMIT 1');
        $read->execute([$print]);
        $row = $read->fetch();

        return is_array($row) ? (int) $row['user_id'] : null;
    }

    /** Di chi è un collegamento valido, senza consumarlo, o null. */
    public function holderOf(string $print, string $type, int $now): ?int
    {
        $query = $this->pdo->prepare(
            'SELECT user_id FROM wf_tokens'
            . ' WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ? LIMIT 1',
        );
        $query->execute([$print, $type, Session::stamp($now)]);
        $row = $query->fetch();

        return is_array($row) ? (int) $row['user_id'] : null;
    }

    /** Quanti collegamenti scaduti la pulizia toglierebbe adesso. */
    public function pending(int $now): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) AS total FROM wf_tokens WHERE expires_at <= ?');
        $query->execute([Session::stamp($now)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie i collegamenti scaduti, usati o no.
     *
     * @return int quante righe sono sparite
     */
    public function purge(int $now): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_tokens WHERE expires_at <= ? LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );
        $stamp = Session::stamp($now);

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $stamp): int {
            $query->execute([$stamp]);

            return $query->rowCount();
        });
    }

    /** Toglie i collegamenti ancora validi di una persona per un passo: vale solo l'ultimo. */
    public function revoke(int $userId, string $type): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_tokens WHERE user_id = ? AND type = ? AND used_at IS NULL',
        );
        $query->execute([$userId, $type]);

        return $query->rowCount();
    }
}
