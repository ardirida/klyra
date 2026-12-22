<?php
declare(strict_types=1);

namespace Wf\Domain;

use InvalidArgumentException;

/**
 * Un indirizzo di posta come il prodotto lo conserva: senza spazi, minuscolo, dentro la colonna.
 *
 * Uno non normalizzato non si costruisce.
 */
final class EmailAddress
{
    /** Larghezza della colonna dell'indirizzo. */
    public const MAX_LENGTH = 190;

    /** Spazi e caratteri di controllo, mai ammessi. */
    private const BLANK_OR_CONTROL = '/[\x00-\x20\x7F]/';

    /**
     * Riceve un indirizzo già controllato: si costruisce solo dal metodo che lo convalida.
     *
     * @throws InvalidArgumentException se il valore non è un indirizzo normalizzato
     */
    public function __construct(public readonly string $value)
    {
        $at = strrpos($value, '@');

        if (
            $at === false
            || $at === 0
            || $at === strlen($value) - 1
            || strlen($value) > self::MAX_LENGTH
            || $value !== strtolower($value)
            || preg_match(self::BLANK_OR_CONTROL, $value) === 1
        ) {
            throw new InvalidArgumentException('Indirizzo email non normalizzato o senza parte locale e dominio.');
        }
    }
}
