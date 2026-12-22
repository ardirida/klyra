<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\DependencyError;

/**
 * La cifratura con cui un segreto dell'applicazione entra nel database.
 *
 * Serve per un valore che il server deve rileggere; l'autenticazione fa rifiutare ogni byte cambiato.
 */
final class SecretBox
{
    /** Il contesto della sottochiave del secondo fattore. */
    public const SECOND_FACTOR = 'second-factor';

    /** La versione del formato, primo byte di ogni valore cifrato. */
    private const VERSION = "\x01";

    /** Se questa installazione sa cifrare: si chiede prima di offrire il secondo fattore. */
    public static function available(): bool
    {
        return function_exists('sodium_crypto_secretbox')
            && function_exists('sodium_crypto_secretbox_open');
    }

    /**
     * Cifra un valore con la sottochiave del contesto; senza libreria è un guasto dichiarato.
     *
     * @throws DependencyError se questa installazione non sa cifrare
     */
    public static function seal(string $plain, string $context, string $key): string
    {
        if (!self::available()) {
            throw new DependencyError('Cifratura non disponibile su questa installazione.');
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::VERSION . $nonce . sodium_crypto_secretbox($plain, $nonce, self::subKey($context, $key));
    }

    /**
     * Il valore in chiaro, o null: un solo null per ogni motivo, per non aiutare chi manomette.
     *
     * @throws DependencyError se questa installazione non sa decifrare
     */
    public static function open(string $sealed, string $context, string $key): ?string
    {
        if (!self::available()) {
            throw new DependencyError('Cifratura non disponibile su questa installazione.');
        }

        $overhead = 1 + SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

        if (strlen($sealed) <= $overhead || $sealed[0] !== self::VERSION) {
            return null;
        }

        $plain = sodium_crypto_secretbox_open(
            substr($sealed, $overhead),
            substr($sealed, 1, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::subKey($context, $key),
        );

        return $plain === false ? null : $plain;
    }

    /** La sottochiave di un contesto, con la stessa derivazione delle impronte con chiave. */
    private static function subKey(string $context, string $key): string
    {
        return hash_hmac('sha256', $context, $key, true);
    }
}
