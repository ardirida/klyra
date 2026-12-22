<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * I tracciati dei disegni del quadro.
 *
 * Le curve passano per i punti senza oltrepassarli (interpolazione cubica monotona), così non mostrano
 * massimi o minimi che i numeri non hanno.
 */
final class Curve
{
    /** Un decimale basta: oltre il disegno non cambia. */
    private const DECIMALS = 1;

    /** Oltre questo valore la curva oltrepasserebbe un punto. */
    private const OVERSHOOT = 9.0;

    /**
     * Le ordinate dei valori nel riquadro; con estremi uguali una riga a metà altezza.
     *
     * @param list<int> $values
     * @return list<float>
     */
    public static function heights(array $values, int $low, int $high, float $top, float $bottom): array
    {
        if ($high <= $low) {
            return array_map(static fn (int $value): float => ($top + $bottom) / 2, $values);
        }

        return array_map(
            static fn (int $value): float => $bottom - ($value - $low) / ($high - $low) * ($bottom - $top),
            $values,
        );
    }

    /**
     * Le ascisse distribuite sulla larghezza.
     *
     * @return list<float>
     */
    public static function spread(int $count, float $width): array
    {
        if ($count < 2) {
            return array_fill(0, max(0, $count), 0.0);
        }

        return array_map(static fn (int $index): float => $width * $index / ($count - 1), range(0, $count - 1));
    }

    /**
     * La linea a segmenti dritti, vuota con meno di due punti.
     *
     * @param list<float> $xs
     * @param list<float> $ys
     */
    public static function polyline(array $xs, array $ys): string
    {
        if (count($xs) < 2 || count($xs) !== count($ys)) {
            return '';
        }

        $parts = ['M' . self::number($xs[0]) . ' ' . self::number($ys[0])];

        for ($index = 1; $index < count($xs); $index++) {
            $parts[] = 'L' . self::number($xs[$index]) . ' ' . self::number($ys[$index]);
        }

        return implode(' ', $parts);
    }

    /**
     * La curva morbida che passa per i punti, vuota con meno di due punti.
     *
     * @param list<float> $xs
     * @param list<float> $ys
     */
    public static function smooth(array $xs, array $ys, bool $continued = false): string
    {
        $count = count($xs);

        if ($count < 2 || $count !== count($ys)) {
            return '';
        }

        $tangents = self::tangents($xs, $ys);
        $parts = [($continued ? 'L' : 'M') . self::number($xs[0]) . ' ' . self::number($ys[0])];

        for ($index = 0; $index < $count - 1; $index++) {
            $step = ($xs[$index + 1] - $xs[$index]) / 3;
            $parts[] = 'C' . self::number($xs[$index] + $step) . ' ' . self::number($ys[$index] + $tangents[$index] * $step)
                . ', ' . self::number($xs[$index + 1] - $step) . ' ' . self::number($ys[$index + 1] - $tangents[$index + 1] * $step)
                . ', ' . self::number($xs[$index + 1]) . ' ' . self::number($ys[$index + 1]);
        }

        return implode(' ', $parts);
    }

    /**
     * Le tangenti dell'interpolazione monotona.
     *
     * @param list<float> $xs
     * @param list<float> $ys
     * @return list<float>
     */
    public static function tangents(array $xs, array $ys): array
    {
        $count = count($xs);
        $slopes = [];

        for ($index = 0; $index < $count - 1; $index++) {
            $width = $xs[$index + 1] - $xs[$index];
            $slopes[] = $width == 0.0 ? 0.0 : ($ys[$index + 1] - $ys[$index]) / $width;
        }

        $tangents = [$slopes[0]];

        for ($index = 1; $index < $count - 1; $index++) {
            $tangents[] = $slopes[$index - 1] * $slopes[$index] <= 0 ? 0.0 : ($slopes[$index - 1] + $slopes[$index]) / 2;
        }

        $tangents[] = $slopes[$count - 2];

        for ($index = 0; $index < $count - 1; $index++) {
            if ($slopes[$index] == 0.0) {
                $tangents[$index] = 0.0;
                $tangents[$index + 1] = 0.0;

                continue;
            }

            $before = $tangents[$index] / $slopes[$index];
            $after = $tangents[$index + 1] / $slopes[$index];
            $sum = $before * $before + $after * $after;

            if ($sum > self::OVERSHOOT) {
                $scale = 3 / sqrt($sum);
                $tangents[$index] = $scale * $before * $slopes[$index];
                $tangents[$index + 1] = $scale * $after * $slopes[$index];
            }
        }

        return array_values($tangents);
    }

    /** Una coordinata con il punto e al più un decimale. */
    public static function number(float $value): string
    {
        $written = sprintf('%.' . self::DECIMALS . 'F', round($value, self::DECIMALS) + 0.0);

        return str_ends_with($written, '.0') ? substr($written, 0, -2) : $written;
    }
}
