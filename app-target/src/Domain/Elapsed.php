<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Quanto tempo è passato, detto come lo direbbe una persona. Pura. */
final class Elapsed
{
    /** Adesso. */
    public const MOMENT = ElapsedShape::Moment->value;

    /** Un minuto. */
    public const MINUTE = ElapsedShape::Minute->value;

    /** Più minuti. */
    public const MINUTES = ElapsedShape::Minutes->value;

    /** Un'ora. */
    public const HOUR = ElapsedShape::Hour->value;

    /** Più ore. */
    public const HOURS = ElapsedShape::Hours->value;

    /** I secondi di un minuto e di un'ora. */
    public const MINUTE_SECONDS = 60;
    public const HOUR_SECONDS = 3600;

    /** Sotto questi secondi si dice adesso. */
    public const MOMENT_SECONDS = 90;

    /** La forma del tempo passato fra due istanti; un istante futuro vale adesso. */
    public static function shapeOf(int $moment, int $now): string
    {
        $seconds = max(0, $now - $moment);

        if ($seconds < self::MOMENT_SECONDS) {
            return self::MOMENT;
        }

        if ($seconds < self::HOUR_SECONDS) {
            return self::minutesOf($seconds) === 1 ? self::MINUTE : self::MINUTES;
        }

        return self::hoursOf($seconds) === 1 ? self::HOUR : self::HOURS;
    }

    /** Il numero per il segnaposto, zero se la forma non ne ha bisogno. */
    public static function countOf(int $moment, int $now): int
    {
        $seconds = max(0, $now - $moment);

        return match (self::shapeOf($moment, $now)) {
            self::MOMENT => 0,
            self::MINUTE, self::MINUTES => self::minutesOf($seconds),
            default => self::hoursOf($seconds),
        };
    }

    /** I minuti passati, per difetto. */
    public static function minutesOf(int $seconds): int
    {
        return intdiv(max(0, $seconds), self::MINUTE_SECONDS);
    }

    /** Le ore passate, per difetto. */
    public static function hoursOf(int $seconds): int
    {
        return intdiv(max(0, $seconds), self::HOUR_SECONDS);
    }
}
