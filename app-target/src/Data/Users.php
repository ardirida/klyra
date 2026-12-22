<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use RuntimeException;
use Wf\Core\Language;
use Wf\Security\SessionStore;
use Wf\View\AfterSave;
use Wf\View\Board;
use Wf\View\Preferences;

/**
 * Letture e scritture sulla riga della persona, fuori dall'autenticazione.
 *
 * Lingua, tema, sessioni e uscita dopo il salvataggio sono della persona; contrasto ed effetti del dispositivo.
 */
final class Users
{
    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Il nome della persona, stringa vuota se il conto non c'è più. */
    public function nameOf(int $userId): string
    {
        $query = $this->pdo->prepare('SELECT name FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return is_array($row) ? (string) $row['name'] : '';
    }

    /** Scrive il nome della persona, già ripulito. */
    public function chooseName(int $userId, string $name): void
    {
        $query = $this->pdo->prepare('UPDATE wf_users SET name = ? WHERE id = ?');
        $query->execute([$name, $userId]);
    }

    /** La password derivata della persona, o null se il conto non c'è più. */
    public function credentialOf(int $userId): ?string
    {
        $query = $this->pdo->prepare('SELECT password_hash FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return is_array($row) ? (string) $row['password_hash'] : null;
    }

    /** Scrive la password nuova con il suo istante e dice se l'ha scritta; zero righe vuol dire conto non utilizzabile. */
    public function changePassword(int $userId, string $passwordHash, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_users SET password_hash = ?, password_changed_at = ?'
            . ' WHERE id = ? AND active = 1 AND email_verified_at IS NOT NULL',
        );
        $query->execute([$passwordHash, gmdate('Y-m-d H:i:s', $now), $userId]);

        return $query->rowCount() === 1;
    }

    /** Se la persona ha spento la password ed entra solo con le chiavi del dispositivo. */
    public function passwordDisabled(int $userId): bool
    {
        $query = $this->pdo->prepare('SELECT password_disabled_at FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return is_array($row) && $row['password_disabled_at'] !== null;
    }

    /** Spegne la password e dice se l'ha spenta adesso; la password derivata resta. */
    public function disablePassword(int $userId, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_users SET password_disabled_at = ?'
            . ' WHERE id = ? AND active = 1 AND password_disabled_at IS NULL',
        );
        $query->execute([gmdate('Y-m-d H:i:s', $now), $userId]);

        return $query->rowCount() === 1;
    }

    /** Riaccende la password e dice se era spenta. */
    public function enablePassword(int $userId): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_users SET password_disabled_at = NULL'
            . ' WHERE id = ? AND active = 1 AND password_disabled_at IS NOT NULL',
        );
        $query->execute([$userId]);

        return $query->rowCount() === 1;
    }

    /** L'indirizzo della persona, stringa vuota se il conto non c'è più. */
    public function emailOf(int $userId): string
    {
        $query = $this->pdo->prepare('SELECT email FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return is_array($row) ? (string) $row['email'] : '';
    }

    /** La lingua della persona, o quella di partenza se il conto non c'è più. */
    public function languageOf(int $userId): string
    {
        $query = $this->pdo->prepare('SELECT language FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();
        $language = is_array($row) ? (string) $row['language'] : '';

        return Language::normalise($language);
    }

    /**
     * Il tema scelto, o il predefinito; un valore sconosciuto vale come non scelto.
     *
     * @return array<string, string>
     */
    public function appearanceOf(int $userId): array
    {
        $query = $this->pdo->prepare('SELECT theme FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();
        $appearance = [];

        foreach (Preferences::PROFILE_FIELDS as $field) {
            $stored = is_array($row) ? (string) $row[$field] : null;
            $appearance[$field] = $stored !== null && in_array($stored, Preferences::VALUES[$field], true)
                ? $stored
                : Preferences::FALLBACK[$field];
        }

        return $appearance;
    }

    /** Scrive il tema scelto. */
    public function chooseAppearance(int $userId, string $theme): void
    {
        $query = $this->pdo->prepare('UPDATE wf_users SET theme = ? WHERE id = ?');
        $query->execute([$theme, $userId]);
    }

    /** Quante sessioni la persona può tenere aperte, riportato dentro i limiti. */
    public function sessionLimitOf(int $userId): int
    {
        $query = $this->pdo->prepare('SELECT max_sessions FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return SessionStore::DEFAULT_LIMIT;
        }

        return max(SessionStore::MIN_LIMIT, min(SessionStore::MAX_LIMIT, (int) $row['max_sessions']));
    }

    /**
     * Scrive quante sessioni si tengono aperte.
     *
     * @throws RuntimeException se il valore è fuori dai limiti
     */
    public function chooseSessionLimit(int $userId, int $limit): void
    {
        if ($limit < SessionStore::MIN_LIMIT || $limit > SessionStore::MAX_LIMIT) {
            throw new RuntimeException('Tetto di sessioni fuori dagli estremi dichiarati: ' . $limit . '.');
        }

        $query = $this->pdo->prepare('UPDATE wf_users SET max_sessions = ? WHERE id = ?');
        $query->execute([$limit, $userId]);
    }

    /** Dove andare dopo il salvataggio di un movimento: l'ultima scelta o il predefinito. */
    public function afterSaveOf(int $userId): string
    {
        $query = $this->pdo->prepare('SELECT after_save FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return AfterSave::normalise(is_array($row) ? (string) $row['after_save'] : null);
    }

    /** Ricorda dove andare dopo il salvataggio. */
    public function chooseAfterSave(int $userId, string $choice): void
    {
        $query = $this->pdo->prepare('UPDATE wf_users SET after_save = ? WHERE id = ?');
        $query->execute([$choice, $userId]);
    }

    /**
     * L'ordine dei riquadri del quadro, sempre completo.
     *
     * @return list<string>
     */
    public function boardOrderOf(int $userId): array
    {
        $query = $this->pdo->prepare('SELECT board_order FROM wf_users WHERE id = ? LIMIT 1');
        $query->execute([$userId]);
        $row = $query->fetch();

        return Board::order(is_array($row) ? (string) $row['board_order'] : '');
    }

    /**
     * Ricorda l'ordine dei riquadri.
     *
     * @param list<string> $order
     *
     * @throws RuntimeException se l'ordine non nomina ogni riquadro una volta sola
     */
    public function chooseBoardOrder(int $userId, array $order): void
    {
        $expected = Board::DECLARED;
        $found = $order;
        sort($expected);
        sort($found);

        if ($found !== $expected) {
            throw new RuntimeException('Ordine dei riquadri incompleto o con nomi non dichiarati.');
        }

        $query = $this->pdo->prepare('UPDATE wf_users SET board_order = ? WHERE id = ?');
        $query->execute([Board::value($order), $userId]);
    }
}
