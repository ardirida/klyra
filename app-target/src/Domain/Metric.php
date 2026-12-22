<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Come una misura diventa un aggregato, e un aggregato un numero leggibile.
 *
 * Le fasce non conservano gli istanti delle richieste; la somma esatta delle durate sta accanto ai conteggi. Pura.
 */
final class Metric
{
    /** La durata di una richiesta, misurata dal server. */
    public const REQUEST = MetricMeasure::Request->value;

    /** Il tempo al primo contenuto dipinto, misurato dal browser. */
    public const PAINT = MetricMeasure::Paint->value;

    /** Uno spegnimento degli effetti deciso dal browser: un conteggio, durata zero. */
    public const DEGRADE = MetricMeasure::Degrade->value;

    /** Una risposta della catena di cache, per livello: un conteggio, durata zero. */
    public const CACHE = MetricMeasure::Cache->value;

    /** Il tempo di blocco dei compiti lunghi fino al primo contenuto. */
    public const LONG_TASK = MetricMeasure::LongTask->value;

    /**
     * Le misure che la raccolta conosce.
     *
     * @var list<string>
     */
    public const MEASURES = [self::REQUEST, self::PAINT, self::DEGRADE, self::CACHE, self::LONG_TASK];

    /** Spegnimenti massimi per rilievo. */
    public const MAX_DEGRADATIONS = 100;

    /** Servita. */
    public const SERVED = MetricOutcome::Served->value;

    /** Respinta. */
    public const REFUSED = MetricOutcome::Refused->value;

    /** Guasta. */
    public const FAILED = MetricOutcome::Failed->value;

    /**
     * Gli esiti, distinti: un rifiuto è il prodotto che funziona, un guasto no.
     *
     * @var list<string>
     */
    public const OUTCOMES = [self::SERVED, self::REFUSED, self::FAILED];

    /** Il primo codice che conta come respinta. */
    public const REFUSED_STATUS = 400;

    /** Il primo codice che conta come guasto. */
    public const FAILED_STATUS = 500;

    /** Schermo non noto, come in ogni misura del server. */
    public const UNKNOWN = MetricDevice::Unknown->value;

    /** Schermo stretto. */
    public const NARROW = MetricDevice::Narrow->value;

    /** Schermo intermedio. */
    public const MEDIUM = MetricDevice::Medium->value;

    /** Schermo largo. */
    public const WIDE = MetricDevice::Wide->value;

    /**
     * Le fasce di schermo, più l'assenza.
     *
     * @var list<string>
     */
    public const DEVICES = [self::UNKNOWN, self::NARROW, self::MEDIUM, self::WIDE];

    /** Sotto questa larghezza lo schermo è stretto. */
    public const MEDIUM_FROM = 768;

    /** Da questa larghezza lo schermo è largo. */
    public const WIDE_FROM = 1024;

    /** La larghezza massima accettata. */
    public const MAX_WIDTH = 20000;

    /**
     * Gli estremi inferiori delle fasce di durata, in millisecondi; l'ultima è aperta.
     *
     * @var list<int>
     */
    public const BANDS = [0, 50, 100, 200, 350, 500, 1000, 2000, 5000];

    /** La durata massima accettata: oltre si porta all'ultima fascia. */
    public const MAX_MILLIS = 3600000;

    /** Il percentile della coda: il novantacinquesimo. */
    public const TAIL_PERCENTILE = 95;

    /**
     * I percentili esposti, nell'ordine di lettura.
     *
     * @var list<int>
     */
    public const SUMMARY_PERCENTILES = [50, 75, self::TAIL_PERCENTILE, 99];

    public const PER_MILLE = 1000;

    public const PER_CENT = 100;

    /** I secondi di un giorno, la finestra della raccolta. */
    public const DAY_SECONDS = 86400;

    public const MILLIS_PER_SECOND = 1000;

    /** La fascia di una durata; una durata negativa va nella prima. */
    public static function band(int $millis): int
    {
        $found = self::BANDS[0];

        foreach (self::BANDS as $lower) {
            if ($millis >= $lower) {
                $found = $lower;
            }
        }

        return $found;
    }

    /** L'estremo superiore di una fascia, o null per l'ultima. */
    public static function upperBound(int $band): ?int
    {
        $position = array_search($band, self::BANDS, true);

        if ($position === false || $position === count(self::BANDS) - 1) {
            return null;
        }

        return self::BANDS[$position + 1];
    }

    /** Una durata riportata dentro i limiti. */
    public static function clampMillis(int $millis): int
    {
        if ($millis < 0) {
            return 0;
        }

        return min($millis, self::MAX_MILLIS);
    }

    /** Gli spegnimenti da contare in un rilievo. */
    public static function degradations(?int $count): int
    {
        if ($count === null || $count <= 0) {
            return 0;
        }

        return min($count, self::MAX_DEGRADATIONS);
    }

    /** L'esito di un codice di risposta. */
    public static function outcomeOf(int $status): string
    {
        if ($status >= self::FAILED_STATUS) {
            return self::FAILED;
        }

        return $status >= self::REFUSED_STATUS ? self::REFUSED : self::SERVED;
    }

    /** La fascia di una larghezza di schermo; fuori scala è l'assenza. */
    public static function deviceOf(?int $width): string
    {
        if ($width === null || $width <= 0 || $width > self::MAX_WIDTH) {
            return self::UNKNOWN;
        }

        if ($width >= self::WIDE_FROM) {
            return self::WIDE;
        }

        return $width >= self::MEDIUM_FROM ? self::MEDIUM : self::NARROW;
    }

    /**
     * La fascia di un percentile, con il rango più vicino; null senza misure.
     *
     * @param array<int, int> $counts estremo della fascia verso il numero di misure
     */
    public static function percentileBand(array $counts, int $percentile): ?int
    {
        $total = 0;

        foreach (self::BANDS as $band) {
            $total += max(0, (int) ($counts[$band] ?? 0));
        }

        if ($total === 0) {
            return null;
        }

        $rank = intdiv($total * $percentile + self::PER_CENT - 1, self::PER_CENT);
        $rank = max(1, min($total, $rank));
        $seen = 0;

        foreach (self::BANDS as $band) {
            $seen += max(0, (int) ($counts[$band] ?? 0));

            if ($seen >= $rank) {
                return $band;
            }
        }

        return self::BANDS[count(self::BANDS) - 1];
    }

    /** Una parte del totale in millesimi, con divisione intera; null su totale zero. */
    public static function perMille(int $part, int $whole): ?int
    {
        if ($whole <= 0) {
            return null;
        }

        return intdiv($part * self::PER_MILLE * 2 + $whole, $whole * 2);
    }

    /** La capacità occupata, in millesimi: tempo speso diviso tempo disponibile. */
    public static function occupancyPerMille(int $totalMillis, int $workers, int $windowSeconds): ?int
    {
        if ($workers <= 0 || $windowSeconds <= 0) {
            return null;
        }

        $capacity = $workers * $windowSeconds * self::MILLIS_PER_SECOND;

        return self::perMille(max(0, $totalMillis), $capacity);
    }

    /** Se il numero è uno degli estremi dichiarati. */
    public static function isBand(int $band): bool
    {
        return in_array($band, self::BANDS, true);
    }
}
