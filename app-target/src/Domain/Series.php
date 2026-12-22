<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Che cosa dice lo storico degli importi: la serie mensile, la forma dell'anno e i cambi fuori norma.
 *
 * Gli indici stagionali chiedono ventiquattro mesi di storico. Pura.
 */
final class Series
{
    /** Mesi massimi di una serie: cinque anni. */
    public const MAX_MONTHS = 60;

    /** Mesi minimi per gli indici stagionali: due anni. */
    public const MIN_SEASON_MONTHS = 24;

    /** Mesi minimi per il confronto con l'anno prima: uno. */
    public const MIN_COMPARISON_MONTHS = Frequency::MONTHS;

    /** Importi minimi per giudicare una variazione: quattro. */
    public const MIN_ANOMALY_VALUES = 4;

    /** Importi del riferimento di una variazione: i sei precedenti. */
    public const ANOMALY_WINDOW = 6;

    /** Lo stacco minimo dal riferimento, in punti base: dieci per cento, escluso. */
    public const RELATIVE_THRESHOLD = 1000;

    /** Quante volte va superata la dispersione abituale: tre. */
    public const DEVIATION_FACTOR = 3;

    /** Il valore massimo e minimo di un mese, in centesimi. */
    public const MAX_VALUE = Projection::MAX_VALUE;
    public const MIN_VALUE = 0;

    /** Il ciclo si ripete di anno in anno. */
    public const ANNUAL_CYCLE = Assumption::AnnualCycle->value;

    /** Una ricorrenza costa una cifra stabile. */
    public const STABLE_AMOUNT = Assumption::StableAmount->value;

    /** Un anno intero a zero: non c'è un livello medio. */
    public const NO_LEVEL = Reason::NoLevel->value;

    /** Il mese di una data contato di seguito, o null. */
    public static function month(string $date): ?int
    {
        if (!CalendarDate::valid($date)) {
            return null;
        }

        [$year, $month] = explode('-', $date);

        return (int) $year * Frequency::MONTHS + ((int) $month - Frequency::FIRST_MONTH);
    }

    /** Il mese solare di un mese contato di seguito. */
    public static function solarMonth(int $index): int
    {
        $month = $index % Frequency::MONTHS;

        return ($month < 0 ? $month + Frequency::MONTHS : $month) + Frequency::FIRST_MONTH;
    }

    /**
     * La serie mensile da un elenco di variazioni; vuota se la finestra o una data non vanno.
     *
     * @param list<array{from: string, amount: int}> $changes
     * @param int $from il primo mese della finestra, contato di seguito
     * @param int $to l'ultimo mese, compreso
     * @return list<int>
     */
    public static function monthly(array $changes, int $from, int $to): array
    {
        if ($to < $from || $to - $from + 1 > self::MAX_MONTHS || $changes === []) {
            return [];
        }

        $placed = [];

        foreach ($changes as $change) {
            $month = self::month($change['from']);

            if ($month === null) {
                return [];
            }

            $placed[] = ['month' => $month, 'amount' => $change['amount']];
        }

        usort($placed, static fn (array $first, array $second): int => $first['month'] <=> $second['month']);

        $series = [];
        $current = 0;
        $next = 0;
        $count = count($placed);

        $length = $to - $from + 1;

        for ($step = 0; $step < $length; $step++) {
            $month = $from + $step;

            while ($next < $count && $placed[$next]['month'] <= $month) {
                $current = $placed[$next]['amount'];
                $next++;
            }

            $series[] = $current;
        }

        return $series;
    }

    /**
     * La somma mese per mese di serie della stessa lunghezza.
     *
     * @param list<list<int>> $parts
     * @return list<int>
     */
    public static function total(array $parts): array
    {
        if ($parts === []) {
            return [];
        }

        $length = count($parts[0]);
        $sum = array_fill(0, $length, 0);

        foreach ($parts as $part) {
            if (count($part) !== $length) {
                return [];
            }

            foreach ($part as $step => $value) {
                $sum[$step] += $value;
            }
        }

        return $sum;
    }

    /**
     * La spesa mensile da tutte le variazioni, dalla prima in poi.
     *
     * @param list<array{recurring: int, frequency: string, amount: int, from: string}> $changes
     * @param int $last l'ultimo mese, contato di seguito
     * @return array{values: list<int>, first: ?int}
     */
    public static function spending(array $changes, int $last): array
    {
        $grouped = [];
        $earliest = null;

        foreach ($changes as $change) {
            $month = self::month($change['from']);

            if ($month === null || !Frequency::known($change['frequency'])) {
                return ['values' => [], 'first' => null];
            }

            if ($month <= $last && ($earliest === null || $month < $earliest)) {
                $earliest = $month;
            }

            $grouped[$change['recurring']][] = [
                'from' => $change['from'],
                'amount' => Frequency::monthlyCents($change['amount'], $change['frequency']),
            ];
        }

        if ($earliest === null) {
            return ['values' => [], 'first' => null];
        }

        $first = max($earliest, $last - self::MAX_MONTHS + 1);
        $parts = [];

        foreach ($grouped as $part) {
            $parts[] = self::monthly($part, $first, $last);
        }

        $values = self::total($parts);

        return ['values' => $values, 'first' => $values === [] ? null : $first];
    }

    /**
     * La forma dell'anno: il peso di ogni mese sulla media, e lo stacco fra il più caro e il più economico.
     *
     * @param list<int> $values in centesimi, dalla più vecchia
     * @param int $firstMonth il mese solare del primo valore, da 1 a 12
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, indexes: array<int, ?int>, comparison: array<int, ?int>, years: int, peak: ?int, trough: ?int}
     */
    public static function seasonality(array $values, int $firstMonth): array
    {
        $values = array_values($values);
        $months = count($values);
        $years = intdiv($months, Frequency::MONTHS);

        if (self::outOfRange($values, $firstMonth)) {
            return self::noSeason($months, $years, Projection::OUT_OF_RANGE, []);
        }

        $comparison = self::comparison($values, $firstMonth);

        if ($months < self::MIN_COMPARISON_MONTHS) {
            return self::noSeason($months, $years, Projection::NO_HISTORY, $comparison);
        }

        if ($months < self::MIN_SEASON_MONTHS) {
            return self::noSeason($months, $years, Projection::FEW_POINTS, $comparison);
        }

        $indexes = self::indexesOf($values, $firstMonth, $months);

        if ($indexes === null) {
            return self::noSeason($months, $years, self::NO_LEVEL, $comparison);
        }

        [$peak, $trough] = self::peakAndTrough($indexes);

        return [
            'value' => $indexes[$peak] - $indexes[$trough],
            'monthsOfData' => $months,
            'assumption' => self::ANNUAL_CYCLE,
            'reliable' => true,
            'reason' => null,
            'indexes' => $indexes,
            'comparison' => $comparison,
            'years' => $years,
            'peak' => $peak,
            'trough' => $trough,
        ];
    }

    /**
     * Se il primo mese non esiste o un valore è fuori intervallo.
     *
     * @param list<int> $values
     */
    private static function outOfRange(array $values, int $firstMonth): bool
    {
        if ($firstMonth < Frequency::FIRST_MONTH || $firstMonth > Frequency::LAST_MONTH) {
            return true;
        }

        foreach ($values as $value) {
            if ($value < self::MIN_VALUE || $value > self::MAX_VALUE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gli indici stagionali di ogni mese, o null se una media non è positiva.
     *
     * @param list<int> $values
     * @return array<int, int>|null
     */
    private static function indexesOf(array $values, int $firstMonth, int $months): ?array
    {
        $ratios = [];
        $half = intdiv(Frequency::MONTHS, 2);
        $last = $months - $half - 1;

        for ($step = $half; $step <= $last; $step++) {
            $window = $values[$step - $half] + $values[$step + $half];

            for ($near = $step - $half + 1; $near <= $step + $half - 1; $near++) {
                $window += 2 * $values[$near];
            }

            $average = Projection::divide($window, 2 * Frequency::MONTHS);

            if ($average <= 0) {
                return null;
            }

            $solar = self::solarMonth($firstMonth - Frequency::FIRST_MONTH + $step);
            $ratios[$solar][] = Projection::divide($values[$step] * Budget::BASIS, $average);
        }

        $averages = [];
        $sum = 0;

        for ($solar = Frequency::FIRST_MONTH; $solar <= Frequency::LAST_MONTH; $solar++) {
            $averages[$solar] = Projection::divide(array_sum($ratios[$solar]), count($ratios[$solar]));
            $sum += $averages[$solar];
        }

        if ($sum <= 0) {
            return null;
        }

        return self::normalise($averages, $sum);
    }

    /**
     * Il mese con l'indice più alto e quello con il più basso.
     *
     * @param array<int, int> $indexes
     * @return array{0: int, 1: int}
     */
    private static function peakAndTrough(array $indexes): array
    {
        $peak = Frequency::FIRST_MONTH;
        $trough = Frequency::FIRST_MONTH;

        foreach ($indexes as $solar => $index) {
            if ($index > $indexes[$peak]) {
                $peak = $solar;
            }

            if ($index < $indexes[$trough]) {
                $trough = $solar;
            }
        }

        return [$peak, $trough];
    }

    /**
     * Le variazioni fuori abitudine di una ricorrenza; zero è una risposta piena.
     *
     * @param list<int> $values in centesimi, dal più vecchio
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, changes: list<array{index: int, previous: int, current: int, change: int, median: int}>}
     */
    public static function anomalies(array $values): array
    {
        $values = array_values($values);
        $count = count($values);

        foreach ($values as $value) {
            if ($value < -self::MAX_VALUE || $value > self::MAX_VALUE) {
                return self::noAnomalies($count, Projection::OUT_OF_RANGE);
            }
        }

        if ($count === 0) {
            return self::noAnomalies(0, Projection::NO_HISTORY);
        }

        if ($count < self::MIN_ANOMALY_VALUES) {
            return self::noAnomalies($count, Projection::FEW_POINTS);
        }

        $changes = [];

        for ($step = self::MIN_ANOMALY_VALUES - 1; $step < $count; $step++) {
            $change = self::changeAt($values, $step);

            if ($change !== null) {
                $changes[] = $change;
            }
        }

        return [
            'value' => count($changes),
            'monthsOfData' => $count,
            'assumption' => self::STABLE_AMOUNT,
            'reliable' => true,
            'reason' => null,
            'changes' => $changes,
        ];
    }

    /**
     * La variazione a un passo, se esce dall'abitudine, o null.
     *
     * @param list<int> $values
     * @return array{index: int, previous: int, current: int, change: int, median: int}|null
     */
    private static function changeAt(array $values, int $step): ?array
    {
        $previous = $values[$step - 1];
        $current = $values[$step];

        if ($current === $previous) {
            return null;
        }

        $window = array_slice($values, max(0, $step - self::ANOMALY_WINDOW), min($step, self::ANOMALY_WINDOW));
        $median = self::median($window);
        $spread = self::median(array_map(
            static fn (int $value): int => $value < $median ? $median - $value : $value - $median,
            $window,
        ));

        $gap = $current - $median;
        $distance = $gap < 0 ? -$gap : $gap;

        if ($distance * Budget::BASIS <= $median * self::RELATIVE_THRESHOLD) {
            return null;
        }

        if ($distance <= self::DEVIATION_FACTOR * $spread) {
            return null;
        }

        return [
            'index' => $step,
            'previous' => $previous,
            'current' => $current,
            'change' => $current - $previous,
            'median' => $median,
        ];
    }

    /**
     * Lo scarto di ogni mese dallo stesso mese dell'anno prima, o null.
     *
     * @param list<int> $values
     * @return array<int, ?int>
     */
    private static function comparison(array $values, int $firstMonth): array
    {
        $differences = array_fill_keys(range(Frequency::FIRST_MONTH, Frequency::LAST_MONTH), null);
        $count = count($values);

        for ($step = Frequency::MONTHS; $step < $count; $step++) {
            $solar = self::solarMonth($firstMonth - Frequency::FIRST_MONTH + $step);
            $differences[$solar] = $values[$step] - $values[$step - Frequency::MONTHS];
        }

        return $differences;
    }

    /**
     * I dodici indici riportati a somma dodici.
     *
     * @param array<int, int> $averages
     * @return array<int, int>
     */
    private static function normalise(array $averages, int $sum): array
    {
        $whole = Frequency::MONTHS * Budget::BASIS;
        $indexes = [];
        $rests = [];
        $given = 0;

        foreach ($averages as $solar => $average) {
            $numerator = $average * $whole;
            $indexes[$solar] = intdiv($numerator, $sum);
            $rests[$solar] = $numerator - $indexes[$solar] * $sum;
            $given += $indexes[$solar];
        }

        $order = array_keys($rests);
        usort($order, static fn (int $first, int $second): int => $rests[$second] <=> $rests[$first] ?: $first <=> $second);

        foreach (array_slice($order, 0, $whole - $given) as $solar) {
            $indexes[$solar]++;
        }

        return $indexes;
    }

    /**
     * La mediana, con il mezzo lontano dallo zero.
     *
     * @param list<int> $values
     * @throws \InvalidArgumentException se l'elenco è vuoto
     */
    public static function median(array $values): int
    {
        if ($values === []) {
            throw new \InvalidArgumentException('Valore centrale di un elenco vuoto.');
        }

        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? $values[$middle]
            : Projection::divide($values[$middle - 1] + $values[$middle], 2);
    }

    /**
     * La stagionalità che non si calcola, con quello che si è potuto dire.
     *
     * @param array<int, ?int> $comparison
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, indexes: array<int, ?int>, comparison: array<int, ?int>, years: int, peak: ?int, trough: ?int}
     */
    private static function noSeason(int $months, int $years, string $reason, array $comparison): array
    {
        return [
            'value' => null,
            'monthsOfData' => $months,
            'assumption' => self::ANNUAL_CYCLE,
            'reliable' => false,
            'reason' => $reason,
            'indexes' => array_fill_keys(range(Frequency::FIRST_MONTH, Frequency::LAST_MONTH), null),
            'comparison' => $comparison === []
                ? array_fill_keys(range(Frequency::FIRST_MONTH, Frequency::LAST_MONTH), null)
                : $comparison,
            'years' => $years,
            'peak' => null,
            'trough' => null,
        ];
    }

    /**
     * La ricerca delle variazioni che non si fa, con il motivo.
     *
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, changes: list<array{index: int, previous: int, current: int, change: int, median: int}>}
     */
    private static function noAnomalies(int $count, string $reason): array
    {
        return [
            'value' => null,
            'monthsOfData' => $count,
            'assumption' => self::STABLE_AMOUNT,
            'reliable' => false,
            'reason' => $reason,
            'changes' => [],
        ];
    }
}
