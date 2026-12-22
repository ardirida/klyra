<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Come si divide il reddito di un mese, e quanto denaro regge la vita se il reddito si ferma.
 *
 * La ripartizione 50, 30, 20 è un riferimento, con due punti di tolleranza. Senza reddito le percentuali sono null. Pura.
 */
final class Budget
{
    /** Ciò che non si può togliere. */
    public const NEEDS = BudgetBucket::Needs->value;

    /** Ciò a cui si potrebbe rinunciare. */
    public const WANTS = BudgetBucket::Wants->value;

    /** Ciò che si mette da parte. */
    public const SAVINGS = BudgetBucket::Savings->value;

    /**
     * I tre gruppi, con i valori della colonna del database.
     *
     * @var list<string>
     */
    public const BUCKETS = [self::NEEDS, self::WANTS, self::SAVINGS];

    /**
     * La parte del reddito assegnata a ciascun gruppo.
     *
     * @var array<string, int>
     */
    public const TARGETS = [
        self::NEEDS => 50,
        self::WANTS => 30,
        self::SAVINGS => 20,
    ];

    /** Cento, il totale delle parti. */
    public const WHOLE = 100;

    /** Diecimila, i punti base del totale. */
    public const BASIS = 10000;

    /** La tolleranza dal riferimento, in punti base: due punti percentuali. */
    public const TOLERANCE = 200;

    /** Il gruppo supera il riferimento oltre la tolleranza. */
    public const ABOVE = BudgetPosition::Above->value;

    /** Il gruppo sta dentro la tolleranza. */
    public const ON_TARGET = BudgetPosition::OnTarget->value;

    /** Il gruppo resta sotto il riferimento oltre la tolleranza. */
    public const BELOW = BudgetPosition::Below->value;

    /** Il fondo di emergenza non si calcola: manca il bersaglio. */
    public const UNKNOWN = BudgetEmergency::Unknown->value;

    /** Il fondo di emergenza ha raggiunto il bersaglio. */
    public const COMPLETE = BudgetEmergency::Complete->value;

    /** Il fondo di emergenza cresce, e si sa in quanti mesi arriva. */
    public const FILLING = BudgetEmergency::Filling->value;

    /** Il fondo di emergenza non cresce: non avanza niente. */
    public const STALLED = BudgetEmergency::Stalled->value;

    /** Lo stipendio riportato alla media mensile, con arrotondamento intero uguale ovunque. */
    public static function monthlyIncome(int $amountCents, int $paymentsPerYear): int
    {
        if ($paymentsPerYear < 1 || $amountCents <= 0) {
            return 0;
        }

        $numerator = $amountCents * $paymentsPerYear;

        return intdiv(2 * $numerator + Frequency::MONTHS, 2 * Frequency::MONTHS);
    }

    /**
     * Entrate e saldo del mese: stipendio al mese, più entrate, meno uscite. È l'unica somma su questa domanda.
     *
     * @return array{salary: int, income: int, net: int}
     */
    public static function monthlyFlow(int $salaryCents, int $paymentsPerYear, int $incomingCents, int $outgoingCents): array
    {
        $salary = self::monthlyIncome($salaryCents, $paymentsPerYear);
        $income = $salary + $incomingCents;

        return ['salary' => $salary, 'income' => $income, 'net' => $income - $outgoingCents];
    }

    /** Quello che si mette da parte ogni mese: il saldo più le uscite di risparmio; negativo se si consuma. Pura. */
    public static function monthlySaving(int $netCents, int $setAsideCents): int
    {
        return $netCents + $setAsideCents;
    }

    /**
     * Le radici delle parole che dicono stipendio nel nome di un'entrata.
     *
     * @var list<string>
     */
    public const SALARY_WORDS = ['stipend', 'salari', 'busta paga', 'cedolin'];

    /** Quanto un'entrata può scostarsi dallo stipendio per somigliargli: il dieci per cento. */
    public const SALARY_TOLERANCE = 1000;

    /** Se un'entrata somiglia allo stipendio delle impostazioni, per nome o per importo. Pura. */
    public static function resemblesSalary(string $name, int $amountCents, string $frequency, int $salaryCents, int $paymentsPerYear): bool
    {
        if ($salaryCents <= 0 || $paymentsPerYear < 1) {
            return false;
        }

        $lowered = mb_strtolower($name);

        foreach (self::SALARY_WORDS as $word) {
            if (str_contains($lowered, $word)) {
                return true;
            }
        }

        if (!Frequency::known($frequency)) {
            return false;
        }

        $share = Frequency::monthlyCents($amountCents, $frequency);

        foreach ([$salaryCents, self::monthlyIncome($salaryCents, $paymentsPerYear)] as $reference) {
            if (abs($share - $reference) * self::BASIS <= $reference * self::SALARY_TOLERANCE) {
                return true;
            }
        }

        return false;
    }

    /**
     * La prima entrata che somiglia allo stipendio, o null.
     *
     * @param list<array{id: int, name: string, amount: int, frequency: string, distinct?: bool}> $incoming
     * @return array{id: int, name: string, amount: int, frequency: string, distinct?: bool}|null
     */
    public static function salaryTwin(array $incoming, int $salaryCents, int $paymentsPerYear): ?array
    {
        foreach ($incoming as $movement) {
            if ($movement['distinct'] ?? false) {
                continue;
            }

            if (self::resemblesSalary($movement['name'], $movement['amount'], $movement['frequency'], $salaryCents, $paymentsPerYear)) {
                return $movement;
            }
        }

        return null;
    }

    /**
     * I totali dei tre gruppi per la regola: nei risparmi entra anche il saldo del mese, che può essere negativo. Pura.
     *
     * @param array<string, int> $totals quanto pesa su un mese ciascun gruppo
     * @return array<string, int>
     */
    public static function ruleTotals(array $totals, int $netCents): array
    {
        $totals[self::SAVINGS] = self::monthlySaving($netCents, $totals[self::SAVINGS] ?? 0);

        return $totals;
    }

    /** Le uscite superano le entrate. */
    public const SAVINGS_DEFICIT = 'deficit';

    /** I risparmi non arrivano al riferimento. */
    public const SAVINGS_SHORT = 'short';

    /** Il riferimento c'è, ma meno della metà è messa da parte. */
    public const SAVINGS_IDLE = 'idle';

    /** Il riferimento c'è e almeno la metà è messa da parte. */
    public const SAVINGS_SET = 'set';

    /**
     * Che cosa dire dei risparmi sotto la regola; descrive e non consiglia, null senza reddito. Pura.
     *
     * @param int $restCents quello che resta a fine mese, negativo se le uscite superano le entrate
     * @return array{kind: string, amount: int}|null
     */
    public static function savingsReading(int $incomeCents, int $setAsideCents, int $restCents): ?array
    {
        if ($incomeCents <= 0) {
            return null;
        }

        if ($restCents < 0) {
            return ['kind' => self::SAVINGS_DEFICIT, 'amount' => -$restCents];
        }

        $saved = self::monthlySaving($restCents, $setAsideCents);
        $target = self::part($incomeCents, self::TARGETS[self::SAVINGS], self::WHOLE);

        if ($saved < $target) {
            return ['kind' => self::SAVINGS_SHORT, 'amount' => $target - $saved];
        }

        if (2 * $setAsideCents < $saved) {
            return ['kind' => self::SAVINGS_IDLE, 'amount' => $setAsideCents];
        }

        return ['kind' => self::SAVINGS_SET, 'amount' => $setAsideCents];
    }

    /**
     * Le categorie di risparmio che vanno in un investimento.
     *
     * @var list<string>
     */
    public const INVESTED_CATEGORIES = ['investments', 'crypto'];

    /**
     * In quale parte della regola finisce un'uscita: il risparmio lo decide la categoria, il resto la rinuncia. Pura.
     */
    public static function bucketOf(string $categoryBucket, bool $essential): string
    {
        if ($categoryBucket === self::SAVINGS) {
            return self::SAVINGS;
        }

        return $essential ? self::NEEDS : self::WANTS;
    }

    /**
     * Quanto pesa su un mese ciascuno dei tre gruppi; i sospesi non pesano e si contano a parte.
     *
     * @param list<array{bucket: string, category?: string, essential?: bool, active: bool, current?: bool, frequency: string, movements: int, amount: int, share: int}> $groups
     * @return array{totals: array<string, int>, counts: array<string, int>, total: int, count: int, paused: int, unknown: int, unknownCount: int, invested: int, kept: int}
     */
    public static function buckets(array $groups): array
    {
        $totals = array_fill_keys(self::BUCKETS, 0);
        $counts = array_fill_keys(self::BUCKETS, 0);
        $paused = 0;
        $unknown = 0;
        $unknownCount = 0;
        $invested = 0;
        $kept = 0;

        foreach ($groups as $group) {
            if (!$group['active']) {
                $paused += $group['movements'];

                continue;
            }

            if (!($group['current'] ?? true)) {
                continue;
            }

            $share = $group['share'];
            $bucket = isset($group['essential']) && in_array($group['bucket'], self::BUCKETS, true)
                ? self::bucketOf($group['bucket'], $group['essential'])
                : $group['bucket'];

            if (!isset($totals[$bucket])) {
                $unknown += $share;
                $unknownCount += $group['movements'];

                continue;
            }

            $totals[$bucket] += $share;
            $counts[$bucket] += $group['movements'];

            if ($bucket === self::SAVINGS) {
                if (in_array($group['category'] ?? '', self::INVESTED_CATEGORIES, true)) {
                    $invested += $share;
                } else {
                    $kept += $share;
                }
            }
        }

        return [
            'totals' => $totals,
            'counts' => $counts,
            'total' => array_sum($totals) + $unknown,
            'count' => array_sum($counts) + $unknownCount,
            'paused' => $paused,
            'unknown' => $unknown,
            'unknownCount' => $unknownCount,
            'invested' => $invested,
            'kept' => $kept,
        ];
    }

    /**
     * Il reddito diviso davvero contro il riferimento, o null senza reddito.
     *
     * @param array<string, int> $totals quanto pesa su un mese ciascun gruppo
     * @return array<string, array{actual: int, share: int, target: int, targetShare: int, delta: int, status: string}>|null
     */
    public static function rule(array $totals, int $incomeCents): ?array
    {
        if ($incomeCents <= 0) {
            return null;
        }

        $tolerance = self::part($incomeCents, self::TOLERANCE, self::BASIS);

        $targets = [];
        $given = 0;

        foreach (self::TARGETS as $bucket => $percent) {
            $targets[$bucket] = self::part($incomeCents, $percent, self::WHOLE);
            $given += $targets[$bucket];
        }

        $targets[array_key_last(self::TARGETS)] += $incomeCents - $given;
        $split = [];

        foreach (self::TARGETS as $bucket => $percent) {
            $actual = $totals[$bucket] ?? 0;
            $target = $targets[$bucket];
            $delta = $actual - $target;

            $split[$bucket] = [
                'actual' => $actual,
                'share' => self::share($actual, $incomeCents),
                'target' => $target,
                'targetShare' => intdiv($percent * self::BASIS, self::WHOLE),
                'delta' => $delta,
                'status' => match (true) {
                    $delta > $tolerance => self::ABOVE,
                    $delta < -$tolerance => self::BELOW,
                    default => self::ON_TARGET,
                },
            ];
        }

        return $split;
    }

    /** La parte del reddito che resta ogni mese, in punti base, anche negativa; null senza reddito. */
    public static function savingsRate(int $incomeCents, int $netCents): ?int
    {
        return $incomeCents <= 0 ? null : self::share($netCents, $incomeCents);
    }

    /**
     * Il fondo di emergenza: quanto dovrebbe essere, quanto è e quanto manca.
     *
     * @return array{state: string, target: int, covered: int, gap: int, share: ?int, months: ?int}
     */
    public static function emergency(
        int $availableCents,
        int $essentialMonthlyCents,
        int $months,
        int $netMonthlyCents,
    ): array {
        if ($essentialMonthlyCents <= 0 || $months <= 0) {
            return [
                'state' => self::UNKNOWN,
                'target' => 0,
                'covered' => $availableCents,
                'gap' => 0,
                'share' => null,
                'months' => null,
            ];
        }

        $target = $essentialMonthlyCents * $months;
        $gap = max(0, $target - $availableCents);
        $share = $availableCents <= 0 ? 0 : self::share($availableCents, $target);

        if ($gap === 0) {
            return [
                'state' => self::COMPLETE,
                'target' => $target,
                'covered' => $availableCents,
                'gap' => 0,
                'share' => $share,
                'months' => null,
            ];
        }

        return [
            'state' => $netMonthlyCents <= 0 ? self::STALLED : self::FILLING,
            'target' => $target,
            'covered' => $availableCents,
            'gap' => $gap,
            'share' => $share,
            'months' => $netMonthlyCents <= 0 ? null : intdiv($gap + $netMonthlyCents - 1, $netMonthlyCents),
        ];
    }

    /** Una frazione di un importo, arrotondata al centesimo con il mezzo lontano dallo zero. */
    public static function part(int $amountCents, int $numerator, int $denominator): int
    {
        return Projection::divide($amountCents * $numerator, $denominator);
    }

    /** La quota di un totale in punti base, anche negativa. */
    public static function share(int $amountCents, int $totalCents): int
    {
        if ($totalCents <= 0) {
            return 0;
        }

        return Projection::divide($amountCents * self::BASIS, $totalCents);
    }
}
