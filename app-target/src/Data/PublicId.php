<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Domain\PublicIdentifier;

/**
 * L'identificativo con cui una riga si nomina fuori dal database.
 *
 * Sedici caratteri sorteggiati da un alfabeto di trentadue, senza 0, 1, I e O:
 * il progressivo della chiave primaria direbbe quante righe esistono.
 */
final class PublicId
{
    /** Quanti caratteri ha un identificativo. */
    public const LENGTH = PublicIdentifier::LENGTH;

    /** I caratteri ammessi. */
    public const ALPHABET = PublicIdentifier::ALPHABET;

    /** La forma esatta. */
    public const SHAPE = PublicIdentifier::SHAPE;

    /** Un identificativo nuovo, sorteggiato con il generatore crittografico. */
    public static function next(): string
    {
        $id = '';
        $last = strlen(self::ALPHABET) - 1;

        for ($index = 0; $index < self::LENGTH; $index++) {
            $id .= self::ALPHABET[random_int(0, $last)];
        }

        return $id;
    }

    /** Se un valore ha la forma di un identificativo; se la riga esista lo dice il deposito. */
    public static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::SHAPE, $value) === 1;
    }

    /** L'identificativo successivo, contando i caratteri come cifre, o null: serve alle prove. */
    public static function after(string $id): ?string
    {
        if (!self::valid($id)) {
            return null;
        }

        $last = strlen(self::ALPHABET) - 1;
        $digits = str_split($id);

        for ($index = self::LENGTH - 1; $index >= 0; $index--) {
            $position = strpos(self::ALPHABET, $digits[$index]);

            if ($position !== $last) {
                $digits[$index] = self::ALPHABET[(int) $position + 1];

                return implode('', $digits);
            }

            $digits[$index] = self::ALPHABET[0];
        }

        return null;
    }
}
