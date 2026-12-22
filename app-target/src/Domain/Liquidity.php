<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Il denaro usabile oggi e quello già impegnato, e le grandezze che ne dipendono.
 *
 * L'autonomia si calcola sul solo denaro disponibile; le altre valute si contano a parte. Pura.
 */
final class Liquidity
{
    /** Il denaro spendibile oggi. */
    public const AVAILABLE = LiquidityChoice::Available->value;

    /** Il denaro vincolato, investito o accantonato. */
    public const LOCKED = LiquidityChoice::Locked->value;

    /** Le due risposte ammesse. */
    public const CHOICES = [self::AVAILABLE, self::LOCKED];

    /** Il valore della colonna: uno se il denaro si può usare. */
    public const AVAILABLE_FLAG = 1;
    public const LOCKED_FLAG = 0;

    /** La scelta come valore della colonna, o null: nessun valore predefinito. */
    public static function flagOf(string $choice): ?int
    {
        return match ($choice) {
            self::AVAILABLE => self::AVAILABLE_FLAG,
            self::LOCKED => self::LOCKED_FLAG,
            default => null,
        };
    }

    /** La scelta che ha prodotto il valore della colonna. */
    public static function choiceOf(int $flag): string
    {
        return $flag === self::AVAILABLE_FLAG ? self::AVAILABLE : self::LOCKED;
    }

    /**
     * Il patrimonio diviso per disponibilità; nei totali entra solo la valuta di riferimento.
     *
     * @param list<array{currency: string, liquid: int, accounts: int, balance: int}> $groups
     * @return array{
     *     base: string,
     *     available: int,
     *     locked: int,
     *     total: int,
     *     availableCount: int,
     *     lockedCount: int,
     *     count: int,
     *     others: list<array{currency: string, accounts: int, balance: int}>
     * }
     */
    public static function wealth(array $groups, string $base): array
    {
        $available = 0;
        $locked = 0;
        $availableCount = 0;
        $lockedCount = 0;
        $others = [];

        foreach ($groups as $group) {
            $currency = (string) $group['currency'];
            $accounts = (int) $group['accounts'];
            $balance = (int) $group['balance'];

            if ($currency !== $base) {
                $seen = $others[$currency] ?? ['currency' => $currency, 'accounts' => 0, 'balance' => 0];
                $seen['accounts'] += $accounts;
                $seen['balance'] = self::sum($seen['balance'], $balance);
                $others[$currency] = $seen;

                continue;
            }

            if ((int) $group['liquid'] === self::AVAILABLE_FLAG) {
                $available = self::sum($available, $balance);
                $availableCount += $accounts;

                continue;
            }

            $locked = self::sum($locked, $balance);
            $lockedCount += $accounts;
        }

        ksort($others);

        return [
            'base' => $base,
            'available' => $available,
            'locked' => $locked,
            'total' => self::sum($available, $locked),
            'availableCount' => $availableCount,
            'lockedCount' => $lockedCount,
            'count' => $availableCount + $lockedCount,
            'others' => array_values($others),
        ];
    }

    /** La somma di due importi, o un'eccezione se non sta in un intero. */
    private static function sum(int $first, int $second): int
    {
        $total = $first + $second;

        if (!is_int($total)) {
            throw new \RuntimeException('Somma di saldi fuori dall\'intervallo dell\'intero.');
        }

        return $total;
    }

    /** I mesi coperti dal denaro disponibile per le spese essenziali, troncati; null senza spese. */
    public static function runwayMonths(int $availableCents, int $essentialMonthlyCents): ?int
    {
        if ($essentialMonthlyCents <= 0) {
            return null;
        }

        if ($availableCents <= 0) {
            return 0;
        }

        return intdiv($availableCents, $essentialMonthlyCents);
    }

    /** Dopo quanti giorni un saldo non guardato è vecchio: un mese. */
    public const STALE_DAYS = 30;

    /** Se il saldo di un conto è vecchio; un giorno illeggibile non lo è. */
    public static function stale(string $updatedOn, string $today): bool
    {
        $days = Schedule::daysBetween($updatedOn, $today);

        return $days !== null && $days > self::STALE_DAYS;
    }

    /**
     * I conti con il saldo vecchio.
     *
     * @param list<array{updated: string}> $accounts
     * @return list<array{updated: string}>
     */
    public static function staleOf(array $accounts, string $today): array
    {
        return array_values(array_filter($accounts, static fn (array $account): bool => self::stale($account['updated'], $today)));
    }
}
