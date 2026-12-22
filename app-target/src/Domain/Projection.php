<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Che cosa succede al patrimonio se le cose restano come oggi.
 *
 * Ogni risposta ha la stessa forma: valore, mesi di storico, ipotesi, affidabilità e, se manca, il motivo.
 */
final class Projection
{
    /** L'orizzonte massimo, in mesi: cinquant'anni. */
    public const MAX_HORIZON = 600;

    /** L'orizzonte minimo: un mese. */
    public const MIN_HORIZON = 1;

    /**
     * I mesi delle mensilità oltre la dodicesima: prima dicembre, poi giugno.
     *
     * @var list<int>
     */
    public const EXTRA_MONTHS = [12, 6];

    /** La finestra corta della media mobile, in mesi. */
    public const AVERAGE_SHORT = 3;

    /** La finestra lunga della media mobile, in mesi. */
    public const AVERAGE_LONG = 6;

    /** I mesi minimi per una tendenza: sei. */
    public const MIN_TREND_POINTS = 6;

    /** I punti massimi della tendenza, perché le somme restino intere. */
    public const MAX_POINTS = 600;

    /** Il valore massimo di un punto, in centesimi. */
    public const MAX_VALUE = 10000000000;

    /**
     * Gli orizzonti delle rate suggerite quando l'obiettivo non arriva: uno, due e tre anni.
     *
     * @var list<int>
     */
    public const GOAL_HORIZONS = [12, 24, 36];

    /** I valori di oggi restano quelli di domani. */
    public const CURRENT_VALUES = Assumption::CurrentValues->value;

    /** La serie è mensile e senza buchi. */
    public const REGULAR_SERIES = Assumption::RegularSeries->value;

    /** Si continua a mettere da parte quello di adesso. */
    public const CONSTANT_SAVING = Assumption::ConstantSaving->value;

    /** Senza reddito non c'è niente da proiettare. */
    public const NO_INCOME = Reason::NoIncome->value;

    /** L'orizzonte è fuori intervallo. */
    public const HORIZON_OUT_OF_RANGE = Reason::HorizonOutOfRange->value;

    /** La serie è troppo corta anche per una media. */
    public const NO_HISTORY = Reason::NoHistory->value;

    /** La serie regge una media ma non una direzione. */
    public const FEW_POINTS = Reason::FewPoints->value;

    /** La serie è troppo lunga o troppo grande per conti esatti. */
    public const OUT_OF_RANGE = Reason::OutOfRange->value;

    /** Un obiettivo nullo non è un obiettivo. */
    public const NO_TARGET = Reason::NoTarget->value;

    /** Senza risparmio l'obiettivo non si avvicina. */
    public const NO_SAVING = Reason::NoSaving->value;

    /** Il risparmio non colma quello che il rendimento toglie. */
    public const UNREACHABLE = Reason::Unreachable->value;

    /** L'obiettivo arriva troppo lontano per dirne la data. */
    public const BEYOND_HORIZON = Reason::BeyondHorizon->value;

    /** I punti base di un anno diviso in dodici mesi. */
    public const YEARLY_BASIS = Budget::BASIS * Frequency::MONTHS;

    /**
     * Il rendimento di un mese su un saldo, arrotondato con il mezzo lontano dallo zero; il tasso annuo è nominale.
     */
    public static function interest(int $balanceCents, int $annualRateBp): int
    {
        if ($balanceCents === 0 || $annualRateBp === 0) {
            return 0;
        }

        $negative = ($balanceCents < 0) !== ($annualRateBp < 0);
        $balance = $balanceCents < 0 ? -$balanceCents : $balanceCents;
        $rate = $annualRateBp < 0 ? -$annualRateBp : $annualRateBp;

        $whole = intdiv($balance, self::YEARLY_BASIS);
        $rest = $balance - $whole * self::YEARLY_BASIS;
        $cents = $whole * $rate + intdiv(2 * $rest * $rate + self::YEARLY_BASIS, 2 * self::YEARLY_BASIS);

        return $negative ? -$cents : $cents;
    }

    /**
     * Quanto resta da mettere da parte in ogni mese proiettato, in centesimi.
     *
     * Lo stipendio entra come busta paga, con la tredicesima a dicembre; le variazioni valgono dal loro mese.
     *
     * @param array{salaryCents: int, paymentsPerYear: int, recurringIncomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int, changes?: list<array{month: int, incomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int}>} $plan
     * @param int $firstMonth il mese solare del primo mese proiettato, da 1 a 12
     * @return list<int>
     */
    public static function savings(array $plan, int $months, int $firstMonth): array
    {
        if ($months < self::MIN_HORIZON || $months > self::MAX_HORIZON) {
            return [];
        }

        if ($firstMonth < Frequency::FIRST_MONTH || $firstMonth > Frequency::LAST_MONTH) {
            return [];
        }

        $salaryCents = $plan['salaryCents'];
        $paymentsPerYear = $plan['paymentsPerYear'];
        $extras = $paymentsPerYear - Frequency::MONTHS;

        if ($extras > 0) {
            $placed = min($extras, count(self::EXTRA_MONTHS));
            $carried = $salaryCents;
            $spread = $extras - count(self::EXTRA_MONTHS);
        } else {
            $placed = 0;
            $carried = 0;
            $spread = $paymentsPerYear;
        }

        $annual = $salaryCents > 0 && $spread > 0 ? $salaryCents * $spread : 0;
        $quotas = self::quotas($annual);
        $extraMonths = array_slice(self::EXTRA_MONTHS, 0, $placed);
        $series = [];
        $incoming = $plan['recurringIncomeCents'];
        $outgoing = $plan['expenseCents'];
        $kept = $plan['keptCents'] ?? 0;
        $changes = self::changesByMonth($plan);

        for ($step = 0; $step < $months; $step++) {
            foreach ($changes[$step] ?? [] as $change) {
                $incoming += $change['incomeCents'];
                $outgoing += $change['expenseCents'];
                $kept += $change['keptCents'] ?? 0;
            }

            $month = (($firstMonth - 1 + $step) % Frequency::MONTHS) + 1;
            $ordinary = $carried + $quotas[$month] + $incoming - $outgoing + $kept;
            $series[] = in_array($month, $extraMonths, true)
                ? $ordinary + $salaryCents
                : $ordinary;
        }

        return $series;
    }

    /**
     * Quanto va ogni mese nella pila investita.
     *
     * @param array{contributionCents?: int, changes?: list<array{month: int, contributionCents?: int}>} $plan
     * @return list<int>
     */
    public static function contributions(array $plan, int $months): array
    {
        if ($months < self::MIN_HORIZON || $months > self::MAX_HORIZON) {
            return [];
        }

        $contribution = $plan['contributionCents'] ?? 0;
        $changes = self::changesByMonth($plan);
        $series = [];

        for ($step = 0; $step < $months; $step++) {
            foreach ($changes[$step] ?? [] as $change) {
                $contribution += $change['contributionCents'] ?? 0;
            }

            $series[] = $contribution;
        }

        return $series;
    }

    /**
     * Le variazioni del piano per mese.
     *
     * @param array{changes?: list<array<string, int>>} $plan
     * @return array<int, list<array<string, int>>>
     */
    private static function changesByMonth(array $plan): array
    {
        $changes = [];

        foreach ($plan['changes'] ?? [] as $change) {
            $changes[$change['month']][] = $change;
        }

        return $changes;
    }

    /**
     * Le dodici quote di un totale annuo, una per mese solare.
     *
     * @return array<int, int> il mese solare verso la sua quota
     */
    private static function quotas(int $annual): array
    {
        $quotas = [];
        $given = 0;

        for ($index = 1; $index <= Frequency::MONTHS; $index++) {
            $running = self::divide($annual * $index, Frequency::MONTHS);
            $quotas[$index] = $running - $given;
            $given = $running;
        }

        return $quotas;
    }

    /**
     * Il patrimonio mese per mese e alla fine dell'orizzonte: il rendimento matura solo sulla pila investita.
     *
     * @param array{availableCents: int, investedCents: int} $holdings il denaro disponibile e quello investito, che frutta
     * @param array{salaryCents: int, paymentsPerYear: int, recurringIncomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int, changes?: list<array{month: int, incomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int}>} $plan come in savings()
     * @param int $firstMonth il mese solare del primo mese proiettato, da 1 a 12
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, series: list<int>, saved: int, growth: int}
     */
    public static function wealth(array $holdings, array $plan, int $annualReturnBp, int $months, int $firstMonth): array
    {
        $hasSalary = $plan['salaryCents'] > 0 && $plan['paymentsPerYear'] > 0;

        if (!$hasSalary && $plan['recurringIncomeCents'] <= 0) {
            return self::noWealth(self::NO_INCOME);
        }

        $monthly = self::savings($plan, $months, $firstMonth);

        if ($monthly === []) {
            return self::noWealth(self::HORIZON_OUT_OF_RANGE);
        }

        [$series, $saved, $growth] = self::growthOf(
            $monthly,
            self::contributions($plan, $months),
            ['invested' => $holdings['investedCents'], 'cash' => $holdings['availableCents']],
            $annualReturnBp,
        );

        return [
            'value' => $series[count($series) - 1],
            'monthsOfData' => 0,
            'assumption' => self::CURRENT_VALUES,
            'reliable' => true,
            'reason' => null,
            'series' => $series,
            'saved' => $saved,
            'growth' => $growth,
        ];
    }

    /**
     * La serie del patrimonio, il totale messo da parte e il rendimento maturato.
     *
     * @param list<int> $monthly il risparmio di ogni mese
     * @param list<int> $contributions quanto va in un investimento ogni mese
     * @param array{invested: int, cash: int} $start
     * @return array{0: list<int>, 1: int, 2: int}
     */
    private static function growthOf(array $monthly, array $contributions, array $start, int $annualReturnBp): array
    {
        $invested = $start['invested'];
        $cash = $start['cash'];
        $growth = 0;
        $saved = 0;
        $series = [];

        foreach ($monthly as $index => $saving) {
            $earned = self::interest($invested, $annualReturnBp);
            $contribution = $contributions[$index] ?? 0;
            $invested += $earned + $contribution;
            $growth += $earned;
            $cash += $saving;
            $saved += $saving + $contribution;
            $series[] = $invested + $cash;
        }

        return [$series, $saved, $growth];
    }

    /**
     * I mesi per arrivare a un obiettivo, e le rate per arrivarci in uno, due o tre anni; per eccesso.
     *
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, gap: int, needed: array<int, ?int>}
     */
    public static function goal(
        int $targetCents,
        int $savedCents,
        int $monthlySavingCents,
        int $annualReturnBp,
    ): array {
        if ($targetCents <= 0) {
            return self::noGoal(0, self::NO_TARGET, array_fill_keys(self::GOAL_HORIZONS, null));
        }

        $gap = max(0, $targetCents - $savedCents);
        $needed = self::instalments($targetCents, $savedCents, $gap, $annualReturnBp);

        if ($gap === 0) {
            return [
                'value' => 0,
                'monthsOfData' => 0,
                'assumption' => self::CONSTANT_SAVING,
                'reliable' => true,
                'reason' => null,
                'gap' => 0,
                'needed' => $needed,
            ];
        }

        if ($monthlySavingCents <= 0) {
            return self::noGoal($gap, self::NO_SAVING, $needed);
        }

        $months = self::monthsToTarget($targetCents, $savedCents, $monthlySavingCents, $annualReturnBp);

        if ($months === null) {
            return self::noGoal($gap, self::UNREACHABLE, $needed);
        }

        if ($months > self::MAX_HORIZON) {
            return self::noGoal($gap, self::BEYOND_HORIZON, $needed);
        }

        return [
            'value' => $months,
            'monthsOfData' => 0,
            'assumption' => self::CONSTANT_SAVING,
            'reliable' => true,
            'reason' => null,
            'gap' => $gap,
            'needed' => $needed,
        ];
    }

    /** Il mese in cui il montante supera l'obiettivo, o null se non lo supera mai. */
    private static function monthsToTarget(
        int $targetCents,
        int $savedCents,
        int $monthlySavingCents,
        int $annualReturnBp,
    ): ?int {
        if ($annualReturnBp === 0) {
            return intdiv($targetCents - $savedCents + $monthlySavingCents - 1, $monthlySavingCents);
        }

        $rate = $annualReturnBp / self::YEARLY_BASIS;
        $growth = 1 + $rate;

        if ($growth <= 0) {
            return null;
        }

        $ahead = $targetCents * $rate + $monthlySavingCents;
        $behind = $savedCents * $rate + $monthlySavingCents;

        if ($ahead <= 0 || $behind <= 0) {
            return null;
        }

        $months = log($ahead / $behind) / log($growth);

        if (!is_finite($months) || $months <= 0) {
            return null;
        }

        return (int) ceil($months);
    }

    /**
     * La rata mensile per arrivare all'obiettivo entro ogni orizzonte, mai negativa.
     *
     * @return array<int, ?int>
     */
    private static function instalments(int $targetCents, int $savedCents, int $gap, int $annualReturnBp): array
    {
        $needed = [];
        $rate = $annualReturnBp / self::YEARLY_BASIS;

        foreach (self::GOAL_HORIZONS as $horizon) {
            if ($gap === 0) {
                $needed[$horizon] = 0;

                continue;
            }

            if ($annualReturnBp === 0) {
                $needed[$horizon] = intdiv($gap + $horizon - 1, $horizon);

                continue;
            }

            $growth = 1 + $rate;

            if ($growth <= 0) {
                $needed[$horizon] = null;

                continue;
            }

            $compounded = $growth ** $horizon;
            $grown = $savedCents * $compounded;

            if ($grown >= $targetCents) {
                $needed[$horizon] = 0;

                continue;
            }

            $instalment = ($targetCents - $grown) * $rate / ($compounded - 1);
            $needed[$horizon] = is_finite($instalment) ? (int) ceil($instalment) : null;
        }

        return $needed;
    }

    /**
     * La divisione arrotondata del motore, con il mezzo lontano dallo zero, per ogni segno.
     *
     * @throws \InvalidArgumentException se il divisore è zero o un valore è il minimo degli interi
     */
    public static function divide(int $numerator, int $denominator): int
    {
        if ($denominator === 0 || $numerator === PHP_INT_MIN || $denominator === PHP_INT_MIN) {
            throw new \InvalidArgumentException('Divisione per zero o fuori dagli interi.');
        }

        $negative = ($numerator < 0) !== ($denominator < 0);
        $top = abs($numerator);
        $bottom = abs($denominator);
        $quotient = intdiv($top, $bottom);
        $rest = $top - $quotient * $bottom;

        if ($rest >= $bottom - $rest) {
            $quotient++;
        }

        return $negative ? -$quotient : $quotient;
    }

    /**
     * La proiezione che non si calcola, con il motivo.
     *
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, series: list<int>, saved: int, growth: int}
     */
    private static function noWealth(string $reason): array
    {
        return [
            'value' => null,
            'monthsOfData' => 0,
            'assumption' => self::CURRENT_VALUES,
            'reliable' => false,
            'reason' => $reason,
            'series' => [],
            'saved' => 0,
            'growth' => 0,
        ];
    }

    /**
     * L'obiettivo senza un numero di mesi, con quello che manca e le rate.
     *
     * @param array<int, ?int> $needed
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, gap: int, needed: array<int, ?int>}
     */
    private static function noGoal(int $gap, string $reason, array $needed): array
    {
        return [
            'value' => null,
            'monthsOfData' => 0,
            'assumption' => self::CONSTANT_SAVING,
            'reliable' => false,
            'reason' => $reason,
            'gap' => $gap,
            'needed' => $needed,
        ];
    }

    /**
     * La media degli ultimi mesi, o null se non riempiono la finestra.
     *
     * @param list<int> $series dalla più vecchia
     */
    public static function movingAverage(array $series, int $window): ?int
    {
        if ($window < 1 || count($series) < $window) {
            return null;
        }

        $sum = array_sum(array_slice($series, -$window));

        return self::divide($sum, $window);
    }

    /**
     * Dove va la spesa: la pendenza dei minimi quadrati, con le medie a tre e sei mesi.
     *
     * @param list<int> $series in centesimi, dalla più vecchia
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, average3: ?int, average6: ?int}
     */
    public static function trend(array $series): array
    {
        $series = array_values($series);
        $points = count($series);

        if ($points > self::MAX_POINTS) {
            return self::noTrend($points, self::OUT_OF_RANGE, null, null);
        }

        foreach ($series as $value) {
            if ($value > self::MAX_VALUE || $value < -self::MAX_VALUE) {
                return self::noTrend($points, self::OUT_OF_RANGE, null, null);
            }
        }

        $average3 = self::movingAverage($series, self::AVERAGE_SHORT);
        $average6 = self::movingAverage($series, self::AVERAGE_LONG);

        if ($points < self::AVERAGE_SHORT) {
            return self::noTrend($points, self::NO_HISTORY, $average3, $average6);
        }

        if ($points < self::MIN_TREND_POINTS) {
            return self::noTrend($points, self::FEW_POINTS, $average3, $average6);
        }

        return [
            'value' => self::slope($series),
            'monthsOfData' => $points,
            'assumption' => self::REGULAR_SERIES,
            'reliable' => true,
            'reason' => null,
            'average3' => $average3,
            'average6' => $average6,
        ];
    }

    /**
     * La pendenza dei minimi quadrati, in centesimi al mese.
     *
     * @param list<int> $series con le chiavi da zero, dalla più vecchia
     */
    private static function slope(array $series): int
    {
        $points = count($series);
        $sumX = 0;
        $sumY = 0;
        $sumXY = 0;
        $sumSquares = 0;

        foreach ($series as $step => $value) {
            $sumX += $step;
            $sumY += $value;
            $sumXY += $step * $value;
            $sumSquares += $step * $step;
        }

        $numerator = $points * $sumXY - $sumX * $sumY;
        $denominator = $points * $sumSquares - $sumX * $sumX;

        return self::divide($numerator, $denominator);
    }

    /**
     * La tendenza che non si calcola, con quello che si è potuto dire.
     *
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, average3: ?int, average6: ?int}
     */
    private static function noTrend(int $points, string $reason, ?int $average3, ?int $average6): array
    {
        return [
            'value' => null,
            'monthsOfData' => $points,
            'assumption' => self::REGULAR_SERIES,
            'reliable' => false,
            'reason' => $reason,
            'average3' => $average3,
            'average6' => $average6,
        ];
    }

}
