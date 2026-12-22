<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il tagliando di un modulo pubblico: la prova di provenienza per chi non ha ancora una sessione.
 *
 * È un numero sorteggiato in un cookie che l'invio ripresenta derivato nel modulo; non concede niente.
 */
final class FormTicket
{
    /** Il nome non è un segreto: lo è il valore. */
    public const NAME = SessionCookie::HOST_PREFIX . 'wf_ticket';

    /** La forma di un valore da confrontare. */
    public const SHAPE = '/^[0-9a-f]{64}$/D';

    /** Byte sorteggiati, prima della codifica esadecimale. */
    private const BYTES = 32;

    /** Quanto vive il tagliando: come la scadenza assoluta di una sessione. */
    public const LIFETIME_SECONDS = Session::ABSOLUTE_SECONDS;

    /** Il valore che viaggia: sorteggiato e opaco. */
    public static function newTicket(): string
    {
        return bin2hex(random_bytes(self::BYTES));
    }

    /**
     * Il tagliando presentato dal browser, o null se manca o ha la forma sbagliata.
     *
     * @param array<string, mixed> $cookies
     */
    public static function presented(array $cookies): ?string
    {
        $value = $cookies[self::NAME] ?? null;

        return is_string($value) && preg_match(self::SHAPE, $value) === 1 ? $value : null;
    }

    /** Il riassunto da cui si deriva il valore del modulo: dalla pagina non si risale al cookie. */
    public static function fingerprint(string $ticket): string
    {
        return hash('sha256', $ticket);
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
}
