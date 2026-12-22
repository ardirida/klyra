<?php
declare(strict_types=1);

namespace Wf\Data;

/**
 * Il taglio di una collezione: quante righe e da dove riprendere.
 *
 * Si riparte da un segnalibro e non da un numero di pagina; l'ultimo valore è la chiave primaria.
 */
final class Page
{
    /** Le righe consegnate se non se ne chiede un numero. */
    public const DEFAULT_SIZE = 50;

    /** Il massimo: oltre, la richiesta si riduce. */
    public const MAX_SIZE = 200;

    /** La forma di un segnalibro che torna dal client. */
    public const SHAPE = '/^[A-Za-z0-9_-]{1,128}$/';

    /** Il separatore dei valori del segnalibro. */
    private const SEPARATOR = ',';

    /** Quante righe leggere: oltre il massimo si dà il massimo, sotto uno il predefinito. */
    public static function size(?int $asked): int
    {
        if ($asked === null || $asked < 1) {
            return self::DEFAULT_SIZE;
        }

        return min($asked, self::MAX_SIZE);
    }

    /** Se la dimensione chiesta è stata ridotta, perché la risposta lo dichiari. */
    public static function reduced(?int $asked): bool
    {
        return $asked !== null && $asked > self::MAX_SIZE;
    }

    /**
     * Il segnalibro dell'ultima riga consegnata.
     *
     * @param list<int> $values i valori di ordinamento, nell'ordine della clausola
     */
    public static function encode(array $values): string
    {
        $raw = implode(self::SEPARATOR, array_map(static fn (int $value): string => (string) $value, $values));

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * I valori di un segnalibro, o null se non è leggibile: allora si dà la prima pagina.
     *
     * @return list<int>|null
     */
    public static function decode(?string $cursor, int $expected): ?array
    {
        if ($cursor === null || $expected < 1) {
            return null;
        }

        $padded = strtr($cursor, '-_', '+/');
        $raw = base64_decode($padded, true);

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $parts = explode(self::SEPARATOR, $raw);

        if (count($parts) !== $expected) {
            return null;
        }

        $values = [];

        foreach ($parts as $part) {
            if (preg_match('/^-?[0-9]{1,19}$/', $part) !== 1) {
                return null;
            }
            $values[] = (int) $part;
        }

        return $values;
    }
}
