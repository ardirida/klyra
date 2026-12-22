<?php
declare(strict_types=1);

namespace Wf\View;

/** Quello che i numeri di un grafico dicono, calcolato prima che il parziale lo disegni. */
final class ChartFacts
{
    /**
     * Se non c'è niente da disegnare.
     *
     * @param list<array{values: list<int>}> $series
     * @param list<string> $labels
     */
    public static function nothing(string $shape, array $series, array $labels): bool
    {
        if ($series === [] || $labels === []) {
            return true;
        }

        return $shape === Chart::DONUT && array_sum($series[0]['values']) <= 0;
    }

    /**
     * I numeri della descrizione parlata.
     *
     * @param list<int> $leading la serie raccontata, non vuota
     * @param list<int> $values tutti i valori, non vuoto
     * @return array{first: int, last: int, lowest: int, highest: int, total: int}
     */
    public static function figures(array $leading, array $values): array
    {
        return [
            'first' => $leading[0],
            'last' => $leading[count($leading) - 1],
            'lowest' => min($values),
            'highest' => max($values),
            'total' => array_sum($values),
        ];
    }

    /**
     * Gli archi dell'anello in gradi, uno per voce positiva.
     *
     * @param list<int> $values con totale positivo
     * @return array<int, array{from: float, to: float}>
     */
    public static function arcs(array $values): array
    {
        $total = array_sum($values);
        $angle = 0.0;
        $arcs = [];

        foreach ($values as $index => $value) {
            if ($value <= 0) {
                continue;
            }

            $sweep = $value * Chart::FULL_TURN / $total;
            $arcs[$index] = ['from' => $angle, 'to' => $angle + $sweep];
            $angle += $sweep;
        }

        return $arcs;
    }

    /**
     * Se l'ultimo valore sta sulla soglia o sopra.
     *
     * @param list<int> $leading la serie raccontata, non vuota
     */
    public static function above(array $leading, int $threshold): bool
    {
        return $leading[count($leading) - 1] >= $threshold;
    }
}
