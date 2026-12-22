<?php
declare(strict_types=1);

namespace Wf\View;

use RuntimeException;

/**
 * La geometria dei grafici, calcolata sul server: il disegno arriva con la pagina anche senza JavaScript.
 * Funzioni pure, valori interi nell'unità più piccola.
 */
final class Chart
{
    /** La spezzata, con l'area sotto quando la serie è una sola. */
    public const LINE = ChartShape::Line->value;

    /** Le barre, che partono sempre dallo zero. */
    public const BARS = ChartShape::Bars->value;

    /** L'anello, con la somma al centro. */
    public const DONUT = ChartShape::Donut->value;

    /** La fascia: bordo basso, bordo alto e la linea che la attraversa, in quest'ordine. */
    public const BAND = ChartShape::Band->value;

    /** Le forme ammesse. */
    public const SHAPES = [self::LINE, self::BARS, self::DONUT, self::BAND];

    /** Le serie di una fascia: due bordi e la linea. */
    public const BAND_SERIES = 3;

    /** Le serie di una fascia che sono bordi, senza linea propria. */
    public const BAND_EDGES = 2;

    public const WIDTH = 640;

    public const HEIGHT = 240;

    /** Lato del riquadro dell'anello, che è quadrato. */
    public const SIZE = 240;

    /** Margine interno uguale sui quattro lati; il foglio di stile usa lo stesso valore per le etichette. */
    public const PADDING = 10;

    public const RADIUS_OUTER = 108;

    /** Raggio del foro: sotto i due terzi l'anello diventa una torta. */
    public const RADIUS_INNER = 68;

    public const POINT_RADIUS = 4;

    /** Il segno di ogni posizione cromatica, per distinguere le serie anche in scala di grigi. */
    public const MARKERS = [1 => self::MARKER_CIRCLE, 2 => self::MARKER_SQUARE, 3 => self::MARKER_TRIANGLE, 4 => self::MARKER_DIAMOND, 5 => self::MARKER_CROSS];

    public const DIVISIONS = 4;

    /** Etichette dei periodi sempre visibili: a 320 pixel ne stanno quattro. */
    public const MAJOR_LABELS = 4;

    /** Tacche dei valori sempre visibili: in una colonna stretta ne stanno tre. */
    public const MAJOR_TICKS = 3;

    /** Oltre questi periodi le etichette secondarie non si mostrano. */
    public const DENSE_LABELS = 12;

    /** Soglie massime per disegno: con tre non si legge più quale serie sta rispetto a quale confine. */
    public const MAX_THRESHOLDS = 2;

    private const BAND_FILL = 0.72;

    /**
     * I segnaposto che la frase di descrizione può usare.
     *
     * @var list<string>
     */
    public const SUMMARY_FACTS = ['first', 'last', 'lowest', 'highest', 'total', 'points', 'series'];

    public const MARKER_CIRCLE = ChartMarker::Circle->value;

    public const MARKER_SQUARE = ChartMarker::Square->value;

    public const MARKER_TRIANGLE = ChartMarker::Triangle->value;

    public const MARKER_DIAMOND = ChartMarker::Diamond->value;

    public const MARKER_CROSS = ChartMarker::Cross->value;

    /** Le posizioni cromatiche, una per segno e colore. */
    public const SLOTS = 5;

    /** Lato del campione in legenda: quattro raggi del punto. */
    public const SWATCH_SIZE = self::POINT_RADIUS * 4;

    public const FULL_TURN = 360;

    /** Mezzo giro: oltre, l'arco della fetta è quello grande. */
    public const HALF_TURN = 180;

    /** Quarto di giro: lo zero degli angoli è alle dodici. */
    public const QUARTER_TURN = 90;

    public const DECADE = 10;

    /** Il passo delle divisioni si arrotonda a uno, due o cinque. */
    public const STEP_MULTIPLES = [1, 2, 5, 10];

    /** Apertura attorno a una serie piatta: un decimo del suo valore. */
    public const FLAT_SPREAD = 10;

    /** I fattori che danno ai cinque segni la stessa area, in raggi. */
    public const SQUARE_HALF_SIDE = 0.886;

    public const TRIANGLE_TOP = 1.347;

    public const TRIANGLE_HALF_BASE = 1.167;

    public const TRIANGLE_DROP = 0.674;

    public const DIAMOND_HALF_DIAGONAL = 1.253;

    /** Un intero scritto all'italiana: 123456 con due decimali diventa "1.234,56". */
    public static function figure(int $value, int $decimals): string
    {
        return Formatter::number($value, $decimals);
    }

    /** Il passo delle divisioni: uno, due o cinque per una potenza di dieci. */
    public static function step(int $span, int $divisions): int
    {
        if ($span <= 0 || $divisions <= 0) {
            throw new RuntimeException('Ampiezza o divisioni non positive: ' . $span . ', ' . $divisions . '.');
        }

        $rough = intdiv($span, $divisions) + (($span % $divisions) === 0 ? 0 : 1);
        $magnitude = 1;

        while ($magnitude * self::DECADE <= $rough) {
            $magnitude *= self::DECADE;
        }

        foreach (self::STEP_MULTIPLES as $multiple) {
            if ($magnitude * $multiple >= $rough) {
                return $magnitude * $multiple;
            }
        }

        throw new RuntimeException('Passo non trovato per ampiezza ' . $span . '.');
    }

    /**
     * Estremi e passo dell'asse dei valori. Le barre partono da zero, la spezzata no.
     *
     * @param list<int> $values tutti i valori di tutte le serie
     * @return array{0: int, 1: int, 2: int} basso, alto, passo
     */
    public static function bounds(array $values, bool $fromZero): array
    {
        if ($values === []) {
            throw new RuntimeException('Nessun valore da rappresentare.');
        }

        $low = min($values);
        $high = max($values);

        if ($fromZero) {
            $low = min(0, $low);
            $high = max(0, $high);
        }

        if ($low === $high) {
            $spread = max(1, intdiv(abs($low), self::FLAT_SPREAD));
            $low -= $spread;
            $high += $spread;
        }

        $step = self::step($high - $low, self::DIVISIONS);

        return [self::floorTo($low, $step), self::ceilTo($high, $step), $step];
    }

    /**
     * I valori delle divisioni, dal basso verso l'alto.
     *
     * @return list<int>
     */
    public static function divisions(int $low, int $high, int $step): array
    {
        if ($step <= 0 || $high <= $low) {
            throw new RuntimeException('Divisioni impossibili fra ' . $low . ' e ' . $high . '.');
        }

        $values = [];

        for ($value = $low; $value <= $high; $value += $step) {
            $values[] = $value;
        }

        return $values;
    }

    /** La posizione verticale di un valore: lo schermo cresce verso il basso. */
    public static function vertical(int $value, int $low, int $high): float
    {
        if ($high <= $low) {
            throw new RuntimeException('Intervallo dei valori non crescente: ' . $low . ', ' . $high . '.');
        }

        $usable = self::HEIGHT - (2 * self::PADDING);

        return round(self::HEIGHT - self::PADDING - ((($value - $low) / ($high - $low)) * $usable), 2);
    }

    /** La posizione orizzontale di un punto; con un punto solo è il centro. */
    public static function horizontal(int $index, int $count): float
    {
        if ($count <= 0 || $index < 0 || $index >= $count) {
            throw new RuntimeException('Punto ' . $index . ' fuori da una serie di ' . $count . '.');
        }

        $usable = self::WIDTH - (2 * self::PADDING);

        if ($count === 1) {
            return round(self::PADDING + ($usable / 2), 2);
        }

        return round(self::PADDING + ($index * $usable / ($count - 1)), 2);
    }

    /**
     * Il tracciato della spezzata.
     *
     * @param list<array{0: float, 1: float}> $points
     */
    public static function line(array $points): string
    {
        if ($points === []) {
            throw new RuntimeException('Spezzata senza punti.');
        }

        $commands = [];

        foreach ($points as $index => [$x, $y]) {
            $commands[] = ($index === 0 ? 'M' : 'L') . self::coordinate($x) . ' ' . self::coordinate($y);
        }

        return implode(' ', $commands);
    }

    /**
     * L'area sotto la spezzata, chiusa sulla quota dello zero o sull'estremo più vicino.
     *
     * @param list<array{0: float, 1: float}> $points
     */
    public static function area(array $points, int $low, int $high): string
    {
        if ($points === []) {
            throw new RuntimeException('Area senza punti.');
        }

        $base = self::vertical(max($low, min($high, 0)), $low, $high);
        $first = $points[0];
        $last = $points[count($points) - 1];

        return self::line($points)
            . ' L' . self::coordinate($last[0]) . ' ' . self::coordinate($base)
            . ' L' . self::coordinate($first[0]) . ' ' . self::coordinate($base)
            . ' Z';
    }

    /**
     * La superficie fra due spezzate.
     *
     * @param list<array{0: float, 1: float}> $lower il bordo basso, da sinistra a destra
     * @param list<array{0: float, 1: float}> $upper il bordo alto, da sinistra a destra
     * @throws RuntimeException se i bordi sono vuoti o di lunghezza diversa
     */
    public static function band(array $lower, array $upper): string
    {
        if ($lower === [] || count($lower) !== count($upper)) {
            throw new RuntimeException(
                'Fascia fra due bordi di ' . count($lower) . ' e ' . count($upper) . ' punti.',
            );
        }

        $back = array_reverse($lower);
        $commands = [self::line($upper)];

        foreach ($back as $point) {
            $commands[] = 'L' . self::coordinate($point[0]) . ' ' . self::coordinate($point[1]);
        }

        $commands[] = 'Z';

        return implode(' ', $commands);
    }

    /**
     * Il rettangolo di una barra, che parte dallo zero: un valore negativo scende.
     *
     * @param array{index: int, count: int, slot: int, slots: int} $place il periodo e la serie dentro il gruppo
     * @param array{low: int, high: int} $range
     * @return array{x: float, y: float, width: float, height: float}
     */
    public static function bar(int $value, array $place, array $range): array
    {
        ['index' => $index, 'count' => $count, 'slot' => $slot, 'slots' => $slots] = $place;
        ['low' => $low, 'high' => $high] = $range;

        if ($slots <= 0 || $slot < 0 || $slot >= $slots) {
            throw new RuntimeException('Serie ' . $slot . ' fuori da un gruppo di ' . $slots . '.');
        }

        if ($count <= 0 || $index < 0 || $index >= $count) {
            throw new RuntimeException('Barra ' . $index . ' fuori da una fascia di ' . $count . '.');
        }

        $usable = self::WIDTH - (2 * self::PADDING);
        $band = $usable / $count;
        $width = ($band * self::BAND_FILL) / $slots;
        $left = self::PADDING + ($index * $band) + (($band * (1 - self::BAND_FILL)) / 2) + ($slot * $width);

        $base = self::vertical(max($low, min($high, 0)), $low, $high);
        $top = self::vertical($value, $low, $high);

        return [
            'x' => round($left, 2),
            'y' => round(min($base, $top), 2),
            'width' => round($width, 2),
            'height' => round(abs($base - $top), 2),
        ];
    }

    /**
     * Dove cade un punto, in percento di larghezza e altezza.
     *
     * @return array{0: string, 1: string}
     */
    public static function place(float $x, float $y): array
    {
        return [
            self::coordinate(round($x / self::WIDTH * 100, 2)) . '%',
            self::coordinate(round($y / self::HEIGHT * 100, 2)) . '%',
        ];
    }

    /**
     * Il segno di una serie sul suo punto; le cinque forme hanno la stessa area.
     *
     * @param int $slot la posizione cromatica, da uno a cinque
     */
    public static function marker(int $slot, float $x, float $y): string
    {
        $shape = self::MARKERS[$slot] ?? null;

        if ($shape === null) {
            throw new RuntimeException('Posizione cromatica senza segno: ' . $slot . '.');
        }

        $radius = self::POINT_RADIUS;
        $coordinate = static fn (float $value): string => self::coordinate(round($value, 2));

        return match ($shape) {
            self::MARKER_CIRCLE => 'M' . $coordinate($x - $radius) . ' ' . $coordinate($y)
                . ' a' . $radius . ' ' . $radius . ' 0 1 0 ' . ($radius * 2) . ' 0'
                . ' a' . $radius . ' ' . $radius . ' 0 1 0 ' . (-$radius * 2) . ' 0 Z',

            self::MARKER_SQUARE => self::polygon([
                [$x - $radius * self::SQUARE_HALF_SIDE, $y - $radius * self::SQUARE_HALF_SIDE],
                [$x + $radius * self::SQUARE_HALF_SIDE, $y - $radius * self::SQUARE_HALF_SIDE],
                [$x + $radius * self::SQUARE_HALF_SIDE, $y + $radius * self::SQUARE_HALF_SIDE],
                [$x - $radius * self::SQUARE_HALF_SIDE, $y + $radius * self::SQUARE_HALF_SIDE],
            ]),

            self::MARKER_TRIANGLE => self::polygon([
                [$x, $y - $radius * self::TRIANGLE_TOP],
                [$x + $radius * self::TRIANGLE_HALF_BASE, $y + $radius * self::TRIANGLE_DROP],
                [$x - $radius * self::TRIANGLE_HALF_BASE, $y + $radius * self::TRIANGLE_DROP],
            ]),

            self::MARKER_DIAMOND => self::polygon([
                [$x, $y - $radius * self::DIAMOND_HALF_DIAGONAL],
                [$x + $radius * self::DIAMOND_HALF_DIAGONAL, $y],
                [$x, $y + $radius * self::DIAMOND_HALF_DIAGONAL],
                [$x - $radius * self::DIAMOND_HALF_DIAGONAL, $y],
            ]),

            default => 'M' . $coordinate($x - $radius) . ' ' . $coordinate($y - $radius)
                . ' L' . $coordinate($x + $radius) . ' ' . $coordinate($y + $radius)
                . ' M' . $coordinate($x + $radius) . ' ' . $coordinate($y - $radius)
                . ' L' . $coordinate($x - $radius) . ' ' . $coordinate($y + $radius),
        };
    }

    /**
     * I tratti osservato e stimato; il secondo parte dall'ultimo punto osservato.
     *
     * @param list<array{0: float, 1: float}> $points
     * @param int $observed quanti punti iniziali sono osservati
     * @return array{0: list<array{0: float, 1: float}>, 1: list<array{0: float, 1: float}>}
     */
    public static function segments(array $points, int $observed): array
    {
        if ($observed < 0 || $observed > count($points)) {
            throw new RuntimeException('Punti osservati ' . $observed . ' fuori da una serie di ' . count($points) . '.');
        }

        if ($observed === count($points)) {
            return [$points, []];
        }

        if ($observed === 0) {
            return [[], $points];
        }

        return [array_slice($points, 0, $observed), array_slice($points, $observed - 1)];
    }

    /**
     * Il tracciato chiuso di un poligono.
     *
     * @param list<array{0: float, 1: float}> $vertices
     */
    private static function polygon(array $vertices): string
    {
        $commands = [];

        foreach ($vertices as $index => [$x, $y]) {
            $commands[] = ($index === 0 ? 'M' : 'L') . self::coordinate(round($x, 2)) . ' ' . self::coordinate(round($y, 2));
        }

        $commands[] = 'Z';

        return implode(' ', $commands);
    }

    /** Una fetta dell'anello fra due angoli; il giro intero si disegna con due mezzi giri. */
    public static function slice(float $from, float $to): string
    {
        $sweep = $to - $from;

        if ($sweep <= 0) {
            throw new RuntimeException('Fetta di ampiezza non positiva: ' . $sweep . '.');
        }

        if ($sweep >= self::FULL_TURN) {
            return self::ring();
        }

        $large = $sweep > self::HALF_TURN ? 1 : 0;
        [$xo1, $yo1] = self::polar(self::RADIUS_OUTER, $from);
        [$xo2, $yo2] = self::polar(self::RADIUS_OUTER, $to);
        [$xi1, $yi1] = self::polar(self::RADIUS_INNER, $from);
        [$xi2, $yi2] = self::polar(self::RADIUS_INNER, $to);

        return 'M' . self::coordinate($xo1) . ' ' . self::coordinate($yo1)
            . ' A' . self::RADIUS_OUTER . ' ' . self::RADIUS_OUTER . ' 0 ' . $large . ' 1 '
            . self::coordinate($xo2) . ' ' . self::coordinate($yo2)
            . ' L' . self::coordinate($xi2) . ' ' . self::coordinate($yi2)
            . ' A' . self::RADIUS_INNER . ' ' . self::RADIUS_INNER . ' 0 ' . $large . ' 0 '
            . self::coordinate($xi1) . ' ' . self::coordinate($yi1)
            . ' Z';
    }

    /**
     * Le percentuali di un insieme, che sommano a cento: il resto va alle quote più penalizzate.
     *
     * @param list<int> $values valori non negativi
     * @return list<int>
     */
    public static function shares(array $values): array
    {
        foreach ($values as $value) {
            if ($value < 0) {
                throw new RuntimeException('Quota negativa in una ripartizione: ' . $value . '.');
            }
        }

        $total = array_sum($values);

        if ($total === 0) {
            return array_fill(0, count($values), 0);
        }

        $shares = [];
        $remainders = [];

        foreach ($values as $index => $value) {
            $shares[$index] = intdiv($value * 100, $total);
            $remainders[$index] = ($value * 100) % $total;
        }

        $left = 100 - array_sum($shares);

        arsort($remainders);

        foreach (array_keys($remainders) as $index) {
            if ($left <= 0) {
                break;
            }

            $shares[$index]++;
            $left--;
        }

        ksort($shares);

        return array_values($shares);
    }

    /**
     * Le etichette di un asse sempre visibili: la prima, l'ultima e altre a distanza uguale.
     *
     * @param int $keep quante restano visibili, estremi compresi
     * @return list<bool>
     */
    public static function majorLabels(int $count, int $keep = self::MAJOR_LABELS): array
    {
        if ($count <= 0) {
            throw new RuntimeException('Nessuna etichetta da distribuire.');
        }

        if ($keep < 2) {
            throw new RuntimeException('Etichette principali da tenere: ' . $keep . ', e la prima e l\'ultima sono due.');
        }

        if ($count <= $keep) {
            return array_fill(0, $count, true);
        }

        $major = array_fill(0, $count, false);
        $last = $count - 1;
        $gaps = $keep - 1;

        for ($position = 0; $position < $keep; $position++) {
            $major[(int) round($position * $last / $gaps)] = true;
        }

        return $major;
    }

    /**
     * La frase che descrive il grafico; un segnaposto senza fatto ferma la resa.
     *
     * @param array<string, string> $facts
     */
    public static function summary(string $format, array $facts): string
    {
        $sentence = Text::fill($format, array_intersect_key($facts, array_flip(self::SUMMARY_FACTS)));

        foreach (self::SUMMARY_FACTS as $name) {
            if (str_contains($sentence, Text::OPEN . $name . Text::CLOSE)) {
                throw new RuntimeException('Segnaposto senza valore nella descrizione: ' . $name . '.');
            }
        }

        return $sentence;
    }

    /** Una coordinata con due decimali, sempre uguale per la stessa serie. */
    public static function coordinate(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }

    /**
     * Il punto sul cerchio, con lo zero alle dodici.
     *
     * @return array{0: float, 1: float}
     */
    private static function polar(int $radius, float $degrees): array
    {
        $radians = ($degrees - self::QUARTER_TURN) * M_PI / self::HALF_TURN;
        $centre = self::SIZE / 2;

        return [
            $centre + ($radius * cos($radians)),
            $centre + ($radius * sin($radians)),
        ];
    }

    /** L'anello intero, come due mezzi giri. */
    private static function ring(): string
    {
        $centre = self::SIZE / 2;
        $outerLeft = $centre - self::RADIUS_OUTER;
        $outerRight = $centre + self::RADIUS_OUTER;
        $innerLeft = $centre - self::RADIUS_INNER;
        $innerRight = $centre + self::RADIUS_INNER;

        return 'M' . self::coordinate($outerLeft) . ' ' . self::coordinate($centre)
            . ' A' . self::RADIUS_OUTER . ' ' . self::RADIUS_OUTER . ' 0 1 1 ' . self::coordinate($outerRight) . ' ' . self::coordinate($centre)
            . ' A' . self::RADIUS_OUTER . ' ' . self::RADIUS_OUTER . ' 0 1 1 ' . self::coordinate($outerLeft) . ' ' . self::coordinate($centre)
            . ' Z'
            . ' M' . self::coordinate($innerLeft) . ' ' . self::coordinate($centre)
            . ' A' . self::RADIUS_INNER . ' ' . self::RADIUS_INNER . ' 0 1 0 ' . self::coordinate($innerRight) . ' ' . self::coordinate($centre)
            . ' A' . self::RADIUS_INNER . ' ' . self::RADIUS_INNER . ' 0 1 0 ' . self::coordinate($innerLeft) . ' ' . self::coordinate($centre)
            . ' Z';
    }

    /** Il multiplo del passo subito sotto un valore, anche quando il valore è negativo. */
    private static function floorTo(int $value, int $step): int
    {
        $rest = $value % $step;

        if ($rest === 0) {
            return $value;
        }

        return $value - $rest - ($value < 0 ? $step : 0);
    }

    /** Il multiplo del passo subito sopra un valore, anche quando il valore è negativo. */
    private static function ceilTo(int $value, int $step): int
    {
        $rest = $value % $step;

        if ($rest === 0) {
            return $value;
        }

        return $value - $rest + ($value > 0 ? $step : 0);
    }
}
