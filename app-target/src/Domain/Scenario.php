<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Uno scenario: «e se invece», scritto come scostamento dai numeri di adesso.
 *
 * Sui parametri spostati si rifanno gli stessi calcoli del caso base, così la differenza misura solo lo scostamento. Pura.
 */
final class Scenario
{
    /** Lo scostamento mensile delle entrate, in centesimi con segno. */
    public const INCOME = ScenarioShift::Income->value;

    /** La spesa in più o in meno ogni mese, in centesimi con segno. */
    public const EXPENSE = ScenarioShift::Expense->value;

    /** Il rincaro delle uscite, in punti base con segno. */
    public const EXPENSE_SHARE = ScenarioShift::ExpenseShare->value;

    /** Lo scostamento del rendimento annuo, in punti base con segno. */
    public const RETURN_RATE = ScenarioShift::ReturnRate->value;

    /** I quattro scostamenti, nell'ordine di lettura. */
    public const SHIFTS = [self::INCOME, self::EXPENSE, self::EXPENSE_SHARE, self::RETURN_RATE];

    /** I due scostamenti in denaro. */
    public const AMOUNT_SHIFTS = [self::INCOME, self::EXPENSE];

    /** Il massimo di uno scostamento in denaro: un milione al mese. */
    public const MAX_AMOUNT_CENTS = 100000000;

    /** Il massimo di un rincaro: cento per cento. */
    public const MAX_SHARE_BP = Budget::BASIS;

    /** Il massimo dello scostamento del rendimento. */
    public const MAX_RATE_BP = Budget::BASIS;

    /** Gli estremi del rendimento risultante: perdita totale e raddoppio. */
    public const RATE_FLOOR = -Budget::BASIS;
    public const RATE_CEILING = Budget::BASIS;

    /**
     * Lo scenario che non sposta niente, cioè il caso base.
     *
     * @return array<string, int>
     */
    public static function unchanged(): array
    {
        return array_fill_keys(self::SHIFTS, 0);
    }

    /**
     * Gli scostamenti salvati, riportati alla forma attuale e dentro i limiti.
     *
     * @param array<array-key, mixed> $stored
     * @return array<string, int>
     */
    public static function read(array $stored): array
    {
        $shifts = self::unchanged();

        foreach (self::SHIFTS as $name) {
            $written = $stored[$name] ?? null;

            if (!is_int($written)) {
                continue;
            }

            $shifts[$name] = self::within($written, self::limitOf($name));
        }

        return $shifts;
    }

    /** Il valore assoluto massimo di ogni scostamento. */
    public static function limitOf(string $name): int
    {
        return match ($name) {
            self::INCOME, self::EXPENSE => self::MAX_AMOUNT_CENTS,
            self::EXPENSE_SHARE => self::MAX_SHARE_BP,
            default => self::MAX_RATE_BP,
        };
    }

    /**
     * Se lo scenario non sposta niente.
     *
     * @param array<string, int> $shifts
     */
    public static function still(array $shifts): bool
    {
        foreach (self::SHIFTS as $name) {
            if (($shifts[$name] ?? 0) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * I parametri con gli scostamenti applicati: prima il rincaro, poi la cifra; il risparmio non si tocca.
     *
     * @param int $outgoingCents le uscite mensili, compreso quello che si mette da parte
     * @param array<string, int> $shifts
     * @param int $setAsideCents la parte che si mette da parte, al mese
     * @return array{incoming: int, outgoing: int, raised: int, rate: int}
     */
    public static function apply(int $incomingCents, int $outgoingCents, int $rateBp, array $shifts, int $setAsideCents = 0): array
    {
        $read = self::read($shifts);
        $setAside = max(0, min($setAsideCents, $outgoingCents));
        $consumption = $outgoingCents - $setAside;
        $rise = Projection::divide($consumption * $read[self::EXPENSE_SHARE], Budget::BASIS);
        $raised = max(0, $consumption + $rise);

        return [
            'incoming' => $incomingCents + $read[self::INCOME],
            'outgoing' => max(0, $raised + $read[self::EXPENSE]) + $setAside,
            'raised' => $raised + $setAside,
            'rate' => self::within(
                $rateBp + $read[self::RETURN_RATE],
                self::RATE_CEILING,
                self::RATE_FLOOR,
            ),
        ];
    }

    /** La distanza fra due risultati dello stesso modello, o null. */
    public static function difference(?int $first, ?int $second): ?int
    {
        if ($first === null || $second === null) {
            return null;
        }

        return $first - $second;
    }

    /** Un valore riportato fra i suoi estremi. */
    private static function within(int $value, int $ceiling, ?int $floor = null): int
    {
        return max($floor ?? -$ceiling, min($ceiling, $value));
    }
}
