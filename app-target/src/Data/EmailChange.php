<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Core\ConflictError;
use Wf\Security\Permissions;
use Wf\Security\Token;

/**
 * Il cambio dell'indirizzo di posta, in due passi: la richiesta e la conferma dalla casella nuova.
 */
final class EmailChange extends Repository
{
    /** Il tipo del collegamento che conferma. */
    public const CONFIRM_TYPE = Token::EMAIL_CHANGE;

    /** Quanto vale la richiesta: settantadue ore. */
    public const WINDOW_SECONDS = 259200;

    /** Riceve la persona che cambia indirizzo e il deposito dei collegamenti che lo confermano. */
    public function __construct(
        PDO $pdo,
        int $ownerId,
        string $role,
        private readonly Tokens $tokens,
    ) {
        parent::__construct($pdo, $ownerId, $role);
    }

    /**
     * Scrive l'indirizzo chiesto e il collegamento che lo conferma; una richiesta nuova sostituisce la precedente.
     *
     * @param string $print l'impronta del collegamento
     */
    public function request(string $email, string $print, int $now): void
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        $this->atomic(function () use ($email, $print, $now): void {
            $this->tokens->revoke($this->ownerId(), self::CONFIRM_TYPE);

            $this->sweep(
                'UPDATE wf_users SET pending_email = :pending WHERE id = :owner',
                ['pending' => $email],
            );

            $this->tokens->issue($this->ownerId(), self::CONFIRM_TYPE, $print, $now + self::WINDOW_SECONDS);
        }, true);
    }

    /** L'indirizzo in attesa di conferma, o null. */
    public function pending(): ?string
    {
        $this->permit(Permissions::ACCOUNT_READ);

        $row = $this->first('SELECT pending_email FROM wf_users WHERE id = :owner LIMIT 1');
        $pending = $row === null ? null : $row['pending_email'];

        return is_string($pending) && $pending !== '' ? $pending : null;
    }

    /**
     * Mette in vigore l'indirizzo chiesto e restituisce il vecchio, o null se non ce n'era uno in attesa.
     *
     * @throws ConflictError se l'indirizzo è già di un altro conto
     */
    public function confirm(int $now): ?string
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->atomic(function () use ($now): ?string {
            $row = $this->first('SELECT email, pending_email FROM wf_users WHERE id = :owner LIMIT 1');
            $pending = $row === null ? null : $row['pending_email'];

            if (!is_string($pending) || $pending === '') {
                return null;
            }

            $this->sweep(
                'UPDATE wf_users SET email = :pending, pending_email = NULL, email_verified_at = :now'
                . ' WHERE id = :owner',
                ['pending' => $pending, 'now' => \Wf\Security\Session::stamp($now)],
            );

            return (string) $row['email'];
        }, true);
    }

    /**
     * Toglie la richiesta: l'indirizzo in attesa e il collegamento che lo conferma.
     *
     * @return bool se c'era una richiesta
     */
    public function discard(): bool
    {
        $this->permit(Permissions::ACCOUNT_WRITE);

        return $this->atomic(function (): bool {
            $removed = $this->sweep(
                'UPDATE wf_users SET pending_email = NULL WHERE id = :owner AND pending_email IS NOT NULL',
            ) === 1;

            $this->tokens->revoke($this->ownerId(), self::CONFIRM_TYPE);

            return $removed;
        }, true);
    }
}
