<?php
declare(strict_types=1);

namespace Wf\Security;

use PDO;
use Wf\Core\AuditTrail;
use Wf\Domain\EmailAddress;

/**
 * Il riconoscimento di chi entra, con una sola risposta verso l'esterno.
 *
 * La derivazione si esegue sempre per intero, anche per un indirizzo sconosciuto: il tempo non dice quali conti esistono.
 */
final class Authentication
{
    public const GRANTED = AuthenticationResult::Granted->value;
    public const REFUSED = AuthenticationResult::Refused->value;

    /** I motivi del rifiuto: restano nel registro, verso il browser la risposta è una sola. */
    public const UNKNOWN = RefusalReason::Unknown->value;
    public const WRONG_PASSWORD = RefusalReason::WrongPassword->value;
    public const INACTIVE = RefusalReason::Inactive->value;
    public const UNVERIFIED = RefusalReason::Unverified->value;
    public const MALFORMED = RefusalReason::Malformed->value;
    public const PASSWORD_OFF = RefusalReason::PasswordOff->value;

    /** Larghezza della colonna dell'indirizzo. */
    public const EMAIL_MAX = EmailAddress::MAX_LENGTH;

    /** Evento del tentativo nel registro delle azioni. */
    public const EVENT = 'login.attempt';

    /** Evento della riderivazione silenziosa della password. */
    public const REHASH_EVENT = 'password.rehash';

    /** Evento dei due accessi che una persona sola non farebbe. */
    public const IMPOSSIBLE_EVENT = 'signin.impossible_travel';

    /** Sotto questa distanza due accessi da origini diverse non sono della stessa persona: cinque minuti. */
    public const IMPOSSIBLE_SECONDS = 300;

    /**
     * Riceve la connessione, il registro delle azioni, l'impronta civetta e il costo della derivazione.
     *
     * @param string             $decoyHash il bersaglio vero quando il conto non esiste
     * @param array<string, int> $cost
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditTrail $events,
        private readonly string $decoyHash,
        private readonly array $cost,
        private readonly Pepper $pepper,
    ) {
    }

    /** L'indirizzo normalizzato, o null: anche un ingresso malformato paga la derivazione. */
    public static function email(string $raw): ?string
    {
        $value = strtolower(trim($raw));

        if ($value === '' || strlen($value) > self::EMAIL_MAX) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) === false ? null : $value;
    }

    /** La parte prima della chiocciola, da confrontare con la password. */
    public static function localPart(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? $email : substr($email, 0, $at);
    }

    /**
     * Se due accessi vicini da origini diverse non possono essere della stessa persona.
     *
     * @param array{origin: ?string, seconds: int}|null $previous
     */
    public static function impossibleTravel(?array $previous, string $origin): bool
    {
        if ($previous === null || $origin === '') {
            return false;
        }

        $before = $previous['origin'];

        if ($before === null || $before === '' || $before === $origin) {
            return false;
        }

        return $previous['seconds'] >= 0 && $previous['seconds'] <= self::IMPOSSIBLE_SECONDS;
    }

    /**
     * Il motivo del rifiuto, o null se il tentativo passa. Pura: la password sbagliata viene per prima.
     *
     * @param array<string, mixed>|null $row
     */
    public static function reason(?array $row, bool $passwordMatches): ?string
    {
        if ($row === null) {
            return self::UNKNOWN;
        }

        if (!$passwordMatches) {
            return self::WRONG_PASSWORD;
        }

        if ((int) $row['active'] !== 1) {
            return self::INACTIVE;
        }

        if (($row['email_verified_at'] ?? null) === null) {
            return self::UNVERIFIED;
        }

        return ($row['password_disabled_at'] ?? null) === null ? null : self::PASSWORD_OFF;
    }

    /**
     * Il tentativo di accesso, con la sua unica risposta.
     *
     * @return array{outcome: string, reason: string, user: int|null}
     */
    public function attempt(string $rawEmail, string $password): array
    {
        if (!Password::withinLimit($password)) {
            return $this->refuse(self::MALFORMED, null);
        }

        $email = self::email($rawEmail);
        $row = $email === null ? null : $this->find($email);

        $target = $row === null ? $this->decoyHash : (string) $row['password_hash'];
        $matches = Password::verify($password, $target, $this->pepper);

        $reason = self::reason($row, $matches);
        $userId = $row === null ? null : (int) $row['id'];

        if ($reason !== null) {
            return $this->refuse($reason, $userId);
        }

        $this->refresh((int) $userId, $password, (string) $row['password_hash']);
        $this->events->record(self::EVENT, AuditTrail::SUCCESS, $userId);

        return ['outcome' => self::GRANTED, 'reason' => '', 'user' => $userId];
    }

    /**
     * Registra un accesso rifiutato e ne compone l'esito.
     *
     * @return array{outcome: string, reason: string, user: int|null}
     */
    private function refuse(string $reason, ?int $userId): array
    {
        $this->events->record(self::EVENT, AuditTrail::DENIED, $userId);

        return ['outcome' => self::REFUSED, 'reason' => $reason, 'user' => $userId];
    }

    /**
     * La persona con quell'indirizzo, oppure null.
     *
     * @return array<string, mixed>|null
     */
    private function find(string $email): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT id, password_hash, active, email_verified_at, password_disabled_at'
            . ' FROM wf_users WHERE email = ? LIMIT 1',
        );
        $query->execute([$email]);
        $row = $query->fetch();

        return is_array($row) ? $row : null;
    }

    /** Riscrive il valore se derivato con parametri superati: è l'unico momento con la password in chiaro. */
    private function refresh(int $userId, string $password, string $storedHash): void
    {
        if (!Password::needsRehash($storedHash, $this->cost, $this->pepper)) {
            return;
        }

        $query = $this->pdo->prepare('UPDATE wf_users SET password_hash = ? WHERE id = ?');
        $query->execute([Password::hash($password, $this->cost, $this->pepper), $userId]);

        $this->events->record(
            self::REHASH_EVENT,
            $query->rowCount() === 1 ? AuditTrail::SUCCESS : AuditTrail::FAILURE,
            $userId,
        );
    }
}
