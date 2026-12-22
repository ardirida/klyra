<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Security\RecoveryCodes;
use Wf\Security\Session;

/**
 * Lo stato del secondo fattore di una persona e le scritture che lo cambiano.
 *
 * Codici e intervalli si consumano con condizioni dentro l'UPDATE; il segreto arriva già cifrato.
 */
final class SecondFactor
{
    /** Gli eventi nel registro delle azioni. */
    public const PROPOSE_EVENT = 'totp.propose';
    public const ARM_EVENT = 'totp.arm';
    public const DISARM_EVENT = 'totp.disarm';
    public const VERIFY_EVENT = 'totp.verify';
    public const RECOVERY_EVENT = 'totp.recovery';

    /** Lavora sulla connessione al database che riceve. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Lo stato del secondo fattore, o null se il conto non c'è o non è utilizzabile.
     *
     * @return array{secret: ?string, armed: bool, lastStep: ?int}|null
     */
    public function stateOf(int $userId): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT totp_secret, totp_confirmed_at, totp_last_step FROM wf_users'
            . ' WHERE id = ? AND active = 1 LIMIT 1',
        );
        $query->execute([$userId]);
        $row = $query->fetch();

        if (!is_array($row)) {
            return null;
        }

        $secret = $row['totp_secret'];
        $step = $row['totp_last_step'];

        return [
            'secret' => is_string($secret) && $secret !== '' ? $secret : null,
            'armed' => $row['totp_confirmed_at'] !== null,
            'lastStep' => $step === null ? null : (int) $step,
        ];
    }

    /** Registra un segreto proposto, solo se non ce n'è già uno in vigore, e dice se l'ha registrato. */
    public function propose(int $userId, string $sealed): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_users SET totp_secret = ?, totp_confirmed_at = NULL, totp_last_step = NULL'
            . ' WHERE id = ? AND active = 1 AND totp_confirmed_at IS NULL',
        );
        $query->execute([$sealed, $userId]);

        return $query->rowCount() === 1;
    }

    /**
     * Mette in vigore il segreto ed emette i codici di rientro, in una transazione.
     * Chi era esente torna sotto l'obbligo, così spegnerlo di nuovo lo riporta alla schermata che lo accende.
     *
     * @param list<string> $prints le impronte dei codici
     */
    public function arm(int $userId, int $step, int $now, array $prints): bool
    {
        $this->pdo->beginTransaction();

        try {
            $confirm = $this->pdo->prepare(
                'UPDATE wf_users SET totp_confirmed_at = ?, totp_last_step = ?, second_factor_waived_at = NULL'
                . ' WHERE id = ? AND active = 1 AND totp_secret IS NOT NULL AND totp_confirmed_at IS NULL',
            );
            $confirm->execute([Session::stamp($now), $step, $userId]);

            if ($confirm->rowCount() !== 1) {
                $this->pdo->rollBack();

                return false;
            }

            $this->replaceCodes($userId, $prints);
            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        return true;
    }

    /** Toglie il secondo fattore e i codici di rientro, in una transazione, e dice se c'era. */
    public function disarm(int $userId): bool
    {
        $this->pdo->beginTransaction();

        try {
            $clear = $this->pdo->prepare(
                'UPDATE wf_users SET totp_secret = NULL, totp_confirmed_at = NULL, totp_last_step = NULL'
                . ' WHERE id = ? AND active = 1 AND totp_secret IS NOT NULL',
            );
            $clear->execute([$userId]);

            if ($clear->rowCount() !== 1) {
                $this->pdo->rollBack();

                return false;
            }

            $this->replaceCodes($userId, []);
            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        return true;
    }

    /** Segna speso un intervallo e dice se è questa richiesta ad averlo speso. */
    public function spendStep(int $userId, int $step): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_users SET totp_last_step = ?'
            . ' WHERE id = ? AND active = 1 AND totp_confirmed_at IS NOT NULL'
            . ' AND (totp_last_step IS NULL OR totp_last_step < ?)',
        );
        $query->execute([$step, $userId, $step]);

        return $query->rowCount() === 1;
    }

    /** Consuma un codice di rientro della persona e dice se c'era. */
    public function spendRecovery(int $userId, string $print, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_recovery_codes SET used_at = ?'
            . ' WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
        );
        $query->execute([Session::stamp($now), $userId, $print]);

        return $query->rowCount() === 1;
    }

    /** Quanti codici di rientro restano. */
    public function remaining(int $userId): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) FROM wf_recovery_codes WHERE user_id = ? AND used_at IS NULL',
        );
        $query->execute([$userId]);

        return (int) $query->fetchColumn();
    }

    /**
     * Sostituisce i codici di rientro della persona, dentro la transazione di chi chiama.
     *
     * @param list<string> $prints
     */
    private function replaceCodes(int $userId, array $prints): void
    {
        $clear = $this->pdo->prepare('DELETE FROM wf_recovery_codes WHERE user_id = ?');
        $clear->execute([$userId]);

        if ($prints === []) {
            return;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO wf_recovery_codes (user_id, code_hash) VALUES (?, ?)',
        );

        foreach (array_slice($prints, 0, RecoveryCodes::BATCH_SIZE) as $print) {
            $insert->execute([$userId, $print]);
        }
    }
}
