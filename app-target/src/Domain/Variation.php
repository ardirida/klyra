<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Quanto sono cambiati i numeri del quadro in una finestra di tempo, e la linea del loro andamento.
 *
 * Senza una fotografia abbastanza vecchia la variazione è null, non zero. Pura.
 */
final class Variation
{
    /** Le tre finestre: mese, anno, tutta la storia. */
    public const MONTH = VariationPeriod::Month->value;
    public const YEAR = VariationPeriod::Year->value;
    public const ALL = VariationPeriod::All->value;

    /** Le finestre nell'ordine in cui si offrono. */
    public const PERIODS = [self::MONTH, self::YEAR, self::ALL];

    /** La finestra predefinita: l'anno. */
    public const DEFAULT_PERIOD = self::YEAR;

    /** I punti della linea: dieci fine mese e adesso. */
    public const TREND_POINTS = 11;

    /** L'intero nella scala dei punti base. */
    public const BASIS = 10000;

    /**
     * La fotografia dei numeri da confrontare, calcolata come nel quadro.
     *
     * @param array{total: int, available: int} $wealth il patrimonio nella valuta di riferimento
     * @param array{total: int, essential: int, incomingShare: int} $monthly le quote mensili
     * @param int $needsCents le necessità del mese, come in Budget::buckets()
     * @return array{total: int, available: int, net: int, essential: int, needs: int}
     */
    public static function snapshot(array $wealth, array $monthly, int $declaredIncome, int $needsCents): array
    {
        return [
            'total' => $wealth['total'],
            'available' => $wealth['available'],
            'net' => $declaredIncome + $monthly['incomingShare'] - $monthly['total'],
            'essential' => $monthly['essential'],
            'needs' => $needsCents,
        ];
    }

    /** Se la finestra è fra quelle offerte. */
    public static function known(string $period): bool
    {
        return in_array($period, self::PERIODS, true);
    }

    /** Il giorno d'inizio della finestra, o null per tutta la storia. */
    public static function start(string $today, string $period): ?string
    {
        if (!self::known($period) || $period === self::ALL || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $today, $parts) !== 1) {
            return null;
        }

        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];

        if ($period === self::YEAR) {
            $year--;
        } else {
            $month--;

            if ($month < Frequency::FIRST_MONTH) {
                $month = Frequency::LAST_MONTH;
                $year--;
            }
        }

        return sprintf('%04d-%02d-%02d', $year, $month, min($day, Schedule::lastDay($year, $month)));
    }

    /**
     * La differenza fra adesso e allora, e la sua quota in punti base; null se allora era zero.
     *
     * @return array{delta: int, share: ?int}
     */
    public static function change(int $now, int $then): array
    {
        $delta = $now - $then;

        if ($then === 0) {
            return ['delta' => $delta, 'share' => null];
        }

        return ['delta' => $delta, 'share' => Projection::divide($delta * self::BASIS, abs($then))];
    }

    /**
     * I valori della linea, dal più vecchio: dieci fine mese e adesso, dove la storia arriva.
     *
     * @param list<array{day: string, value: int}> $history le fotografie, in qualunque ordine
     * @return list<int>
     */
    public static function trend(array $history, string $today, int $now): array
    {
        usort($history, static fn (array $a, array $b): int => strcmp($a['day'], $b['day']));

        if (preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $today, $parts) !== 1) {
            return [$now];
        }

        $values = [];
        $year = (int) $parts[1];
        $month = (int) $parts[2];

        for ($back = self::TREND_POINTS - 1; $back >= 1; $back--) {
            $y = $year;
            $m = $month - $back;

            while ($m < Frequency::FIRST_MONTH) {
                $m += Frequency::MONTHS;
                $y--;
            }

            $end = sprintf('%04d-%02d-%02d', $y, $m, Schedule::lastDay($y, $m));
            $value = null;

            foreach ($history as $row) {
                if ($row['day'] > $end) {
                    break;
                }

                $value = $row['value'];
            }

            if ($value !== null) {
                $values[] = $value;
            }
        }

        $values[] = $now;

        return $values;
    }
}
