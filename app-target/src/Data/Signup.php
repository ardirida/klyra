<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use RuntimeException;
use Throwable;
use Wf\Security\Permissions;
use Wf\Security\Session;

/**
 * La nascita di un conto e la conferma dell'indirizzo.
 *
 * Il conto nasce con l'indirizzo da confermare; un secondo invio non crea un altro conto.
 */
final class Signup
{
    /** Gli esiti di un invio. */
    public const CREATED = SignupOutcome::Created->value;
    public const RENEWED = SignupOutcome::Renewed->value;
    public const TAKEN = SignupOutcome::Taken->value;

    /** Gli eventi dei tre passi nel registro delle azioni. */
    public const CREATE_EVENT = 'signup.create';
    public const RENEW_EVENT = 'signup.renew';
    public const CONFIRM_EVENT = 'signup.confirm';
    public const CONSENT_EVENT = 'consent.grant';

    /** L'esenzione dal secondo fattore, decisa dal server e mai dal web. */
    public const WAIVE_EVENT = 'totp.waive';

    /** Riceve la connessione, il deposito dei collegamenti e il registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Tokens $tokens,
        private readonly EventLog $events,
    ) {
    }

    /**
     * Di chi è un indirizzo, o null se è libero. Un indirizzo appena lasciato resta del conto che può ancora tornarci.
     *
     * @return array{id: int, verified: bool}|null
     */
    public function lookup(string $email, int $now): ?array
    {
        $query = $this->pdo->prepare('SELECT id, email_verified_at FROM wf_users WHERE email = ? LIMIT 1');
        $query->execute([$email]);
        $row = $query->fetch();

        if (is_array($row)) {
            return ['id' => (int) $row['id'], 'verified' => $row['email_verified_at'] !== null];
        }

        $keeper = (new ReclaimPoints($this->pdo))->keeperOf($email, $now);

        return $keeper === null ? null : ['id' => $keeper, 'verified' => true];
    }

    /**
     * Crea un conto con tutto ciò che gli serve, in una transazione.
     *
     * @param array{email: string, name: string, hash: string}                     $person
     * @param array{purpose: string, document: string, hash: string, channel: string} $consent
     * @param array{print: string, type: string, expires: int}                     $link
     * @param int                                                                  $now
     * @return int l'identificativo del conto
     */
    public function create(array $person, array $consent, array $link, int $now): int
    {
        $this->pdo->beginTransaction();

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO wf_users (email, name, password_hash, active) VALUES (?, ?, ?, 1)',
            );
            $insert->execute([$person['email'], $person['name'], $person['hash']]);

            $userId = (int) $this->pdo->lastInsertId();

            self::foundSpace($this->pdo, $userId, $person['name']);
            $consentId = $this->writeConsent($userId, $consent, $now);
            $this->tokens->issue($userId, $link['type'], $link['print'], $link['expires']);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::CREATE_EVENT, EventLog::SUCCESS, $userId);
        $this->events->record(self::CONSENT_EVENT, EventLog::SUCCESS, $userId, $consentId);

        return $userId;
    }

    /**
     * Esenta dal secondo fattore il conto di un indirizzo, con l'indirizzo confermato e una password nuova.
     * Il conto che c'è già tiene dati e consenso; quello che non c'è nasce vuoto, nel proprio spazio.
     * Un conto con il secondo fattore già in vigore resta com'è.
     *
     * @param array{email: string, name: string, hash: string} $person
     * @return array{outcome: WaiverOutcome, user: ?int}
     */
    public function waive(array $person, int $now): array
    {
        $stamp = Session::stamp($now);
        $this->pdo->beginTransaction();

        try {
            $read = $this->pdo->prepare('SELECT id, totp_confirmed_at FROM wf_users WHERE email = ? FOR UPDATE');
            $read->execute([$person['email']]);
            $row = $read->fetch();

            if (is_array($row) && $row['totp_confirmed_at'] !== null) {
                $this->pdo->rollBack();
                $this->events->record(self::WAIVE_EVENT, EventLog::DENIED, (int) $row['id']);

                return ['outcome' => WaiverOutcome::Armed, 'user' => (int) $row['id']];
            }

            $outcome = is_array($row) ? WaiverOutcome::Restored : WaiverOutcome::Created;
            $userId = is_array($row)
                ? $this->restore((int) $row['id'], $person, $stamp)
                : $this->createWaived($person, $stamp);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $failure;
        }

        if ($outcome === WaiverOutcome::Created) {
            $this->events->record(self::CREATE_EVENT, EventLog::SUCCESS, $userId);
        }

        $this->events->record(self::WAIVE_EVENT, EventLog::SUCCESS, $userId);

        return ['outcome' => $outcome, 'user' => $userId];
    }

    /**
     * Crea il conto di chi accetta un invito, con l'indirizzo già confermato, ospite nello spazio che invita.
     *
     * @param array{email: string, name: string, hash: string}                    $person
     * @param array{purpose: string, document: string, hash: string, channel: string} $consent
     * @return int l'identificativo della persona
     */
    public function accept(array $person, array $consent, int $workspaceId, int $now): int
    {
        $this->pdo->beginTransaction();

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO wf_users (email, name, password_hash, active, email_verified_at)'
                . ' VALUES (?, ?, ?, 1, ?)',
            );
            $insert->execute([
                $person['email'],
                $person['name'],
                $person['hash'],
                Session::stamp($now),
            ]);

            $userId = (int) $this->pdo->lastInsertId();

            $member = $this->pdo->prepare(
                'INSERT INTO wf_memberships (workspace_id, user_id, role) VALUES (?, ?, ?)',
            );
            $member->execute([$workspaceId, $userId, Permissions::GUEST]);

            $consentId = $this->writeConsent($userId, $consent, $now);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::CREATE_EVENT, EventLog::SUCCESS, $userId);
        $this->events->record(self::CONSENT_EVENT, EventLog::SUCCESS, $userId, $consentId);

        return $userId;
    }

    /**
     * Riporta all'inizio un conto mai confermato: password nuova e collegamento nuovo.
     *
     * @param array{purpose: string, document: string, hash: string, channel: string} $consent
     * @param array{print: string, type: string, expires: int}                     $link
     * @return bool falso se nel frattempo il conto è stato confermato
     */
    public function renew(int $userId, string $passwordHash, array $consent, array $link, int $now): bool
    {
        $this->pdo->beginTransaction();

        try {
            $update = $this->pdo->prepare(
                'UPDATE wf_users SET password_hash = ? WHERE id = ? AND email_verified_at IS NULL',
            );
            $update->execute([$passwordHash, $userId]);

            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();

                return false;
            }

            $this->tokens->revoke($userId, $link['type']);
            $consentId = $this->writeConsent($userId, $consent, $now);
            $this->tokens->issue($userId, $link['type'], $link['print'], $link['expires']);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::RENEW_EVENT, EventLog::SUCCESS, $userId);
        $this->events->record(self::CONSENT_EVENT, EventLog::SUCCESS, $userId, $consentId);

        return true;
    }

    /** Conferma l'indirizzo con un collegamento valido e dice di chi era; null se non vale. */
    public function confirm(string $print, string $type, int $now): ?int
    {
        $this->pdo->beginTransaction();

        try {
            $userId = $this->tokens->claim($print, $type, $now);

            if ($userId === null) {
                $this->pdo->rollBack();
                $this->events->record(self::CONFIRM_EVENT, EventLog::DENIED);

                return null;
            }

            $update = $this->pdo->prepare(
                'UPDATE wf_users SET email_verified_at = ? WHERE id = ? AND email_verified_at IS NULL',
            );
            $update->execute([Session::stamp($now), $userId]);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::CONFIRM_EVENT, EventLog::SUCCESS, $userId);

        return $userId;
    }

    /** Dopo quanti secondi un conto non confermato viene tolto: sette giorni. */
    public const UNCONFIRMED_SECONDS = 7 * 86400;

    /** I conti non confermati con la finestra scaduta; i segnaposto sono nell'ordine di unconfirmedArguments(). */
    private const UNCONFIRMED_DUE = 'SELECT u.id FROM wf_users u'
        . ' WHERE u.email_verified_at IS NULL AND u.closed_at IS NULL'
        . ' AND u.created_at <= NOW() - INTERVAL ? SECOND'
        . ' AND EXISTS (SELECT 1 FROM wf_consents c WHERE c.user_id = u.id AND c.purpose = ?)'
        . ' AND NOT EXISTS (SELECT 1 FROM wf_tokens t WHERE t.user_id = u.id AND t.type = ?'
        . ' AND t.used_at IS NULL AND t.expires_at > ?)';

    /** Gli spazi fondati dai conti scaduti, quelli in cui la persona è l'unico membro. */
    private const UNCONFIRMED_SPACES = 'SELECT m.workspace_id FROM wf_memberships m WHERE m.role = ? AND m.user_id IN ('
        . self::UNCONFIRMED_DUE . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM wf_memberships o WHERE o.workspace_id = m.workspace_id AND o.user_id <> m.user_id)';

    /**
     * Toglie i conti mai confermati entro la finestra e gli spazi che avevano fondato.
     *
     * @param string $type    il tipo del collegamento di conferma
     * @param string $purpose lo scopo del consenso della registrazione
     * @return int quanti conti sono stati tolti
     */
    public static function purgeUnconfirmed(PDO $pdo, string $type, string $purpose, int $now): int
    {
        $arguments = self::unconfirmedArguments($type, $purpose, $now);
        $opened = !$pdo->inTransaction();

        if ($opened) {
            $pdo->beginTransaction();
        }

        try {
            $owned = $pdo->prepare(self::UNCONFIRMED_SPACES);
            $owned->execute(array_merge([Permissions::OWNER], $arguments));
            Memberships::emptySpaces($pdo, array_map(intval(...), $owned->fetchAll(PDO::FETCH_COLUMN)));

            $spaces = $pdo->prepare(
                'DELETE FROM wf_workspaces WHERE id IN (SELECT workspace_id FROM (' . self::UNCONFIRMED_SPACES . ') AS due)',
            );
            $spaces->execute(array_merge([Permissions::OWNER], $arguments));

            $people = $pdo->prepare(
                'DELETE FROM wf_users WHERE id IN (SELECT id FROM (' . self::UNCONFIRMED_DUE . ') AS due)',
            );
            $people->execute($arguments);
            $gone = $people->rowCount();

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

    /**
     * Quanti conti mai confermati la pulizia toglierebbe adesso.
     *
     * @param string $type    il tipo del collegamento di conferma
     * @param string $purpose lo scopo del consenso della registrazione
     */
    public static function pendingUnconfirmed(PDO $pdo, string $type, string $purpose, int $now): int
    {
        $query = $pdo->prepare('SELECT COUNT(*) AS total FROM (' . self::UNCONFIRMED_DUE . ') AS due');
        $query->execute(self::unconfirmedArguments($type, $purpose, $now));
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * I valori dei segnaposto, nell'ordine della condizione.
     *
     * @return list<int|string>
     */
    private static function unconfirmedArguments(string $type, string $purpose, int $now): array
    {
        return [self::UNCONFIRMED_SECONDS, $purpose, $type, Session::stamp($now)];
    }

    /**
     * Rimette a nuovo un conto senza secondo fattore in vigore: password nuova, indirizzo confermato, segreto proposto tolto.
     *
     * @param array{email: string, name: string, hash: string} $person
     */
    private function restore(int $userId, array $person, string $stamp): int
    {
        $update = $this->pdo->prepare(
            'UPDATE wf_users SET name = ?, password_hash = ?, password_changed_at = ?,'
            . ' email_verified_at = COALESCE(email_verified_at, ?),'
            . ' totp_secret = NULL, totp_last_step = NULL, second_factor_waived_at = ?'
            . ' WHERE id = ? AND totp_confirmed_at IS NULL',
        );
        $update->execute([$person['name'], $person['hash'], $stamp, $stamp, $stamp, $userId]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Il conto da esentare è cambiato durante la scrittura.');
        }

        return $userId;
    }

    /**
     * Crea un conto vuoto, esente e con l'indirizzo già confermato, nel proprio spazio.
     *
     * @param array{email: string, name: string, hash: string} $person
     */
    private function createWaived(array $person, string $stamp): int
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO wf_users (email, name, password_hash, active, email_verified_at, second_factor_waived_at)'
            . ' VALUES (?, ?, ?, 1, ?, ?)',
        );
        $insert->execute([$person['email'], $person['name'], $person['hash'], $stamp, $stamp]);

        $userId = (int) $this->pdo->lastInsertId();

        self::foundSpace($this->pdo, $userId, $person['name']);

        return $userId;
    }

    /** Fonda lo spazio di una persona, con le impostazioni predefinite, dentro la transazione di chi chiama. */
    public static function foundSpace(PDO $pdo, int $userId, string $name): void
    {
        $settings = $pdo->prepare('INSERT INTO wf_settings_all (workspace_id) VALUES (?)');
        $settings->execute([Memberships::found($pdo, $userId, $name)]);
    }

    /**
     * Scrive il consenso con l'impronta del testo accettato.
     *
     * @param array{purpose: string, document: string, hash: string, channel: string} $consent
     * @return int l'identificativo della riga
     */
    private function writeConsent(int $userId, array $consent, int $now): int
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_consents (user_id, purpose, document, text_hash, channel, granted_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        );
        $query->execute([
            $userId,
            $consent['purpose'],
            $consent['document'],
            $consent['hash'],
            $consent['channel'],
            Session::stamp($now),
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
