<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * La busta della settimana e la quota per le spese che non arrivano ogni mese.
 *
 * Le spese di ogni mese a cui si potrebbe rinunciare passano ogni lunedì su un conto a parte, l'anno diviso
 * cinquantadue settimane; quelle che tornano più di rado si mettono da parte ogni mese per la loro quota.
 * Interi di centesimi, arrotondamento del motore. Pura.
 */
final class Envelope
{
    /** Le settimane di un anno: il mese diviso quattro farebbe tredici mensilità invece di dodici. */
    public const WEEKS = 52;

    /** Quanto vale a settimana un importo annuo. */
    public static function weeklyCents(int $yearlyCents): int
    {
        return Projection::divide($yearlyCents, self::WEEKS);
    }

    /**
     * Le uscite di ogni mese in vigore, per parte della regola e categoria, con la loro quota della settimana.
     *
     * I risparmi restano fuori: sono bonifici fissi, non spese della settimana. Il totale è la somma delle righe
     * già arrotondate, così la tabella torna.
     *
     * @param list<array{bucket: string, category: string, essential: bool, active: bool, current: bool, frequency: string, amount: int}> $groups
     * @return array{wants: list<array{category: string, monthly: int, weekly: int}>, needs: list<array{category: string, monthly: int, weekly: int}>, monthly: int, weekly: int}
     */
    public static function weekly(array $groups): array
    {
        $sums = [Budget::WANTS => [], Budget::NEEDS => []];

        foreach ($groups as $group) {
            if (!$group['active'] || !$group['current'] || $group['frequency'] !== Frequency::MONTHLY) {
                continue;
            }

            $bucket = Budget::bucketOf($group['bucket'], $group['essential']);

            if (!isset($sums[$bucket])) {
                continue;
            }

            $sums[$bucket][$group['category']] = ($sums[$bucket][$group['category']] ?? 0) + $group['amount'];
        }

        $rows = [];

        foreach ($sums as $bucket => $categories) {
            arsort($categories);
            $rows[$bucket] = [];

            foreach ($categories as $category => $monthly) {
                $rows[$bucket][] = [
                    'category' => (string) $category,
                    'monthly' => $monthly,
                    'weekly' => self::weeklyCents(Frequency::yearlyCents($monthly, Frequency::MONTHLY)),
                ];
            }
        }

        return [
            'wants' => $rows[Budget::WANTS],
            'needs' => $rows[Budget::NEEDS],
            'monthly' => array_sum(array_column($rows[Budget::WANTS], 'monthly')),
            'weekly' => array_sum(array_column($rows[Budget::WANTS], 'weekly')),
        ];
    }

    /** I mesi di calendario da oggi a una data: zero nel mese di oggi, null se una data non esiste o è passata. */
    public static function monthsUntil(string $today, string $date): ?int
    {
        if (!CalendarDate::valid($today) || !CalendarDate::valid($date) || $date < $today) {
            return null;
        }

        $index = static fn (string $day): int => (int) substr($day, 0, 4) * Frequency::MONTHS + (int) substr($day, 5, 2);

        return $index($date) - $index($today);
    }

    /**
     * Quanto di un'uscita dovrebbe essere già da parte, se la quota si mette da parte all'inizio di ogni mese.
     *
     * È l'importo meno le quote che mancano prima della prossima volta, fra zero e l'importo intero; null se la
     * periodicità non è dichiarata o torna ogni mese.
     */
    public static function reserve(int $amountCents, string $frequency, int $monthsLeft): ?int
    {
        $step = Frequency::stepMonths($frequency);

        if ($step === null || $step === 1 || $monthsLeft < 0) {
            return null;
        }

        if ($monthsLeft >= $step) {
            return 0;
        }

        $left = Frequency::monthlyCents($amountCents, $frequency) * $monthsLeft;

        return max(0, min($amountCents, $amountCents - $left));
    }

    /**
     * Le uscite che tornano meno di una volta al mese, con la quota al mese e quanto dovrebbe essere già da parte.
     *
     * Un'uscita senza la prossima data entra nella quota al mese e resta fuori da quello già da parte, contata.
     *
     * @param list<array{id: int, name: string, amount: int, frequency: string, next: ?string}> $rows
     * @return array{rows: list<array{id: int, name: string, amount: int, frequency: string, next: ?string, monthly: int, reserve: ?int}>, monthly: int, reserve: int, unknown: int}
     */
    public static function setAside(array $rows, string $today): array
    {
        $out = [];
        $monthly = 0;
        $reserve = 0;
        $unknown = 0;

        foreach ($rows as $row) {
            if (!Frequency::known($row['frequency']) || $row['frequency'] === Frequency::MONTHLY) {
                continue;
            }

            $share = Frequency::monthlyCents($row['amount'], $row['frequency']);
            $left = $row['next'] === null ? null : self::monthsUntil($today, $row['next']);
            $kept = $left === null ? null : self::reserve($row['amount'], $row['frequency'], $left);

            $monthly += $share;

            if ($kept === null) {
                $unknown++;
            } else {
                $reserve += $kept;
            }

            $out[] = $row + ['monthly' => $share, 'reserve' => $kept];
        }

        return ['rows' => $out, 'monthly' => $monthly, 'reserve' => $reserve, 'unknown' => $unknown];
    }
}
