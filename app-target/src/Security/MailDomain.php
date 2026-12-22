<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\Mail\Resolver;

/**
 * Il dominio di un indirizzo di posta, l'unica cosa che si verifica senza mandare un messaggio.
 *
 * Se il risolutore non risponde l'indirizzo passa: un nostro guasto non dice niente su chi scrive.
 */
final class MailDomain
{
    /** La forma di un dominio da chiedere al sistema dei nomi. */
    public const SHAPE = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    /** Il dominio dell'indirizzo, o null se non è un dominio da chiedere. */
    public static function of(string $email): ?string
    {
        $at = strrpos($email, '@');

        if ($at === false) {
            return null;
        }

        $domain = strtolower(substr($email, $at + 1));

        return preg_match(self::SHAPE, $domain) === 1 ? $domain : null;
    }

    /** Se l'esito basta a rifiutare: solo quando il dominio ha risposto di non prendere posta. */
    public static function refuses(string $verdict): bool
    {
        return $verdict === Resolver::REFUSES;
    }

    /** Se a questo indirizzo un messaggio non arriverebbe. */
    public static function unreachable(string $email, Resolver $resolver): bool
    {
        $domain = self::of($email);

        return $domain === null || self::refuses($resolver->verdictFor($domain));
    }
}
