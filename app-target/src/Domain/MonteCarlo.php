<?php
declare(strict_types=1);

namespace Wf\Domain;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Non dove arriva il patrimonio, ma dove può arrivare.
 *
 * Molte storie con rendimento e spesa estratti a sorte; di ogni mese restano cinque percentili.
 * La sorgente casuale arriva come argomento, così con un seme fissato il risultato è determinato.
 */
final class MonteCarlo
{
    /** Storie massime: oltre il tetto il calcolo si rifiuta. */
    public const MAX_PATHS = 5000;

    /** Storie minime perché i percentili dicano qualcosa. */
    public const MIN_PATHS = 100;

    /** L'orizzonte più lungo, lo stesso delle altre proiezioni. */
    public const MAX_MONTHS = Projection::MAX_HORIZON;

    /** L'orizzonte più corto: un mese. */
    public const MIN_MONTHS = Projection::MIN_HORIZON;

    /**
     * I cinque percentili conservati di ogni mese.
     *
     * @var list<int>
     */
    public const LEVELS = [5, 25, 50, 75, 95];

    /** Il percentile della linea e quelli dei bordi. */
    public const MEDIAN = 50;
    public const LOWER = 5;
    public const UPPER = 95;

    /** I due che racchiudono metà delle storie. */
    public const NEAR_LOWER = 25;
    public const NEAR_UPPER = 75;

    /** I passi di un numero uniforme: un milione. */
    public const UNIFORM_STEPS = 1000000;

    /** I mesi recenti che misurano la variazione delle spese: dodici. */
    public const DEVIATION_WINDOW = Frequency::MONTHS;

    /** Sotto due valori non c'è dispersione. */
    public const MIN_DEVIATION_POINTS = 2;

    /** Mesi di fascia per ogni mese di storico: dieci. */
    public const HORIZON_MONTHS_PER_KNOWN_MONTH = 10;

    /** L'orizzonte minimo mostrato, in anni: uno. */
    public const MIN_HORIZON_YEARS = 1;

    /** La volatilità annua assunta sulla parte investita, in punti base: è un'ipotesi dichiarata. */
    public const DEVIATION_BP = 1000;


    /** La revisione del motore, nella chiave della cache: cresce quando il risultato cambierebbe. */
    public const REVISION = 3;

    /** Rendimento e spese oscillano attorno al loro valore atteso. */
    public const RANDOM_RETURNS = Assumption::RandomReturns->value;

    /** Le storie chieste sono troppe o troppo poche. */
    public const PATHS_OUT_OF_RANGE = Reason::PathsOutOfRange->value;

    /** Le cifre esadecimali dell'impronta che fanno il seme. */
    private const SEED_HEX_DIGITS = 15;

    /** La sorgente dei numeri uniformi con il suo seme: non serve un generatore crittografico. */
    public static function source(int $seed): callable
    {
        $random = new Randomizer(new Mt19937($seed));

        return static fn (): int => $random->getInt(0, self::UNIFORM_STEPS - 1);
    }

    /** Il seme che nasce dalla descrizione del calcolo. */
    public static function seed(string $description): int
    {
        return (int) hexdec(substr(hash('sha256', $description), 0, self::SEED_HEX_DIGITS));
    }

    /**
     * Due numeri normali da due uniformi, con Box-Muller.
     *
     * @param int $first  il primo numero uniforme, da zero a UNIFORM_STEPS meno uno
     * @param int $second il secondo, nello stesso intervallo
     * @return array{0: float, 1: float}
     * @throws RuntimeException se un numero cade fuori dall'intervallo dichiarato
     */
    public static function gaussian(int $first, int $second): array
    {
        if ($first < 0 || $first >= self::UNIFORM_STEPS || $second < 0 || $second >= self::UNIFORM_STEPS) {
            throw new RuntimeException('Numero uniforme fuori dall\'intervallo della sorgente.');
        }

        $radius = sqrt(-2.0 * log(($first + 1) / self::UNIFORM_STEPS));
        $angle = 2.0 * M_PI * ($second / self::UNIFORM_STEPS);

        return [$radius * cos($angle), $radius * sin($angle)];
    }

    /**
     * La variazione mese su mese della spesa, in centesimi, senza i mesi anomali; null se i valori non bastano.
     *
     * @param list<int> $values la serie mensile, dalla più vecchia
     */
    public static function deviation(array $values): ?int
    {
        $window = array_slice(array_values($values), -self::DEVIATION_WINDOW);
        $count = count($window);

        if ($count < self::MIN_DEVIATION_POINTS) {
            return null;
        }

        foreach ($window as $value) {
            if ($value > Projection::MAX_VALUE || $value < -Projection::MAX_VALUE) {
                return null;
            }
        }

        $usual = self::usual($window);
        $count = count($usual);

        if ($count < self::MIN_DEVIATION_POINTS) {
            return null;
        }

        $mean = array_sum($usual) / $count;
        $squares = 0.0;

        foreach ($usual as $value) {
            $distance = $value - $mean;
            $squares += $distance * $distance;
        }

        return (int) round(sqrt($squares / ($count - 1)));
    }

    /**
     * I mesi della finestra dentro l'abitudine, rispetto alla mediana.
     *
     * @param list<int> $window
     * @return list<int>
     */
    public static function usual(array $window): array
    {
        $median = Series::median($window);
        $spread = Series::median(array_map(
            static fn (int $value): int => $value < $median ? $median - $value : $value - $median,
            $window,
        ));
        $kept = [];

        foreach ($window as $value) {
            $distance = $value < $median ? $median - $value : $value - $median;

            if ($distance * Budget::BASIS > $median * Series::RELATIVE_THRESHOLD
                && $distance > Series::DEVIATION_FACTOR * $spread) {
                continue;
            }

            $kept[] = $value;
        }

        return $kept;
    }

    /**
     * I mesi di storico che hanno alimentato la dispersione.
     *
     * @param list<int> $values
     */
    public static function monthsOfData(array $values): int
    {
        return min(count($values), self::DEVIATION_WINDOW);
    }

    /** Gli anni di fascia mostrabili: dieci mesi per mese di storico, fra uno e il tetto. */
    public static function horizonYears(int $known, int $ceilingYears): int
    {
        $allowed = intdiv(max(0, $known) * self::HORIZON_MONTHS_PER_KNOWN_MONTH, Frequency::MONTHS);

        return max(self::MIN_HORIZON_YEARS, min($ceilingYears, $allowed));
    }

    /**
     * Il valore di rango di un percentile, senza interpolare.
     *
     * @param list<int> $sorted i valori ordinati dal più piccolo
     * @throws RuntimeException se i valori sono zero o il livello è fuori da uno e cento
     */
    public static function percentile(array $sorted, int $level): int
    {
        $count = count($sorted);

        if ($count === 0) {
            throw new RuntimeException('Percentile di una serie vuota.');
        }

        if ($level < 1 || $level > 100) {
            throw new RuntimeException('Livello di percentile fuori da uno e cento: ' . $level . '.');
        }

        $rank = (int) ceil($level * $count / 100);

        return $sorted[max(1, min($count, $rank)) - 1];
    }

    /**
     * Dove può arrivare il patrimonio, mese per mese, in centesimi.
     *
     * @param array{availableCents: int, investedCents: int} $holdings il denaro disponibile e quello investito, che frutta
     * @param array{salaryCents: int, paymentsPerYear: int, recurringIncomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int, changes?: list<array{month: int, incomeCents: int, expenseCents: int, keptCents?: int, contributionCents?: int}>} $plan come in Projection::savings()
     * @param array{annualReturnBp: int, deviationBp: int, spending: list<int>} $assumptions
     * @param array{months: int, paths: int, firstMonth: int} $run
     * @param callable(): int $uniform la sorgente dei numeri uniformi
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, bands: array<int, array<int, int>>, paths: int, months: int, deviation: int}
     */
    public static function simulate(array $holdings, array $plan, array $assumptions, array $run, callable $uniform): array
    {
        $months = $run['months'];
        $paths = $run['paths'];
        $known = self::monthsOfData($assumptions['spending']);
        $spread = self::deviation($assumptions['spending']);
        $hasSalary = $plan['salaryCents'] > 0 && $plan['paymentsPerYear'] > 0;
        $reason = self::inputFault($hasSalary, $plan['recurringIncomeCents'], $paths);

        if ($reason !== null) {
            return self::refusal($known, $reason, $paths, $months, $spread ?? 0);
        }

        $monthly = Projection::savings($plan, $months, $run['firstMonth']);

        if ($monthly === []) {
            return self::refusal($known, Projection::HORIZON_OUT_OF_RANGE, $paths, $months, $spread ?? 0);
        }

        $market = [
            'returnBp' => $assumptions['annualReturnBp'],
            'shock' => $assumptions['deviationBp'] * sqrt(Frequency::MONTHS),
            'spread' => (float) ($spread ?? 0),
        ];
        $start = [
            'invested' => $holdings['investedCents'],
            'cash' => $holdings['availableCents'],
            'contributions' => Projection::contributions($plan, $months),
        ];
        $bands = self::bands($monthly, $paths, $start, $market, $uniform);

        return self::outcome($bands, $known, $spread, $paths, count($monthly));
    }

    /** Il motivo per cui la simulazione non parte, o null. */
    private static function inputFault(bool $hasSalary, int $recurringIncomeCents, int $paths): ?string
    {
        if (!$hasSalary && $recurringIncomeCents <= 0) {
            return Projection::NO_INCOME;
        }

        if ($paths < self::MIN_PATHS || $paths > self::MAX_PATHS) {
            return self::PATHS_OUT_OF_RANGE;
        }

        return null;
    }

    /**
     * I percentili dei mesi che chiudono un anno, con le storie che avanzano insieme.
     *
     * @param list<int> $monthly il risparmio di ogni mese
     * @param array{invested: int, cash: int, contributions?: list<int>} $start
     * @param array{returnBp: int, shock: float, spread: float} $market
     * @param callable(): int $uniform
     * @return array<int, array<int, int>>
     */
    private static function bands(array $monthly, int $paths, array $start, array $market, callable $uniform): array
    {
        $annualReturnBp = $market['returnBp'];
        $shock = $market['shock'];
        $expenseSpread = $market['spread'];
        $invested = array_fill(0, $paths, $start['invested']);
        $cash = array_fill(0, $paths, $start['cash']);
        $bands = array_fill_keys(self::LEVELS, []);
        $lastIndex = count($monthly) - 1;

        foreach ($monthly as $index => $saving) {
            $recorded = ($index + 1) % Frequency::MONTHS === 0 || $index === $lastIndex;
            $contribution = $start['contributions'][$index] ?? 0;
            $totals = [];

            for ($path = 0; $path < $paths; $path++) {
                [$first, $second] = self::gaussian($uniform(), $uniform());

                $invested[$path] += Projection::interest(
                    $invested[$path],
                    $annualReturnBp + (int) round($first * $shock),
                );
                $invested[$path] += $contribution;
                $cash[$path] += $saving - (int) round($second * $expenseSpread);

                if ($recorded) {
                    $totals[] = $invested[$path] + $cash[$path];
                }
            }

            if (!$recorded) {
                continue;
            }

            sort($totals);

            foreach (self::LEVELS as $level) {
                $bands[$level][$index] = self::percentile($totals, $level);
            }
        }

        return $bands;
    }

    /**
     * Il risultato della simulazione.
     *
     * @param array<int, array<int, int>> $bands
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, bands: array<int, array<int, int>>, paths: int, months: int, deviation: int}
     */
    private static function outcome(array $bands, int $known, ?int $spread, int $paths, int $months): array
    {
        $median = $bands[self::MEDIAN];

        return [
            'value' => $median[$months - 1],
            'monthsOfData' => $known,
            'assumption' => self::RANDOM_RETURNS,
            'reliable' => $spread !== null && $known >= self::DEVIATION_WINDOW,
            'reason' => self::thinness($known, $spread),
            'bands' => $bands,
            'paths' => $paths,
            'months' => $months,
            'deviation' => $spread ?? 0,
        ];
    }

    /**
     * Perché la fascia va letta con cautela, o null: senza storico varia solo il rendimento.
     *
     * @param int|null $spread la dispersione misurata, null se non misurabile
     */
    private static function thinness(int $known, ?int $spread): ?string
    {
        if ($spread === null) {
            return Projection::NO_HISTORY;
        }

        return $known < self::DEVIATION_WINDOW ? Projection::FEW_POINTS : null;
    }

    /**
     * La simulazione che non si esegue, con il motivo.
     *
     * @return array{value: ?int, monthsOfData: int, assumption: string, reliable: bool, reason: ?string, bands: array<int, list<int>>, paths: int, months: int, deviation: int}
     */
    private static function refusal(int $known, string $reason, int $paths, int $months, int $spread): array
    {
        return [
            'value' => null,
            'monthsOfData' => $known,
            'assumption' => self::RANDOM_RETURNS,
            'reliable' => false,
            'reason' => $reason,
            'bands' => array_fill_keys(self::LEVELS, []),
            'paths' => $paths,
            'months' => $months,
            'deviation' => $spread,
        ];
    }
}
