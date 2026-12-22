<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Il piano di ammortamento alla francese di un finanziamento.
 *
 * Rata costante, importi in centesimi interi: le quote di capitale sommano il prestito e il residuo finale è zero. Pura.
 */
final class Loan
{
    /** La durata minima, in mesi. */
    public const MIN_TERM = 1;

    /** La durata massima, in mesi: cinquant'anni. */
    public const MAX_TERM = 600;

    /** Il tasso massimo, in punti base all'anno: cento per cento. */
    public const MAX_RATE_BP = 10000;

    /** Il capitale massimo, in centesimi. */
    public const MAX_PRINCIPAL = Projection::MAX_VALUE;

    /** Il capitale non è un capitale. */
    public const NO_PRINCIPAL = Reason::NoPrincipal->value;

    /** La durata è fuori intervallo. */
    public const TERM_OUT_OF_RANGE = Reason::TermOutOfRange->value;

    /** Il tasso è fuori intervallo. */
    public const RATE_OUT_OF_RANGE = Reason::RateOutOfRange->value;

    /** Le spese sono fuori intervallo. */
    public const FEES_OUT_OF_RANGE = Reason::FeesOutOfRange->value;

    /** La rata non paga nemmeno l'interesse del primo mese. */
    public const INSTALMENT_TOO_SMALL = Reason::InstalmentTooSmall->value;

    /** La rata arrotondata vale zero. */
    public const INSTALMENT_ZERO = Reason::InstalmentZero->value;

    /** I mesi di un gruppo del riepilogo per anni. */
    public const YEAR_MONTHS = Frequency::MONTHS;

    /**
     * L'uscita ricorrente della rata, o null se il piano non si calcola; con la data, finisce dove finisce il piano.
     *
     * @return array{amountCents: int, chargeDay: ?int, startsOn: ?string, endsOn: ?string}|null
     */
    public static function asOutgoing(int $principalCents, int $annualRateBp, int $termMonths, ?string $startsOn): ?array
    {
        $plan = self::plan($principalCents, $annualRateBp, $termMonths, 0);
        $instalment = $plan['instalment'];

        if ($instalment === null) {
            return null;
        }

        if ($startsOn === null || !CalendarDate::valid($startsOn)) {
            return ['amountCents' => $instalment, 'chargeDay' => null, 'startsOn' => null, 'endsOn' => null];
        }

        return [
            'amountCents' => $instalment,
            'chargeDay' => (int) substr($startsOn, CalendarDate::DAY_AT, CalendarDate::PART_DIGITS),
            'startsOn' => $startsOn,
            'endsOn' => Schedule::afterMonths($startsOn, $plan['instalments'] - 1),
        ];
    }

    /**
     * Se l'uscita della rata dice ancora quello che dice il piano. Pura.
     *
     * @param array{amount: int, frequency: string, endsOn: ?string} $outgoing
     * @param array{amountCents: int, endsOn: ?string}|null $planned
     */
    public static function matches(array $outgoing, ?array $planned): bool
    {
        if ($planned === null) {
            return true;
        }

        return $outgoing['amount'] === $planned['amountCents']
            && $outgoing['frequency'] === Frequency::MONTHLY
            && ($planned['endsOn'] === null || $outgoing['endsOn'] === $planned['endsOn']);
    }

    /** La rata costante in centesimi, o null; il tasso mensile è l'annuo diviso dodici. */
    public static function instalment(int $principalCents, int $annualRateBp, int $termMonths): ?int
    {
        if (self::refusalFor($principalCents, $annualRateBp, $termMonths, 0) !== null) {
            return null;
        }

        if ($annualRateBp === 0) {
            return Projection::divide($principalCents, $termMonths);
        }

        $monthly = $annualRateBp / Projection::YEARLY_BASIS;

        $grown = expm1($termMonths * log1p($monthly));

        if (!is_finite($grown) || $grown <= 0.0) {
            return null;
        }

        $value = $principalCents * $monthly * (1 + $grown) / $grown;

        if (!is_finite($value)) {
            return null;
        }

        $rounded = (int) round($value);

        if (abs($value - floor($value) - 0.5) > self::HALF_BAND * (1 + $value)) {
            return $rounded;
        }

        return self::exactInstalment($rounded, $principalCents, $annualRateBp, $termMonths);
    }

    /** La fascia attorno al mezzo centesimo dove la virgola mobile non basta. */
    private const HALF_BAND = 1e-12;

    /** Le unità di ogni cifra dei numeri a più cifre: dieci milioni. */
    private const LIMB = 10000000;

    /** La rata arrotondata con soli interi, quando la virgola mobile non sa decidere. */
    private static function exactInstalment(int $candidate, int $principalCents, int $annualRateBp, int $termMonths): int
    {
        $grown = self::power(Projection::YEARLY_BASIS + $annualRateBp, $termMonths);
        $flat = self::power(Projection::YEARLY_BASIS, $termMonths);
        $denominator = self::times(self::minus($grown, $flat), Projection::YEARLY_BASIS);
        $twiceNumerator = self::times(self::times(self::times($grown, $annualRateBp), $principalCents), 2);
        $rounded = max(0, $candidate);

        while ($rounded > 0 && self::compare($twiceNumerator, self::times($denominator, 2 * $rounded - 1)) < 0) {
            $rounded--;
        }

        while (self::compare($twiceNumerator, self::times($denominator, 2 * $rounded + 1)) >= 0) {
            $rounded++;
        }

        return $rounded;
    }

    /**
     * Una potenza intera in cifre di base dieci milioni, dalla meno significativa.
     *
     * @return list<int>
     */
    private static function power(int $base, int $exponent): array
    {
        $result = [1];

        for ($step = 0; $step < $exponent; $step++) {
            $result = self::times($result, $base);
        }

        return $result;
    }

    /**
     * Un numero a più cifre per un intero piccolo.
     *
     * @param list<int> $limbs
     * @return list<int>
     */
    private static function times(array $limbs, int $factor): array
    {
        $carry = 0;

        foreach ($limbs as $index => $limb) {
            $product = $limb * $factor + $carry;
            $limbs[$index] = $product % self::LIMB;
            $carry = intdiv($product, self::LIMB);
        }

        while ($carry > 0) {
            $limbs[] = $carry % self::LIMB;
            $carry = intdiv($carry, self::LIMB);
        }

        return $limbs;
    }

    /**
     * La differenza fra due numeri a più cifre, il primo non minore.
     *
     * @param list<int> $larger
     * @param list<int> $smaller
     * @return list<int>
     */
    private static function minus(array $larger, array $smaller): array
    {
        $borrow = 0;

        foreach ($larger as $index => $limb) {
            $difference = $limb - ($smaller[$index] ?? 0) - $borrow;
            $borrow = $difference < 0 ? 1 : 0;
            $larger[$index] = $difference + $borrow * self::LIMB;
        }

        while (count($larger) > 1 && $larger[count($larger) - 1] === 0) {
            array_pop($larger);
        }

        return $larger;
    }

    /**
     * Il confronto fra due numeri a più cifre.
     *
     * @param list<int> $left
     * @param list<int> $right
     */
    private static function compare(array $left, array $right): int
    {
        if (count($left) !== count($right)) {
            return count($left) <=> count($right);
        }

        for ($index = count($left) - 1; $index >= 0; $index--) {
            if ($left[$index] !== $right[$index]) {
                return $left[$index] <=> $right[$index];
            }
        }

        return 0;
    }

    /**
     * Il piano intero: rata, righe mese per mese e costo totale; chiude a zero.
     *
     * @return array{instalment: ?int, reason: ?string, months: list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}>, instalments: int, interest: int, fees: int, paid: int, total: int}
     */
    public static function plan(
        int $principalCents,
        int $annualRateBp,
        int $termMonths,
        int $feesCents,
    ): array {
        $refusal = self::refusalFor($principalCents, $annualRateBp, $termMonths, $feesCents);

        if ($refusal !== null) {
            return self::noPlan($refusal, $feesCents);
        }

        $instalment = self::instalment($principalCents, $annualRateBp, $termMonths);

        if ($instalment === null) {
            return self::noPlan(self::RATE_OUT_OF_RANGE, $feesCents);
        }

        if ($instalment === 0) {
            return self::noPlan(self::INSTALMENT_ZERO, $feesCents);
        }

        if ($termMonths > 1 && $instalment <= Projection::interest($principalCents, $annualRateBp)) {
            return self::noPlan(self::INSTALMENT_TOO_SMALL, $feesCents);
        }

        [$months, $interestTotal, $paidTotal] = self::schedule($principalCents, $annualRateBp, $termMonths, $instalment);

        return [
            'instalment' => $instalment,
            'reason' => null,
            'months' => $months,
            'instalments' => count($months),
            'interest' => $interestTotal,
            'fees' => $feesCents,
            'paid' => $paidTotal,
            'total' => $paidTotal + $feesCents,
        ];
    }

    /**
     * Le righe del piano, gli interessi e il totale pagato, per una rata già verificata.
     *
     * @return array{0: list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}>, 1: int, 2: int}
     */
    private static function schedule(int $principalCents, int $annualRateBp, int $termMonths, int $instalment): array
    {
        $remaining = $principalCents;
        $interestTotal = 0;
        $paidTotal = 0;
        $months = [];

        for ($month = 1; $month <= $termMonths && $remaining > 0; $month++) {
            $interest = Projection::interest($remaining, $annualRateBp);
            $repaid = $month === $termMonths ? $remaining : min($instalment - $interest, $remaining);
            $remaining -= $repaid;
            $interestTotal += $interest;
            $paidTotal += $repaid + $interest;

            $months[] = [
                'month' => $month,
                'instalment' => $repaid + $interest,
                'interest' => $interest,
                'principal' => $repaid,
                'remaining' => $remaining,
            ];
        }

        return [$months, $interestTotal, $paidTotal];
    }

    /**
     * Il piano per anni: pagato, interessi e debito a fine anno.
     *
     * @param list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}> $months
     * @return list<array{year: int, from: int, to: int, paid: int, interest: int, principal: int, remaining: int}>
     */
    public static function years(array $months): array
    {
        $years = [];

        foreach ($months as $row) {
            $year = intdiv($row['month'] - 1, self::YEAR_MONTHS) + 1;
            $current = $years[$year] ?? [
                'year' => $year,
                'from' => $row['month'],
                'to' => $row['month'],
                'paid' => 0,
                'interest' => 0,
                'principal' => 0,
                'remaining' => 0,
            ];

            $years[$year] = [
                'year' => $year,
                'from' => $current['from'],
                'to' => $row['month'],
                'paid' => $current['paid'] + $row['instalment'],
                'interest' => $current['interest'] + $row['interest'],
                'principal' => $current['principal'] + $row['principal'],
                'remaining' => $row['remaining'],
            ];
        }

        return array_values($years);
    }

    /**
     * I mesi di un anno del piano, contando da uno.
     *
     * @param list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}> $months
     * @return list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}>
     */
    public static function monthsOfYear(array $months, int $year): array
    {
        if ($year < 1) {
            return [];
        }

        return array_values(array_filter(
            $months,
            static fn (array $row): bool => intdiv($row['month'] - 1, self::YEAR_MONTHS) + 1 === $year,
        ));
    }

    /** Il motivo per cui i parametri non descrivono un finanziamento, o null; rata e piano rifiutano le stesse cose. */
    private static function refusalFor(
        int $principalCents,
        int $annualRateBp,
        int $termMonths,
        int $feesCents,
    ): ?string {
        if ($principalCents < 1 || $principalCents > self::MAX_PRINCIPAL) {
            return self::NO_PRINCIPAL;
        }

        if ($termMonths < self::MIN_TERM || $termMonths > self::MAX_TERM) {
            return self::TERM_OUT_OF_RANGE;
        }

        if ($annualRateBp < 0 || $annualRateBp > self::MAX_RATE_BP) {
            return self::RATE_OUT_OF_RANGE;
        }

        if ($feesCents < 0 || $feesCents > self::MAX_PRINCIPAL) {
            return self::FEES_OUT_OF_RANGE;
        }

        return null;
    }

    /**
     * Il piano che non si calcola, con il motivo e le spese.
     *
     * @return array{instalment: ?int, reason: ?string, months: list<array{month: int, instalment: int, interest: int, principal: int, remaining: int}>, instalments: int, interest: int, fees: int, paid: int, total: int}
     */
    private static function noPlan(string $reason, int $feesCents): array
    {
        $fees = $feesCents > 0 && $feesCents <= self::MAX_PRINCIPAL ? $feesCents : 0;

        return [
            'instalment' => null,
            'reason' => $reason,
            'months' => [],
            'instalments' => 0,
            'interest' => 0,
            'fees' => $fees,
            'paid' => 0,
            'total' => $fees,
        ];
    }

    /** Gli anni coperti da un piano di tanti mesi. */
    public static function yearsOf(int $months): int
    {
        return $months < 1 ? 0 : intdiv($months - 1, self::YEAR_MONTHS) + 1;
    }
}
