<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * L'accesso che ha superato la password e aspetta il secondo fattore.
 *
 * Sta in una riga a uso singolo con scadenza propria, cinque minuti; non concede niente.
 */
final class PendingSignIn
{
    /** Il nome non è un segreto: lo è il valore. */
    public const NAME = SessionCookie::HOST_PREFIX . 'wf_pending';

    /** Il tipo della riga fra i collegamenti a uso singolo. */
    public const TYPE = TokenType::SecondFactor->value;

    /** Quanto vive l'attesa fra la password e il codice. */
    public const LIFETIME_SECONDS = 300;

    /** Il valore che viaggia: sorteggiato e opaco. */
    public static function newTicket(): string
    {
        return Token::newToken();
    }

    /**
     * Il valore presentato dal browser, o null se manca o ha la forma sbagliata.
     *
     * @param array<string, mixed> $cookies
     */
    public static function presented(array $cookies): ?string
    {
        return Token::presented($cookies[self::NAME] ?? null);
    }

    /** L'impronta che la tabella conserva al posto del valore. */
    public static function fingerprint(string $ticket): string
    {
        return Token::fingerprint($ticket);
    }

    /**
     * Gli attributi del cookie, gli stessi della sessione.
     *
     * @return array<string, mixed>
     */
    public static function options(int $expiry): array
    {
        return SessionCookie::options($expiry);
    }

    /**
     * Le stesse opzioni con la scadenza nel passato, per togliere il valore.
     *
     * @return array<string, mixed>
     */
    public static function clearingOptions(int $now): array
    {
        return SessionCookie::clearingOptions($now);
    }
}
