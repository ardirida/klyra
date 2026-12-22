<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Il controllo di ogni campo di testo prima di accettarlo.
 *
 * Rifiuta i caratteri di controllo e quelli che cambiano la direzione della scrittura. Pura.
 */
final class SafeText
{
    /**
     * Un testo di una riga già controllato.
     *
     * @throws \InvalidArgumentException se il testo non è pulito
     */
    public function __construct(public readonly string $value)
    {
        if (!self::isClean($value)) {
            throw new \InvalidArgumentException('Testo con caratteri non ammessi.');
        }
    }

    /** I caratteri di controllo. */
    private const CONTROL = '/[\x00-\x1F\x7F]/u';

    /** Gli stessi senza l'avanzamento di riga. */
    private const CONTROL_IN_BLOCK = '/[\x00-\x09\x0B-\x1F\x7F]/u';

    /** I caratteri che cambiano la direzione della scrittura. */
    private const DIRECTION = '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** Gli spazi a larghezza fissa. */
    private const FIXED_SPACE = '/\p{Zs}/u';

    /** I caratteri invisibili che non cambiano nessuna lettera. */
    private const INVISIBLE = '/[\x{00AD}\x{200B}\x{2060}\x{FEFF}]/u';

    /** Formattazione e spazi ai bordi. */
    private const EDGE_FORMAT = '/^[\p{Cf}\s]+|[\p{Cf}\s]+$/u';

    /** Quello che un programma di posta trasforma in collegamento: una chiocciola, una barra, un dominio. */
    private const ADDRESS = '~[@/\\\\]|[\p{L}\p{N}-]\.\p{L}{2,}~u';

    /** Se il valore è fatto solo di caratteri ammessi in un campo di testo. */
    public static function isClean(string $value): bool
    {
        if (preg_match('//u', $value) !== 1) {
            return false;
        }

        return preg_match(self::CONTROL, $value) !== 1 && preg_match(self::DIRECTION, $value) !== 1;
    }

    /** Se il valore può essere il nome di una persona. Entra nelle lettere mandate ad altri, quindi non porta indirizzi. */
    public static function isPersonName(string $value, int $max): bool
    {
        return trim($value) !== ''
            && self::isClean($value)
            && self::length($value) <= $max
            && preg_match(self::ADDRESS, $value) !== 1;
    }

    /** Se il valore è fatto solo di caratteri ammessi in un campo su più righe, già convertito. */
    public static function isCleanBlock(string $value): bool
    {
        if (preg_match('//u', $value) !== 1) {
            return false;
        }

        return preg_match(self::CONTROL_IN_BLOCK, $value) !== 1
            && preg_match(self::DIRECTION, $value) !== 1;
    }

    /** Se il valore porta un carattere che cambia l'ordine di lettura. */
    public static function reversesReading(string $value): bool
    {
        return preg_match(self::DIRECTION, $value) === 1;
    }

    /** Il testo con un solo a capo. */
    public static function lines(string $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }

    /** Il testo senza spazi fissi, invisibili e formattazione ai bordi. */
    public static function canonical(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            return $value;
        }

        $spaced = (string) preg_replace(self::FIXED_SPACE, ' ', $value);
        $visible = (string) preg_replace(self::INVISIBLE, '', $spaced);

        return trim((string) preg_replace(self::EDGE_FORMAT, '', $visible));
    }

    /** La lunghezza in punti di codice; un valore non valido si conta in byte. */
    public static function length(string $value): int
    {
        $counted = preg_match_all('/./us', $value);

        return is_int($counted) ? $counted : strlen($value);
    }
}
