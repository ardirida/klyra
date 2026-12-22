<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Security\Session;

/**
 * Com'era un conto prima che cambiassero le sue difese, e il modo di tornarci.
 *
 * Vale settantadue ore. Tornare a un punto toglie quelli nati dopo: appartengono alla storia che si annulla, e i loro
 * collegamenti sono arrivati a chi l'ha scritta.
 */
final class ReclaimPoints
{
    /** L'evento del ritorno nel registro delle azioni. */
    public const RESTORE_EVENT = 'account.reclaim';

    /** Per quanto si può tornare indietro: settantadue ore. */
    public const WINDOW_SECONDS = 259200;

    /** Il separatore fra le impronte dei codici di rientro. */
    private const SEPARATOR = ',';

    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Com'è il conto adesso, con la riga bloccata fino alla fine della transazione; null se non è utilizzabile.
     * Un segreto proposto e mai confermato non è una difesa, quindi non entra.
     *
     * @return array{user: int, email: string, name: string, secret: ?string, confirmed: ?string, waived: ?string, codes: list<string>, passkey: int}|null
     */
    public function capture(int $userId): ?array
    {
        $person = $this->pdo->prepare(
            'SELECT email, name, totp_secret, totp_confirmed_at, second_factor_waived_at FROM wf_users'
            . ' WHERE id = ? AND active = 1 LIMIT 1 FOR UPDATE',
        );
        $person->execute([$userId]);
        $row = $person->fetch();

        if (!is_array($row)) {
            return null;
        }

        $codes = $this->pdo->prepare('SELECT code_hash FROM wf_recovery_codes WHERE user_id = ? AND used_at IS NULL');
        $codes->execute([$userId]);

        $passkey = $this->pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM wf_passkeys WHERE user_id = ?');
        $passkey->execute([$userId]);

        return [
            'user' => $userId,
            'email' => (string) $row['email'],
            'name' => (string) $row['name'],
            'secret' => $row['totp_confirmed_at'] === null ? null : (string) $row['totp_secret'],
            'confirmed' => $row['totp_confirmed_at'] === null ? null : (string) $row['totp_confirmed_at'],
            'waived' => $row['second_factor_waived_at'] === null ? null : (string) $row['second_factor_waived_at'],
            'codes' => array_map(strval(...), $codes->fetchAll(PDO::FETCH_COLUMN)),
            'passkey' => (int) $passkey->fetchColumn(),
        ];
    }

    /**
     * Conserva lo stato letto prima del cambio, con l'impronta del collegamento che lo ripristina.
     *
     * @param array{user: int, email: string, name: string, secret: ?string, confirmed: ?string, waived: ?string, codes: list<string>, passkey: int} $before
     */
    public function keep(array $before, string $print, int $now): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_reclaim_points (user_id, token_hash, email, totp_secret, totp_confirmed_at,'
            . ' second_factor_waived_at, recovery_codes, latest_passkey, created_at, expires_at)'
            . ' VALUES (:user, :print, :email, :secret, :confirmed, :waived, :codes, :passkey, :moment, :expires)',
        );
        $query->execute([
            'user' => $before['user'],
            'print' => $print,
            'email' => $before['email'],
            'secret' => $before['secret'],
            'confirmed' => $before['confirmed'],
            'waived' => $before['waived'],
            'codes' => $before['codes'] === [] ? null : implode(self::SEPARATOR, $before['codes']),
            'passkey' => $before['passkey'],
            'moment' => Session::stamp($now),
            'expires' => Session::stamp($now + self::WINDOW_SECONDS),
        ]);
    }

    /** Di chi è un punto ancora valido, senza tornarci, o null. */
    public function holderOf(string $print, int $now): ?int
    {
        $query = $this->pdo->prepare('SELECT user_id FROM wf_reclaim_points WHERE token_hash = ? AND expires_at > ? LIMIT 1');
        $query->execute([$print, Session::stamp($now)]);
        $holder = $query->fetchColumn();

        return $holder === false ? null : (int) $holder;
    }

    /** Di quale conto resta un indirizzo appena lasciato, finché quel conto può tornarci; null se è libero. */
    public function keeperOf(string $email, int $now): ?int
    {
        $query = $this->pdo->prepare('SELECT user_id FROM wf_reclaim_points WHERE email = ? AND expires_at > ? LIMIT 1');
        $query->execute([$email, Session::stamp($now)]);
        $keeper = $query->fetchColumn();

        return $keeper === false ? null : (int) $keeper;
    }

    /**
     * Riporta il conto a un punto, dentro la transazione di chi chiama, e dice di chi era; null se il punto non vale.
     *
     * Tornano indirizzo, secondo fattore e codici di rientro. La password di adesso la conosce chi ha fatto il cambio,
     * quindi al suo posto entra una derivazione che nessuno sa aprire. Un conto chiuso nel frattempo si riapre.
     *
     * @param string $sealed la derivazione di una password che nessuno conosce
     */
    public function restore(string $print, string $sealed, int $now): ?int
    {
        $find = $this->pdo->prepare(
            'SELECT id, user_id, email, totp_secret, totp_confirmed_at, second_factor_waived_at, recovery_codes, latest_passkey'
            . ' FROM wf_reclaim_points WHERE token_hash = ? AND expires_at > ? LIMIT 1 FOR UPDATE',
        );
        $find->execute([$print, Session::stamp($now)]);
        $point = $find->fetch();

        if (!is_array($point)) {
            return null;
        }

        $userId = (int) $point['user_id'];

        // L'ultimo intervallo speso resta solo se il segreto è lo stesso, altrimenti un codice già usato tornerebbe buono.
        $this->run(
            'UPDATE wf_users SET totp_last_step = IF(totp_secret <=> :current, totp_last_step, NULL), totp_secret = :secret,'
            . ' totp_confirmed_at = :confirmed, second_factor_waived_at = :waived, email = :email, pending_email = NULL,'
            . ' password_hash = :sealed, password_changed_at = :moment, password_disabled_at = NULL,'
            . ' active = 1, closed_at = NULL, closure_reminded_at = NULL WHERE id = :user',
            [
                'current' => $point['totp_secret'],
                'secret' => $point['totp_secret'],
                'confirmed' => $point['totp_confirmed_at'],
                'waived' => $point['second_factor_waived_at'],
                'email' => $point['email'],
                'sealed' => $sealed,
                'moment' => Session::stamp($now),
                'user' => $userId,
            ],
        );

        $this->run('DELETE FROM wf_recovery_codes WHERE user_id = ?', [$userId]);

        foreach (explode(self::SEPARATOR, (string) $point['recovery_codes']) as $code) {
            if ($code !== '') {
                $this->run('INSERT INTO wf_recovery_codes (user_id, code_hash) VALUES (?, ?)', [$userId, $code]);
            }
        }

        $this->run('DELETE FROM wf_passkeys WHERE user_id = ? AND id > ?', [$userId, (int) $point['latest_passkey']]);
        $this->run('DELETE FROM wf_tokens WHERE user_id = ? AND used_at IS NULL', [$userId]);
        $this->run('DELETE FROM wf_reclaim_points WHERE user_id = ? AND id >= ?', [$userId, (int) $point['id']]);

        return $userId;
    }

    /** Toglie i punti scaduti e dice quanti. */
    public static function purgeExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('DELETE FROM wf_reclaim_points WHERE expires_at <= ?');
        $query->execute([Session::stamp($now)]);

        return $query->rowCount();
    }

    /** Quanti punti la pulizia toglierebbe adesso. */
    public static function pendingExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('SELECT COUNT(*) FROM wf_reclaim_points WHERE expires_at <= ?');
        $query->execute([Session::stamp($now)]);

        return (int) $query->fetchColumn();
    }

    /**
     * Esegue una scrittura del ritorno.
     *
     * @param array<int|string, mixed> $values
     */
    private function run(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }
}
