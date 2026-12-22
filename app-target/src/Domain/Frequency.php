<?php
declare(strict_types=1);

namespace Wf\Domain;

use RuntimeException;

/**
 * Ogni quanto torna un movimento, e quanto pesa su un mese.
 *
 * La quota mensile serve a confrontare e sommare, non a prevedere il saldo. Interi di centesimi, mezzo che sale. Pura.
 */
final class Frequency
{
    /** Ogni mese. */
    public const MONTHLY = FrequencyChoice::Monthly->value;

    /** Ogni due mesi. */
    public const BIMONTHLY = FrequencyChoice::Bimonthly->value;

    /** Ogni tre mesi. */
    public const QUARTERLY = FrequencyChoice::Quarterly->value;

    /** Ogni sei mesi. */
    public const BIANNUAL = FrequencyChoice::Biannual->value;

    /** Una volta all'anno. */
    public const ANNUAL = FrequencyChoice::Annual->value;

    /** Una volta ogni due anni. */
    public const BIENNIAL = FrequencyChoice::Biennial->value;

    /**
     * Le periodicità ammesse, dalla più fitta alla più rada.
     *
     * @var list<string>
     */
    public const CHOICES = [
        self::MONTHLY,
        self::BIMONTHLY,
        self::QUARTERLY,
        self::BIANNUAL,
        self::ANNUAL,
        self::BIENNIAL,
    ];

    /**
     * I mesi fra un addebito e il successivo, scritti solo qui.
     *
     * @var array<string, int>
     */
    public const STEP_MONTHS = [
        self::MONTHLY => 1,
        self::BIMONTHLY => 2,
        self::QUARTERLY => 3,
        self::BIANNUAL => 6,
        self::ANNUAL => 12,
        self::BIENNIAL => 24,
    ];

    /** I mesi di un anno. */
    public const MONTHS = 12;

    /** Il primo e l'ultimo giorno di addebito ammessi. */
    public const FIRST_DAY = 1;
    public const LAST_DAY = 31;

    /** Il primo e l'ultimo mese di addebito ammessi. */
    public const FIRST_MONTH = 1;
    public const LAST_MONTH = 12;

    /** Se la parola è una delle cadenze ammesse. */
    public static function known(string $frequency): bool
    {
        return isset(self::STEP_MONTHS[$frequency]);
    }

    /** Se la periodicità accetta il mese: tutte tranne la mensile. */
    public static function needsMonth(string $frequency): bool
    {
        return isset(self::STEP_MONTHS[$frequency]) && $frequency !== self::MONTHLY;
    }

    /** Se la periodicità ha bisogno anche dell'anno: quelle più rade di una volta all'anno. */
    public static function needsYear(string $frequency): bool
    {
        return (self::STEP_MONTHS[$frequency] ?? 0) > self::MONTHS;
    }

    /** Ogni quanti mesi torna una periodicità, o null se non esiste. */
    public static function stepMonths(string $frequency): ?int
    {
        return self::STEP_MONTHS[$frequency] ?? null;
    }

    /**
     * La quota mensile di un importo, con l'arrotondamento del motore.
     *
     * @throws RuntimeException se la periodicità non è fra quelle dichiarate
     */
    public static function monthlyCents(int $amountCents, string $frequency): int
    {
        return Projection::divide($amountCents, self::step($frequency));
    }

    /**
     * Il costo in un anno di un importo con quella periodicità.
     *
     * @throws RuntimeException se la periodicità non è fra quelle dichiarate
     */
    public static function yearlyCents(int $amountCents, string $frequency): int
    {
        return Projection::divide($amountCents * self::MONTHS, self::step($frequency));
    }

    /** Se un giorno di addebito è ammesso. */
    public static function validDay(int $day): bool
    {
        return $day >= self::FIRST_DAY && $day <= self::LAST_DAY;
    }

    /** Se un mese di addebito è ammesso. */
    public static function validMonth(int $month): bool
    {
        return $month >= self::FIRST_MONTH && $month <= self::LAST_MONTH;
    }

    /**
     * I mesi del passo di una periodicità che deve esistere.
     *
     * @throws RuntimeException se la periodicità non è fra quelle dichiarate
     */
    private static function step(string $frequency): int
    {
        $step = self::stepMonths($frequency);

        if ($step === null) {
            throw new RuntimeException('Periodicità non dichiarata: ' . $frequency . '.');
        }

        return $step;
    }
}
