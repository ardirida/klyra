<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il valore che viaggia in una email e riporta chi lo riceve dentro un flusso.
 *
 * È sorteggiato, conservato come impronta SHA-256 e con scadenza breve.
 */
final class Token
{
    /** La conferma dell'indirizzo di un conto appena nato. */
    public const EMAIL_VERIFY = TokenType::EmailVerify->value;

    /** La scelta di una password nuova da parte di chi non ricorda la vecchia. */
    public const PASSWORD_RESET = TokenType::PasswordReset->value;

    /** La conferma di un indirizzo nuovo, dalla casella nuova. */
    public const EMAIL_CHANGE = TokenType::EmailChange->value;

    /** L'annullamento di una chiusura: vive quanto la finestra di ripensamento. */
    public const ACCOUNT_RESTORE = TokenType::AccountRestore->value;

    /** La chiusura di una sessione dal messaggio che l'ha annunciata. */
    public const SESSION_REVOKE = TokenType::SessionRevoke->value;

    /** Quanto vive il collegamento che chiude le sessioni da un avviso. */
    public const SESSION_REVOKE_SECONDS = Session::ABSOLUTE_SECONDS;

    /** Quanto vive la conferma dell'indirizzo: un giorno. */
    public const EMAIL_VERIFY_SECONDS = 86400;

    /** Quanto vive la reimpostazione della password: mezz'ora. */
    public const PASSWORD_RESET_SECONDS = 1800;

    /** La forma di un valore da confrontare. */
    public const SHAPE = '/^[0-9a-f]{64}$/D';

    /** Byte sorteggiati, prima della codifica esadecimale. */
    private const BYTES = 32;

    /** Il valore che viaggia: sorteggiato e opaco. */
    public static function newToken(): string
    {
        return bin2hex(random_bytes(self::BYTES));
    }

    /** Il valore presentato in un collegamento, o null se manca o ha la forma sbagliata. */
    public static function presented(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::SHAPE, $value) === 1 ? $value : null;
    }

    /** L'impronta che la tabella conserva al posto del valore. */
    public static function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
