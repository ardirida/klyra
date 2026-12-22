<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * I movimenti ricorrenti guardati insieme: quanto pesano su un mese e quanti sono.
 *
 * Un sospeso non pesa su nessun mese; entrate e uscite hanno totali separati. Pura.
 */
final class Movement
{
    /** Il denaro che esce. */
    public const OUTGOING = MovementDirection::Outgoing->value;

    /** Il denaro che entra. */
    public const INCOMING = MovementDirection::Incoming->value;

    /** Le due direzioni. */
    public const DIRECTIONS = [self::OUTGOING, self::INCOMING];

    /** La spesa che non si può togliere. */
    public const NEEDED = MovementNecessity::Needed->value;

    /** La spesa a cui si può rinunciare. */
    public const OPTIONAL = MovementNecessity::Optional->value;

    /** Le due risposte ammesse. */
    public const NECESSITIES = [self::NEEDED, self::OPTIONAL];

    /** Il valore della colonna: uno se la spesa non si può togliere. */
    public const NEEDED_FLAG = 1;
    public const OPTIONAL_FLAG = 0;

    /** La scelta come valore della colonna, o null: nessun valore predefinito. */
    public static function flagOf(string $choice): ?int
    {
        return match ($choice) {
            self::NEEDED => self::NEEDED_FLAG,
            self::OPTIONAL => self::OPTIONAL_FLAG,
            default => null,
        };
    }

    /** La scelta che ha prodotto il valore della colonna. */
    public static function choiceOf(int $flag): string
    {
        return $flag === self::NEEDED_FLAG ? self::NEEDED : self::OPTIONAL;
    }

    /**
     * Quanti movimenti ci sono, in ogni direzione e stato: è il numero del limite.
     *
     * @param list<array{outgoing: bool, active: bool, essential: bool, frequency: string, movements: int, amount: int}> $groups
     */
    public static function total(array $groups): int
    {
        $counted = 0;

        foreach ($groups as $group) {
            $counted += $group['movements'];
        }

        return $counted;
    }

    /**
     * Il totale della selezione: movimenti, importo e quota mensile.
     *
     * L'importo ha senso solo con una periodicità comune, altrimenti è null.
     *
     * @param list<array{frequency: string, movements: int, amount: int, share: int}> $groups
     * @return array{movements: int, amount: ?int, share: int, frequency: ?string}
     */
    public static function selection(array $groups): array
    {
        $movements = 0;
        $amount = 0;
        $share = 0;
        $frequencies = [];

        foreach ($groups as $group) {
            $movements += $group['movements'];
            $amount += $group['amount'];
            $share += $group['share'];

            if ($group['movements'] > 0) {
                $frequencies[$group['frequency']] = true;
            }
        }

        return [
            'movements' => $movements,
            'amount' => count($frequencies) > 1 ? null : $amount,
            'share' => $share,
            'frequency' => count($frequencies) === 1 ? (string) array_key_first($frequencies) : null,
        ];
    }

    /**
     * Come cambiano entrate e uscite nei mesi a venire, per i movimenti con un inizio o una fine. Pura.
     *
     * Il mese della fine conta ancora; le uscite di risparmio spostano anche quello che si mette da parte.
     *
     * @param list<array{outgoing: bool, share: int, startsOn: ?string, endsOn: ?string, category?: string, bucket?: string}> $rows
     * @param string $today il giorno di riferimento, nella forma del database
     * @return list<array{month: int, incomeCents: int, expenseCents: int, keptCents: int, contributionCents: int}> in ordine di mese
     */
    public static function changes(array $rows, string $today, int $months): array
    {
        $now = self::monthIndex($today);

        if ($now === null || $months < 1) {
            return [];
        }

        $deltas = [];

        foreach ($rows as $row) {
            $start = $row['startsOn'] === null ? null : self::monthIndex($row['startsOn']);
            $end = $row['endsOn'] === null ? null : self::monthIndex($row['endsOn']);
            $future = $row['startsOn'] !== null && $row['startsOn'] > $today;
            $keys = [$row['outgoing'] ? 'expenseCents' : 'incomeCents'];

            if ($row['outgoing'] && ($row['bucket'] ?? '') === Budget::SAVINGS) {
                $keys[] = in_array($row['category'] ?? '', Budget::INVESTED_CATEGORIES, true) ? 'contributionCents' : 'keptCents';
            }

            foreach ($keys as $key) {
                if ($future && $start !== null) {
                    $from = max(0, $start - $now - 1);
                    $deltas[$from][$key] = ($deltas[$from][$key] ?? 0) + $row['share'];
                }

                if ($end !== null && $row['endsOn'] >= $today && (!$future || $start === null || $end >= $start)) {
                    $after = max(0, $end - $now);
                    $deltas[$after][$key] = ($deltas[$after][$key] ?? 0) - $row['share'];
                }
            }
        }

        ksort($deltas);
        $changes = [];

        foreach ($deltas as $month => $delta) {
            if ($month >= $months) {
                continue;
            }

            $changes[] = [
                'month' => $month,
                'incomeCents' => $delta['incomeCents'] ?? 0,
                'expenseCents' => $delta['expenseCents'] ?? 0,
                'keptCents' => $delta['keptCents'] ?? 0,
                'contributionCents' => $delta['contributionCents'] ?? 0,
            ];
        }

        return $changes;
    }

    /** Il mese di una data su una scala continua, o null. */
    private static function monthIndex(string $date): ?int
    {
        if (!CalendarDate::valid($date)) {
            return null;
        }

        return (int) substr($date, 0, CalendarDate::YEAR_DIGITS) * Frequency::MONTHS
            + (int) substr($date, CalendarDate::MONTH_AT, CalendarDate::PART_DIGITS) - Frequency::FIRST_MONTH;
    }

    /**
     * Quanto esce, quanto entra e che cosa resta ogni mese; il saldo può essere negativo.
     *
     * @param list<array{outgoing: bool, active: bool, current?: bool, essential: bool, frequency: string, movements: int, amount: int, share: int}> $groups
     * @return array{essential: int, optional: int, total: int, yearly: int, essentialCount: int, optionalCount: int, count: int, paused: int, incoming: int, incomingShare: int, incomingYearly: int, incomingCount: int, incomingPaused: int, net: int}
     */
    public static function monthly(array $groups): array
    {
        $outgoing = self::outgoingSums($groups);
        $incoming = self::incomingSums($groups);
        $total = $outgoing['essential'] + $outgoing['optional'];

        return [
            'essential' => $outgoing['essential'],
            'optional' => $outgoing['optional'],
            'total' => $total,
            'yearly' => $outgoing['yearly'],
            'essentialCount' => $outgoing['essentialCount'],
            'optionalCount' => $outgoing['optionalCount'],
            'count' => $outgoing['essentialCount'] + $outgoing['optionalCount'],
            'paused' => $outgoing['paused'],
            'incoming' => $incoming['incoming'],
            'incomingShare' => $incoming['incomingShare'],
            'incomingYearly' => $incoming['incomingYearly'],
            'incomingCount' => $incoming['incomingCount'],
            'incomingPaused' => $incoming['incomingPaused'],
            'net' => $incoming['incomingShare'] - $total,
        ];
    }

    /**
     * Le somme dei gruppi in uscita.
     *
     * @param list<array{outgoing: bool, active: bool, current?: bool, essential: bool, frequency: string, movements: int, amount: int, share: int}> $groups
     * @return array{essential: int, optional: int, yearly: int, essentialCount: int, optionalCount: int, paused: int}
     */
    private static function outgoingSums(array $groups): array
    {
        $essential = 0;
        $optional = 0;
        $yearly = 0;
        $essentialCount = 0;
        $optionalCount = 0;
        $paused = 0;

        foreach ($groups as $group) {
            if (!$group['outgoing']) {
                continue;
            }

            if (!$group['active']) {
                $paused += $group['movements'];

                continue;
            }

            if (!($group['current'] ?? true)) {
                continue;
            }

            $share = $group['share'];
            $yearly += Frequency::yearlyCents($group['amount'], $group['frequency']);

            if ($group['essential']) {
                $essential += $share;
                $essentialCount += $group['movements'];

                continue;
            }

            $optional += $share;
            $optionalCount += $group['movements'];
        }

        return [
            'essential' => $essential,
            'optional' => $optional,
            'yearly' => $yearly,
            'essentialCount' => $essentialCount,
            'optionalCount' => $optionalCount,
            'paused' => $paused,
        ];
    }

    /**
     * Le somme dei gruppi in entrata.
     *
     * @param list<array{outgoing: bool, active: bool, current?: bool, essential: bool, frequency: string, movements: int, amount: int, share: int}> $groups
     * @return array{incoming: int, incomingShare: int, incomingYearly: int, incomingCount: int, incomingPaused: int}
     */
    private static function incomingSums(array $groups): array
    {
        $incoming = 0;
        $incomingShare = 0;
        $incomingYearly = 0;
        $incomingCount = 0;
        $incomingPaused = 0;

        foreach ($groups as $group) {
            if ($group['outgoing']) {
                continue;
            }

            $incoming += $group['movements'];

            if (!$group['active']) {
                $incomingPaused += $group['movements'];

                continue;
            }

            if (!($group['current'] ?? true)) {
                continue;
            }

            $incomingShare += $group['share'];
            $incomingYearly += Frequency::yearlyCents($group['amount'], $group['frequency']);
            $incomingCount += $group['movements'];
        }

        return [
            'incoming' => $incoming,
            'incomingShare' => $incomingShare,
            'incomingYearly' => $incomingYearly,
            'incomingCount' => $incomingCount,
            'incomingPaused' => $incomingPaused,
        ];
    }
}
