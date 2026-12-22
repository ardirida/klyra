<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Le date di calendario nella forma AAAA-MM-GG: come si leggono e come si scrivono per una persona.
 *
 * La lettura è severa e l'anno sta in un intervallo. Pura.
 */
final class CalendarDate
{
    /**
     * Una data come valore: una stringa che non è una data non si costruisce.
     *
     * @throws \InvalidArgumentException se la stringa non è una data valida
     */
    public function __construct(public readonly string $value)
    {
        if (strlen($value) !== self::LENGTH || !self::valid($value)) {
            throw new \InvalidArgumentException('Data di calendario non valida.');
        }
    }

    /** La forma della data nel database. */
    public const SHAPE = '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/';

    /** La lunghezza di una data in quella forma. */
    public const LENGTH = 10;

    /** Il primo e l'ultimo anno accettati. */
    public const FIRST_YEAR = 1900;
    public const LAST_YEAR = 2199;

    /** I secondi di un giorno, esatti solo in fuso assoluto. */
    public const DAY_SECONDS = 86400;

    /** Le cifre dell'anno. */
    public const YEAR_DIGITS = 4;

    /** Dove comincia il mese. */
    public const MONTH_AT = 5;

    /** Dove comincia il giorno. */
    public const DAY_AT = 8;

    /** Le cifre del mese e del giorno. */
    public const PART_DIGITS = 2;

    /** Se la stringa è una data che esiste e sta nell'intervallo. */
    public static function valid(string $written): bool
    {
        if (preg_match(self::SHAPE, $written, $found) !== 1) {
            return false;
        }

        $year = (int) $found[1];
        $month = (int) $found[2];
        $day = (int) $found[3];

        if ($year < self::FIRST_YEAR || $year > self::LAST_YEAR) {
            return false;
        }

        return checkdate($month, $day, $year);
    }

    /** La data come la legge una persona, o null se non è una data. */
    public static function write(string $written): ?string
    {
        if (!self::valid($written)) {
            return null;
        }

        [$year, $month, $day] = explode('-', $written);

        return $day . '/' . $month . '/' . $year;
    }

    /** La data di oggi in fuso assoluto, lo stesso degli istanti conservati. */
    public static function today(int $moment): string
    {
        return gmdate('Y-m-d', $moment);
    }

    /** La parte di data di un istante del database. */
    public static function fromMoment(string $stamp): string
    {
        return substr($stamp, 0, self::LENGTH);
    }

    /** Il giorno dopo, o null se non è una data o esce dall'intervallo. */
    public static function next(string $written): ?string
    {
        if (!self::valid($written)) {
            return null;
        }

        $day = gmdate('Y-m-d', self::moment($written) + self::DAY_SECONDS);

        return self::valid($day) ? $day : null;
    }

    /** La mezzanotte di una data già convalidata, in fuso assoluto. */
    private static function moment(string $written): int
    {
        return (int) gmmktime(
            0,
            0,
            0,
            (int) substr($written, self::MONTH_AT, self::PART_DIGITS),
            (int) substr($written, self::DAY_AT, self::PART_DIGITS),
            (int) substr($written, 0, self::YEAR_DIGITS),
        );
    }

    /** Se la prima data non viene dopo la seconda; con una data non valida la risposta è no. */
    public static function notAfter(string $first, string $second): bool
    {
        if (!self::valid($first) || !self::valid($second)) {
            return false;
        }

        return strcmp($first, $second) <= 0;
    }
}
