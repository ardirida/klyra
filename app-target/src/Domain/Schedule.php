<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Quando torna la prossima volta un movimento ricorrente.
 *
 * Le periodicità più rade dell'anno hanno bisogno anche del giorno d'inizio; un giorno che non esiste va all'ultimo del mese. Pura.
 */
final class Schedule
{
    /**
     * I giorni di ogni mese in un anno non bisestile.
     *
     * @var list<int>
     */
    public const MONTH_LENGTHS = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

    /** Il mese che guadagna un giorno negli anni bisestili. */
    public const LEAP_MONTH = 2;

    /** Giorni guardati dall'elenco delle prossime scadenze: un mese. */
    public const WINDOW_DAYS = 30;

    /** Ogni quanti anni c'è un bisestile. */
    private const LEAP_YEARS = 4;

    /** Gli anni del ciclo gregoriano. */
    private const ERA_YEARS = 400;

    /** I giorni del ciclo gregoriano. */
    private const ERA_DAYS = 146097;

    /** I giorni di un anno non bisestile. */
    private const YEAR_DAYS = 365;

    /** I giorni da marzo a luglio, il passo dell'anno che comincia a marzo. */
    private const SPAN_DAYS = 153;

    /** I mesi di quel passo. */
    private const SPAN_MONTHS = 5;

    /** Lo spostamento dei mesi da marzo a dicembre. */
    private const FROM_MARCH = 3;

    /** Lo spostamento di gennaio e febbraio. */
    private const TO_MARCH = 9;

    /** Se un anno è bisestile. */
    public static function leap(int $year): bool
    {
        return $year % self::LEAP_YEARS === 0 && ($year % 100 !== 0 || $year % self::ERA_YEARS === 0);
    }

    /** L'ultimo giorno di un mese. */
    public static function lastDay(int $year, int $month): int
    {
        if ($month < Frequency::FIRST_MONTH || $month > Frequency::LAST_MONTH) {
            return 0;
        }

        $length = self::MONTH_LENGTHS[$month - 1];

        return $month === self::LEAP_MONTH && self::leap($year) ? $length + 1 : $length;
    }

    /** Il numero d'ordine di un giorno, o null se la data non esiste; soli interi. */
    public static function ordinal(string $date): ?int
    {
        $parts = self::parts($date);

        if ($parts === null) {
            return null;
        }

        [$year, $month, $day] = $parts;

        $shifted = $year - ($month <= 2 ? 1 : 0);
        $era = intdiv($shifted, self::ERA_YEARS);
        $yearOfEra = $shifted - $era * self::ERA_YEARS;
        $dayOfYear = intdiv(self::SPAN_DAYS * ($month + ($month > 2 ? -self::FROM_MARCH : self::TO_MARCH)) + 2, self::SPAN_MONTHS) + $day - 1;
        $dayOfEra = $yearOfEra * self::YEAR_DAYS + intdiv($yearOfEra, self::LEAP_YEARS) - intdiv($yearOfEra, 100) + $dayOfYear;

        return $era * self::ERA_DAYS + $dayOfEra;
    }

    /** La prossima scadenza da un giorno dato, compreso, o null se i dati non bastano. */
    public static function nextCharge(
        string $today,
        string $frequency,
        ?int $chargeDay,
        ?int $chargeMonth,
        ?string $startsOn = null,
        ?string $endsOn = null,
    ): ?string {
        if (!CalendarDate::valid($today)) {
            return null;
        }

        $from = $startsOn !== null && CalendarDate::valid($startsOn) && $startsOn > $today ? $startsOn : $today;
        $next = self::nextFrom($from, $frequency, $chargeDay, $chargeMonth, $startsOn);

        if ($next === null || ($endsOn !== null && CalendarDate::valid($endsOn) && $next > $endsOn)) {
            return null;
        }

        return $next;
    }

    /** La prima scadenza da un giorno in poi, senza guardare la fine. */
    private static function nextFrom(
        string $today,
        string $frequency,
        ?int $chargeDay,
        ?int $chargeMonth,
        ?string $startsOn,
    ): ?string {
        $parts = self::parts($today);

        if ($parts === null || $chargeDay === null || !Frequency::validDay($chargeDay)) {
            return null;
        }

        [$year, $month, $day] = $parts;

        if ($frequency === Frequency::MONTHLY) {
            if ($chargeDay >= $day) {
                return self::compose($year, $month, $chargeDay);
            }

            return $month === Frequency::LAST_MONTH
                ? self::compose($year + 1, Frequency::FIRST_MONTH, $chargeDay)
                : self::compose($year, $month + 1, $chargeDay);
        }

        $step = Frequency::stepMonths($frequency);

        if ($step === null || $chargeMonth === null || !Frequency::validMonth($chargeMonth)) {
            return null;
        }

        $anchor = self::anchorMonth($frequency, $chargeMonth, $chargeDay, $year, $startsOn);

        if ($anchor === null) {
            return null;
        }

        for ($ahead = 0; $ahead <= $step; $ahead++) {
            $candidate = $month + $ahead;
            $candidateYear = $year + intdiv($candidate - Frequency::FIRST_MONTH, Frequency::MONTHS);
            $candidateMonth = ($candidate - Frequency::FIRST_MONTH) % Frequency::MONTHS + Frequency::FIRST_MONTH;
            $index = $candidateYear * Frequency::MONTHS + $candidateMonth - Frequency::FIRST_MONTH;

            if ((($index - $anchor) % $step + $step) % $step !== 0) {
                continue;
            }

            if ($ahead > 0 || self::onOrAfter($candidateYear, $candidateMonth, $chargeDay, $month, $day)) {
                return self::compose($candidateYear, $candidateMonth, $chargeDay);
            }
        }

        return null;
    }

    /** Il mese di una scadenza su una scala continua, da cui le altre distano un multiplo del passo. */
    private static function anchorMonth(string $frequency, int $chargeMonth, int $chargeDay, int $year, ?string $startsOn): ?int
    {
        if (!Frequency::needsYear($frequency)) {
            return $year * Frequency::MONTHS + $chargeMonth - Frequency::FIRST_MONTH;
        }

        $start = $startsOn === null ? null : self::parts($startsOn);

        if ($start === null) {
            return null;
        }

        [$startYear, $startMonth, $startDay] = $start;
        $firstYear = self::onOrAfter($startYear, $chargeMonth, $chargeDay, $startMonth, $startDay) ? $startYear : $startYear + 1;

        return $firstYear * Frequency::MONTHS + $chargeMonth - Frequency::FIRST_MONTH;
    }

    /**
     * Quale rata cade in una data e quante sono in tutto, o null.
     *
     * @return array{index: int, total: int}|null
     */
    public static function installment(?string $startsOn, ?string $endsOn, string $frequency, string $date): ?array
    {
        $step = Frequency::stepMonths($frequency);
        $start = $startsOn === null ? null : self::parts($startsOn);
        $end = $endsOn === null ? null : self::parts($endsOn);
        $at = self::parts($date);

        if ($step === null || $start === null || $end === null || $at === null || $date < $startsOn || $date > $endsOn) {
            return null;
        }

        $months = static fn (array $from, array $to): int => ($to[0] - $from[0]) * Frequency::MONTHS + $to[1] - $from[1]
            - ($to[2] < min($from[2], self::lastDay($to[0], $to[1])) ? 1 : 0);

        return [
            'index' => intdiv($months($start, $at), $step) + 1,
            'total' => intdiv($months($start, $end), $step) + 1,
        ];
    }

    /** I giorni fra due date, negativi se la seconda è passata; null se una non esiste. */
    public static function daysBetween(string $from, string $to): ?int
    {
        $start = self::ordinal($from);
        $end = self::ordinal($to);

        return $start === null || $end === null ? null : $end - $start;
    }

    /** Se una data cade nella finestra, estremi compresi. */
    public static function within(string $today, string $date, int $days): bool
    {
        $distance = self::daysBetween($today, $date);

        return $distance !== null && $distance >= 0 && $distance <= $days;
    }

    /** La data qualche mese dopo, con il giorno riportato all'ultimo del mese se serve; null fuori intervallo. */
    public static function afterMonths(string $date, int $months): ?string
    {
        $parts = self::parts($date);

        if ($parts === null) {
            return null;
        }

        [$year, $month, $day] = $parts;

        $index = $year * Frequency::MONTHS + ($month - Frequency::FIRST_MONTH) + $months;

        if ($index < 0) {
            return null;
        }

        $targetYear = intdiv($index, Frequency::MONTHS);
        $targetMonth = $index - $targetYear * Frequency::MONTHS + Frequency::FIRST_MONTH;

        if ($targetYear < CalendarDate::FIRST_YEAR || $targetYear > CalendarDate::LAST_YEAR) {
            return null;
        }

        return self::compose($targetYear, $targetMonth, $day);
    }

    /**
     * Una data nella forma del database, con il giorno riportato all'ultimo del mese se serve.
     *
     * @throws \RuntimeException se il mese o il giorno sono fuori dal calendario
     */
    public static function compose(int $year, int $month, int $day): string
    {
        $last = self::lastDay($year, $month);

        if ($last === 0 || $day < Frequency::FIRST_DAY) {
            throw new \RuntimeException('Data fuori dal calendario: ' . $year . '-' . $month . '-' . $day . '.');
        }

        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
    }

    /**
     * Anno, mese e giorno di una data, o null se non esiste.
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parts(string $date): ?array
    {
        if (!CalendarDate::valid($date)) {
            return null;
        }

        return [
            (int) substr($date, 0, CalendarDate::YEAR_DIGITS),
            (int) substr($date, CalendarDate::MONTH_AT, CalendarDate::PART_DIGITS),
            (int) substr($date, CalendarDate::DAY_AT, CalendarDate::PART_DIGITS),
        ];
    }

    /** Se il giorno cercato non è già passato quest'anno. */
    private static function onOrAfter(int $year, int $month, int $day, int $currentMonth, int $currentDay): bool
    {
        if ($month !== $currentMonth) {
            return $month > $currentMonth;
        }

        return min($day, self::lastDay($year, $month)) >= $currentDay;
    }
}
