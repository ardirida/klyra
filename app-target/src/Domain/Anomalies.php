<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Quando un contatore giornaliero esce dalla sua abitudine.
 *
 * Si confrontano gli stessi giorni della settimana con la mediana, che il picco non sposta. Pura.
 */
final class Anomalies
{
    /** I giorni di una settimana. */
    public const WEEK_DAYS = 7;

    /** Le osservazioni dello stesso giorno che formano il riferimento: dodici, un trimestre. */
    public const WINDOW_WEEKS = 12;

    /** Lo scostamento minimo dal livello abituale, in punti base: la metà, esclusa. */
    public const RELATIVE_THRESHOLD = 5000;

    /** L'intero nella scala dei punti base. */
    public const BASIS = 10000;

    /** Quante volte va superata la dispersione abituale. */
    public const DEVIATION_FACTOR = 3;

    /** Sotto questo livello abituale non si segnala niente: venti richieste al giorno. */
    public const MIN_LEVEL = 20;

    /** Giorni massimi di una serie. */
    public const MAX_DAYS = 400;

    /** Il valore massimo di un giorno. */
    public const MAX_VALUE = 1000000000;

    /** L'ipotesi di ogni risposta di questa classe. */
    public const WEEKLY_RHYTHM = Assumption::WeeklyRhythm->value;

    /** Da che parte il valore si è scostato. */
    public const ABOVE = AnomalyDirection::Above->value;
    public const BELOW = AnomalyDirection::Below->value;

    /** Perché una risposta non si può dare. */
    public const NO_HISTORY = Reason::NoHistory->value;
    public const FEW_POINTS = Reason::FewPoints->value;
    public const OUT_OF_RANGE = Reason::OutOfRange->value;
    public const SPAN_OUT_OF_RANGE = Reason::SpanOutOfRange->value;

    /**
     * La serie giornaliera fra due date, con i giorni mancanti a zero.
     *
     * @param array<string, int> $counts il valore dei giorni che ne hanno uno
     * @return list<array{day: string, value: int}> dal più vecchio al più recente
     */
    public static function series(array $counts, string $from, string $to): array
    {
        if (!CalendarDate::valid($from) || !CalendarDate::valid($to) || !CalendarDate::notAfter($from, $to)) {
            return [];
        }

        $series = [];
        $day = $from;

        while (CalendarDate::notAfter($day, $to)) {
            if (count($series) >= self::MAX_DAYS) {
                return [];
            }

            $series[] = ['day' => $day, 'value' => $counts[$day] ?? 0];
            $next = CalendarDate::next($day);

            if ($next === null) {
                return [];
            }

            $day = $next;
        }

        return $series;
    }

    /**
     * I giorni usciti dall'abitudine; null vuol dire storia insufficiente.
     *
     * @param list<array{day: string, value: int}> $series dal più vecchio al più recente
     * @return array{value: ?int, daysOfData: int, assumption: string, reliable: bool, reason: ?string, signals: list<array{day: string, value: int, usual: int, spread: int, direction: string}>}
     */
    public static function scan(array $series): array
    {
        $series = array_values($series);
        $count = count($series);
        $refusal = self::refusal($series, $count);

        if ($refusal !== null) {
            return $refusal;
        }

        $needed = self::WINDOW_WEEKS * self::WEEK_DAYS;

        if ($count <= $needed) {
            return self::nothing($count, self::FEW_POINTS);
        }

        $signals = [];

        for ($step = $needed; $step < $count; $step++) {
            $signal = self::signalAt($series, $step, $needed);

            if ($signal !== null) {
                $signals[] = $signal;
            }
        }

        return [
            'value' => count($signals),
            'daysOfData' => $count,
            'assumption' => self::WEEKLY_RHYTHM,
            'reliable' => true,
            'reason' => null,
            'signals' => $signals,
        ];
    }

    /**
     * L'esito vuoto di una serie che non si può esaminare, o null se si può.
     *
     * @param list<array{day: string, value: int}> $series
     */
    private static function refusal(array $series, int $count): ?array
    {
        if ($count === 0) {
            return self::nothing(0, self::NO_HISTORY);
        }

        if ($count > self::MAX_DAYS) {
            return self::nothing($count, self::SPAN_OUT_OF_RANGE);
        }

        foreach ($series as $point) {
            if ($point['value'] < 0 || $point['value'] > self::MAX_VALUE) {
                return self::nothing($count, self::OUT_OF_RANGE);
            }
        }

        return null;
    }

    /**
     * La segnalazione di un giorno rispetto agli stessi giorni precedenti, o null.
     *
     * @param list<array{day: string, value: int}> $series
     * @return array{day: string, value: int, usual: int, spread: int, direction: string}|null
     */
    private static function signalAt(array $series, int $step, int $needed): ?array
    {
        $window = [];

        for ($back = $step - $needed; $back < $step; $back += self::WEEK_DAYS) {
            $window[] = $series[$back]['value'];
        }

        $usual = self::median($window);

        if ($usual < self::MIN_LEVEL) {
            return null;
        }

        $value = $series[$step]['value'];
        $gap = $value - $usual;
        $distance = $gap < 0 ? -$gap : $gap;

        if ($distance * self::BASIS <= $usual * self::RELATIVE_THRESHOLD) {
            return null;
        }

        $spread = self::median(array_map(
            static fn (int $sample): int => $sample < $usual ? $usual - $sample : $sample - $usual,
            $window,
        ));

        if ($distance <= self::DEVIATION_FACTOR * $spread) {
            return null;
        }

        return [
            'day' => $series[$step]['day'],
            'value' => $value,
            'usual' => $usual,
            'spread' => $spread,
            'direction' => $gap > 0 ? self::ABOVE : self::BELOW,
        ];
    }

    /**
     * La mediana, con il mezzo arrotondato verso il basso.
     *
     * @param list<int> $values non vuoto
     */
    private static function median(array $values): int
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? $values[$middle]
            : intdiv($values[$middle - 1] + $values[$middle], 2);
    }

    /**
     * La risposta che non si dà, con il motivo.
     *
     * @return array{value: ?int, daysOfData: int, assumption: string, reliable: bool, reason: ?string, signals: list<array{day: string, value: int, usual: int, spread: int, direction: string}>}
     */
    private static function nothing(int $days, string $reason): array
    {
        return [
            'value' => null,
            'daysOfData' => $days,
            'assumption' => self::WEEKLY_RHYTHM,
            'reliable' => false,
            'reason' => $reason,
            'signals' => [],
        ];
    }
}
