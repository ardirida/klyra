<?php
declare(strict_types=1);

/**
 * Il grafico: un disegno vettoriale composto dal server, con gli stessi numeri
 * in una tabella. Nessuno script: senza JavaScript si vede lo stesso disegno.
 *
 * @var array{name: string, shape: string, continuity?: ?string, thresholds?: list<array{label: string, value: int}>, aboveText?: string, belowText?: string, caption: string, captionHidden: bool, summary: string, note: ?string, decimals: int, unit: string, concealed?: bool, labels: list<string>, series: list<array{label: string, slot: int, values: list<int>, observed?: int}>, empty: array{filtered: bool, title: string, text: string, action: array{label: string, path: string}}, pending: bool, pendingText: string, dataLabel: string, periodColumn: string, shareColumn: string, guessLabel: string, readLabel: string} $component
 *
 * @markup slot, path, area, line, table, empty, y, guess, mark, at, readout
 */

use Wf\Domain\Money;
use Wf\View\Chart;
use Wf\View\ChartFacts;
use Wf\View\Component;
use Wf\View\Formatter;
use Wf\View\Text;

$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

if (preg_match('/^[a-z][a-z0-9-]*$/', $component['name']) !== 1) {
    throw new RuntimeException('Nome di grafico non utilizzabile come identificativo: ' . $component['name'] . '.');
}

if (!in_array($component['shape'], Chart::SHAPES, true)) {
    throw new RuntimeException('Forma di grafico non dichiarata: ' . $component['shape'] . '.');
}

// Senza serie, senza periodi o con un anello a zero non c'è niente da disegnare.
$nothing = ChartFacts::nothing($component['shape'], $component['series'], $component['labels']);


// Etichette e valori devono coincidere, come celle e intestazioni di una tabella.
foreach ($component['series'] as $position => $series) {
    if (($series['observed'] ?? count($series['values'])) > count($series['values'])) {
        throw new RuntimeException(
            'Serie ' . $position . ': ' . $series['observed'] . ' punti osservati su ' . count($series['values']) . '.',
        );
    }

    if (count($series['values']) !== count($component['labels'])) {
        throw new RuntimeException(
            'Serie ' . $position . ': ' . count($series['values']) . ' valori contro ' . count($component['labels']) . ' periodi.',
        );
    }

    if ($series['slot'] < 1 || $series['slot'] > Chart::SLOTS) {
        throw new RuntimeException('Serie ' . $position . ': posizione cromatica ' . $series['slot'] . ' fuori dalle cinque disponibili.');
    }
}

if (!$nothing && $component['shape'] === Chart::DONUT && count($component['series']) !== 1) {
    throw new RuntimeException('L\'anello rappresenta una ripartizione sola, non ' . count($component['series']) . '.');
}

if (!$nothing && $component['shape'] === Chart::BAND && count($component['series']) !== Chart::BAND_SERIES) {
    throw new RuntimeException(
        'La fascia si compone di ' . Chart::BAND_SERIES . ' serie, non ' . count($component['series']) . '.',
    );
}

// Le soglie: al più quante il tetto ammette, e mai sull'anello.
$thresholds = $component['thresholds'] ?? [];

if (count($thresholds) > Chart::MAX_THRESHOLDS) {
    throw new RuntimeException(
        count($thresholds) . ' soglie su un disegno che ne ammette ' . Chart::MAX_THRESHOLDS . '.',
    );
}

if ($thresholds !== [] && $component['shape'] === Chart::DONUT) {
    throw new RuntimeException('Una ripartizione non ha un asse su cui disegnare una soglia.');
}

$id = 'chart-' . $escape($component['name']);

// Il nome con cui due rese dello stesso disegno si riconoscono.
$continuity = ($component['continuity'] ?? null) === null
    ? ''
    : ' data-wf-continuity="' . $escape((string) $component['continuity']) . '"';
$decimals = $component['decimals'];
$unit = $component['unit'];

// Con gli importi nascosti i numeri in valuta diventano il velo, il tratto resta.
$veiled = ($component['concealed'] ?? false) && preg_match(Money::CURRENCY_SHAPE, $unit) === 1;

/** Il numero di un valore, oppure il velo. */
$figure = (static fn(int $value): string => $veiled ? Formatter::VEIL : Chart::figure($value, $decimals));

/** Il valore con la sua unità. */
$reading = (static fn(int $value): string => $figure($value) . ($unit === '' ? '' : ' ' . $unit));

$values = [];

foreach ($component['series'] as $series) {
    foreach ($series['values'] as $value) {
        $values[] = $value;
    }
}

$isDonut = $component['shape'] === Chart::DONUT;
$isBand = $component['shape'] === Chart::BAND;
$shares = $isDonut && !$nothing ? Chart::shares($component['series'][0]['values']) : [];

// La serie che la descrizione racconta: nella fascia è la linea, non il bordo basso.
$leading = $nothing ? [] : $component['series'][$isBand ? Chart::BAND_EDGES : 0]['values'];

// I fatti della descrizione escono dai valori disegnati.
$facts = $nothing ? [] : [
    'points' => (string) count($component['labels']),
    'series' => (string) count($component['series']),
] + array_map($reading, ChartFacts::figures($leading, $values));

$summary = $nothing ? '' : Chart::summary($component['summary'], $facts);

// L'alternativa testuale: che cosa è il grafico e che cosa mostra.
$alternative = $component['caption'] . '. ' . $summary;

// Le colonne della tabella: i periodi, una per serie e, nell'anello, la quota.
$columns = [['label' => $component['periodColumn'], 'numeric' => false]];

foreach ($component['series'] as $series) {
    $columns[] = ['label' => $series['label'], 'numeric' => true];
}

$rows = [];

foreach ($component['labels'] as $index => $label) {
    $cells = [$label];

    foreach ($component['series'] as $series) {
        $cells[] = $reading($series['values'][$index]);
    }

    if ($isDonut && !$nothing) {
        $cells[] = $shares[$index] . '%';
    }

    $rows[] = ['cells' => $cells, 'current' => false];
}

if ($isDonut) {
    $columns[] = ['label' => $component['shareColumn'], 'numeric' => true];
}

$table = $nothing ? '' : Component::render(Component::TABLE, [
    'caption' => $component['caption'],
    'captionHidden' => true,
    'numeric' => true,
    'columns' => $columns,
    'rows' => $rows,
]);

// La geometria si calcola prima di stampare, così un errore non lascia mezza figura.
$count = count($component['labels']);
$isBars = $component['shape'] === Chart::BARS;
$slots = count($component['series']);
$slices = [];
$plots = [];
$ticks = [];
$rules = [];
$marks = [];
$major = [];
$majorTicks = [];
$band = null;
$estimated = false;
$probe = [];

// La colonna dei valori si allarga con la tacca più lunga.
$glyphs = Formatter::GLYPH_FLOOR;

if ($component['pending'] || $nothing) {
    // Nessuna figura: il riquadro tiene il posto o lascia parlare lo stato vuoto.
} elseif ($isDonut) {
    foreach (ChartFacts::arcs($component['series'][0]['values']) as $index => $arc) {
        $slices[] = [
            'path' => Chart::slice($arc['from'], $arc['to']),
            'label' => $component['labels'][$index],
            'reading' => $reading($component['series'][0]['values'][$index]),
            'share' => $shares[$index],
            'slot' => (($index % Chart::SLOTS) + 1),
        ];
    }
} else {
    [$low, $high, $step] = Chart::bounds($values, $isBars);
    $ticks = array_reverse(Chart::divisions($low, $high, $step));
    $major = Chart::majorLabels($count);

    // Le tacche secondarie restano nel markup e il foglio le nasconde se manca spazio.
    $majorTicks = Chart::majorLabels(count($ticks), Chart::MAJOR_TICKS);
    $glyphs = Formatter::glyphs(array_reduce(
        $ticks,
        static fn (string $longest, int $tick): string => mb_strlen($figure($tick)) > mb_strlen($longest) ? $figure($tick) : $longest,
        '',
    ));

    // Una soglia fuori dall'intervallo resta solo in legenda.
    foreach ($thresholds as $threshold) {
        $inside = $threshold['value'] >= $low && $threshold['value'] <= $high;
        $marks[] = [
            'label' => $threshold['label'],
            'value' => $threshold['value'],
            'reading' => $reading($threshold['value']),
            'drawn' => $inside,
            'y' => $inside ? Chart::coordinate(Chart::vertical($threshold['value'], $low, $high)) : 0,
            'above' => ChartFacts::above($leading, $threshold['value']),
        ];
    }

    foreach ($ticks as $tick) {
        $rules[] = [
            'y' => Chart::coordinate(Chart::vertical($tick, $low, $high)),
            // La riga dello zero si distingue quando lo zero cade nell'intervallo.
            'zero' => $tick === 0 && $low < 0 && $high > 0,
        ];
    }

    $shapes = [];

    foreach ($component['series'] as $slot => $series) {
        $points = [];
        $observed = $series['observed'] ?? count($series['values']);

        foreach ($series['values'] as $index => $value) {
            $place = [Chart::horizontal($index, $count), Chart::vertical($value, $low, $high)];
            $bar = $isBars
                ? Chart::bar(
                    $value,
                    ['index' => $index, 'count' => $count, 'slot' => $slot, 'slots' => $slots],
                    ['low' => $low, 'high' => $high],
                )
                : null;

            // Il segno di una barra sta dentro il suo estremo.
            $inset = $isBars ? ($value < 0 ? -Chart::POINT_RADIUS * 2 : Chart::POINT_RADIUS * 2) : 0;

            $points[] = [
                'x' => $place[0],
                'y' => $place[1],
                'bar' => $bar,
                'at' => Chart::place($isBars ? $bar['x'] + $bar['width'] / 2 : $place[0], $place[1]),
                'mark' => Chart::marker($series['slot'], 0, $inset),
                'estimated' => $index >= $observed,
                'minor' => !$major[$index],
            ];
        }

        $shape = array_map(static fn (array $point): array => [$point['x'], $point['y']], $points);
        $shapes[] = $shape;

        // I bordi della fascia non hanno linea né punti.
        $edge = $isBand && $slot < Chart::BAND_EDGES;

        // Tratto osservato e tratto stimato sono due tracciati che si toccano.
        [$firm, $guessed] = Chart::segments($shape, $observed);
        $estimated = $estimated || $guessed !== [];

        $plots[] = [
            'slot' => $series['slot'],
            'points' => $edge ? [] : $points,
            'line' => ($isBars || $edge || $firm === []) ? '' : Chart::line($firm),
            'guess' => ($isBars || $edge || $guessed === []) ? '' : Chart::line($guessed),
            'area' => (!$isBars && !$isBand && $slots === 1) ? Chart::area($shape, $low, $high) : '',
        ];
    }

    if ($isBand) {
        $band = [
            'slot' => $component['series'][0]['slot'],
            'path' => Chart::band($shapes[0], $shapes[1]),
        ];
    }
}

// Le aree sensibili, una per periodo, si leggono con dito, puntatore e tastiera.
$space = null;

if (!$nothing && !$component['pending'] && !$isDonut) {
    foreach ($component['labels'] as $index => $label) {
        $readings = [];

        foreach ($component['series'] as $position => $series) {
            // I bordi della fascia si leggono insieme alla linea.
            $readings[] = [
                'label' => $slots > 1 ? $series['label'] : '',
                'value' => $reading($series['values'][$index]),
                'slot' => $series['slot'],
                'estimated' => $index >= ($series['observed'] ?? count($series['values'])),
            ];
        }

        $allEstimated = array_reduce($readings, static fn (bool $carry, array $item): bool => $carry && $item['estimated'], true);

        // Se ogni valore del periodo è stimato, la parola sta una volta accanto al periodo.
        if ($allEstimated) {
            foreach ($readings as &$item) {
                $item['estimated'] = false;
            }

            unset($item);
        }

        $spoken = [];

        foreach ($readings as $item) {
            $spoken[] = ($item['label'] === '' ? '' : $item['label'] . ': ') . $item['value']
                . ($item['estimated'] ? ' (' . $component['guessLabel'] . ')' : '');
        }

        $probe[] = [
            'label' => $label,
            'estimated' => $allEstimated,
            'readings' => $readings,
            'spoken' => $label . ($allEstimated ? ' (' . $component['guessLabel'] . ')' : '') . ': ' . implode(', ', $spoken),
            'last' => $index === $count - 1,
        ];
    }
}

// Il segnaposto della lettura più larga, così una lettura vera non copre il disegno.
if ($probe !== [] || ($component['pending'] && !$nothing && !$isDonut)) {
    $longest = static function (array $texts): string {
        usort($texts, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $texts[0] ?? '';
    };

    $readings = [];

    foreach ($component['series'] as $position => $series) {
        $values = array_map($reading, $series['values']);
        $observed = $series['observed'] ?? count($series['values']);
        $readings[] = [
            'label' => $slots > 1 ? $series['label'] : '',
            'value' => $component['pending'] ? '' : $longest($values),
            'slot' => $series['slot'],
            'estimated' => !$component['pending'] && $observed < count($series['values']),
        ];
    }

    $space = [
        'label' => $longest($component['labels']),
        'estimated' => $readings !== [] && array_reduce($readings, static fn (bool $carry, array $item): bool => $carry && $item['estimated'], true),
        'readings' => $readings,
    ];

    if ($space['estimated']) {
        foreach ($space['readings'] as &$item) {
            $item['estimated'] = false;
        }

        unset($item);
    }
}

/** La lettura di un periodo: il periodo, poi una riga per serie. */
$readout = static function (array $column) use ($escape, $component): string {
    $guess = static fn (bool $estimated): string => $estimated
        ? '<span class="wf-chart__readout-guess">' . $escape($component['guessLabel']) . '</span>'
        : '';
    $cell = (static fn(string $value, string $guess, bool $wide): string => '<span class="' . ($wide ? 'wf-chart__readout-cell wf-chart__readout-cell--wide' : 'wf-chart__readout-cell') . '">'
        . '<span class="wf-chart__readout-value">' . $escape($value) . '</span>'
        . $guess
        . '</span>');

    $lines = '<span class="wf-chart__readout-period"><span class="wf-chart__readout-name">' . $escape($component['periodColumn']) . '</span>'
        . $cell($column['label'], $guess($column['estimated']), false)
        . '</span>';

    foreach ($column['readings'] as $item) {
        $lines .= '<span class="wf-chart__readout-line wf-chart__mark--' . (int) $item['slot'] . '">'
            . ($item['label'] === '' ? '' : '<span class="wf-chart__readout-name">' . $escape($item['label']) . '</span>')
            . $cell($item['value'], $guess($item['estimated']), $item['label'] === '')
            . '</span>';
    }

    return $lines;
};

$empty = $nothing ? Component::render(Component::EMPTY_STATE, [
    'filtered' => $component['empty']['filtered'],
    'title' => $component['empty']['title'],
    'text' => $component['empty']['text'],
    'action' => $component['empty']['action'],
]) : '';

$captionClass = $component['captionHidden'] ? 'wf-chart__caption sr-only' : 'wf-chart__caption';

// Una soglia disegnata entra anche nell'alternativa testuale.
foreach ($marks as $mark) {
    $alternative .= ' ' . Text::fill(
        (string) $component[$mark['above'] ? 'aboveText' : 'belowText'],
        ['label' => $mark['label'], 'value' => $mark['reading']],
    );
}

// Un periodo solo si centra; oltre la soglia di densità le etichette secondarie spariscono.
$probeClass = 'wf-chart__probe';
$periodsClass = 'wf-chart__periods';

if ($count === 1) {
    $periodsClass .= ' wf-chart__periods--single';
    $probeClass .= ' wf-chart__probe--single';
}

if ($count > Chart::DENSE_LABELS) {
    $periodsClass .= ' wf-chart__periods--dense';
}
?>
<figure class="wf-chart wf-chart--<?= $escape($component['shape']) ?> k-grafico">
    <figcaption class="<?= $captionClass ?>"><?= $escape($component['caption']) ?></figcaption>
<?php if ($nothing && !$component['pending']): ?>
<?= $empty ?>
<?php elseif ($component['pending']): ?>
    <div class="wf-chart__frame wf-chart__frame--pending" role="status">
        <span class="sr-only"><?= $escape($component['pendingText']) ?></span>
<?php if ($space !== null): ?>
        <span class="wf-chart__space" aria-hidden="true"><?= $readout($space) ?></span>
<?php endif; ?>
        <span class="wf-chart__waiting" aria-hidden="true"></span>
    </div>
<?php elseif ($isBars && $slots === 1 && ($low ?? 0) >= 0): ?>
<?php
    // Le barre del sistema visivo: ogni barra è la scelta del suo periodo.
    $top = $ticks === [] ? 1 : max($ticks);
    $bottom = $ticks === [] ? 0 : min($ticks);
    $span = max(1, $top - $bottom);
    $level = static fn (int $value): string => number_format(max(0, min(100, ($value - $bottom) / $span * 100)), 2, '.', '') . '%';
    $series = $component['series'][0];
    $firstChosen = 0;
?>
    <p class="sr-only"><?= $escape($alternative) ?></p>
    <fieldset class="wf-chart__probe k-anno"<?= $continuity ?>>
        <legend class="sr-only"><?= $escape($component['readLabel']) ?></legend>
        <div class="k-anno-testa" aria-hidden="true">
<?php if ($space !== null): ?>
            <span class="k-anno-lettura k-anno-spazio"><span><span class="k-label block"><?= $escape($component['periodColumn']) ?></span><span class="block [font-weight:var(--k-w-strong)]"><?= $escape($space['label']) ?></span></span><span class="k-num [font-size:var(--k-a-title)] [font-weight:var(--k-w-num)] [letter-spacing:-0.03em]"><?= $escape((string) ($space['readings'][0]['value'] ?? '')) ?></span></span>
<?php endif; ?>
        </div>
        <div class="grid [grid-template-columns:auto_minmax(0,1fr)] [gap:var(--k-s-2)]">
            <div class="k-num k-anno-scala" aria-hidden="true">
<?php foreach ($ticks as $tick): ?>
                <span><?= $escape($figure($tick)) ?></span>
<?php endforeach; ?>
            </div>
            <div class="min-w-0">
                <div class="k-anno-piano">
                <div class="k-anno-righe" aria-hidden="true">
<?php foreach ($ticks as $tick): ?>
<?php if ($tick !== $bottom): ?>
                    <span class="k-anno-riga" data-k-b="<?= $escape($level($tick)) ?>"></span>
<?php endif; ?>
<?php endforeach; ?>
<?php foreach ($marks as $mark): ?>
<?php if ($mark['drawn']): ?>
                    <span class="k-anno-soglia" data-k-b="<?= $escape($level((int) round($mark['value']))) ?>"></span>
<?php endif; ?>
<?php endforeach; ?>
                </div>
                <div class="k-anno-barre">
<?php foreach ($probe as $index => $column): ?>
                    <label class="k-anno-colonna"><input class="wf-chart__pick k-barra-anno k-grow" type="radio" name="<?= $id ?>-read" id="<?= $id ?>-read-<?= (int) $index ?>" aria-label="<?= $escape($column['spoken']) ?>" data-k-h="<?= $escape($level($series['values'][$index])) ?>" data-k-i="<?= (int) $index ?>"<?= ($component['thresholds'][0]['value'] ?? PHP_INT_MAX) <= $series['values'][$index] ? ' data-sopra' : '' ?><?= $index === $firstChosen ? ' checked' : '' ?>><span class="k-anno-lettura" aria-hidden="true"><span><span class="k-label block"><?= $escape($component['periodColumn']) ?></span><span class="block [font-weight:var(--k-w-strong)]"><?= $escape($column['label']) ?><?= $column['estimated'] ? ' (' . $escape($component['guessLabel']) . ')' : '' ?></span></span><span class="k-num [font-size:var(--k-a-title)] [font-weight:var(--k-w-num)] [letter-spacing:-0.03em]"><?= $escape((string) $column['readings'][0]['value']) ?></span></span></label>
<?php endforeach; ?>
                </div>
                </div>
                <ol class="k-num k-anno-mesi" aria-hidden="true">
<?php foreach ($component['labels'] as $index => $label): ?>
                    <li><?php if ($major[$index]): ?><?= $escape($label) ?><?php else: ?><span class="k-anno-tacca"></span><?php endif; ?></li>
<?php endforeach; ?>
                </ol>
            </div>
        </div>
    </fieldset>
    <ul class="k-anno-legenda">
        <li><span class="k-dot [background:var(--k-brand)]!" aria-hidden="true"></span><?= $escape($series['label']) ?></li>
<?php foreach ($marks as $mark): ?>
        <li><span class="k-anno-linea" aria-hidden="true"></span><?= $escape($mark['label']) ?> <span class="k-num"><?= $escape($mark['reading']) ?></span></li>
<?php endforeach; ?>
    </ul>
<?php elseif ($isDonut): ?>
    <div class="wf-chart__frame"<?= $continuity ?>>
        <svg class="wf-chart__canvas" width="<?= Chart::SIZE ?>" height="<?= Chart::SIZE ?>" viewBox="0 0 <?= Chart::SIZE ?> <?= Chart::SIZE ?>" role="img" aria-labelledby="<?= $id ?>-alternative">
            <title id="<?= $id ?>-alternative"><?= $escape($alternative) ?></title>
<?php foreach ($slices as $slice): ?>
            <g class="wf-chart__slice wf-chart__mark--<?= $slice['slot'] ?>">
                <title><?= $escape($slice['label'] . ': ' . $slice['reading'] . ', ' . $slice['share'] . '%') ?></title>
                <path class="wf-chart__wedge" d="<?= $slice['path'] ?>"></path>
            </g>
<?php endforeach; ?>
        </svg>
    </div>
    <ul class="wf-chart__legend">
<?php foreach ($slices as $slice): ?>
        <li class="wf-chart__entry wf-chart__mark--<?= $slice['slot'] ?>">
            <span class="wf-chart__swatch wf-chart__swatch--solid" aria-hidden="true"></span>
            <span class="wf-chart__name"><?= $escape($slice['label']) ?></span>
            <span class="wf-chart__value"><?= $escape($slice['reading']) ?></span>
            <span class="wf-chart__share"><?= $escape($slice['share'] . '%') ?></span>
        </li>
<?php endforeach; ?>
    </ul>
<?php else: ?>
    <div class="wf-chart__frame" data-wf-glyphs="<?= (int) $glyphs ?>"<?= $continuity ?>>
<?php if ($space !== null): ?>
        <span class="wf-chart__space" aria-hidden="true"><?= $readout($space) ?></span>
<?php endif; ?>
        <div class="wf-chart__scale">
            <ul class="wf-chart__ticks" aria-hidden="true">
<?php foreach ($ticks as $index => $tick): ?>
                <li class="wf-chart__tick<?= $majorTicks[$index] ? '' : ' wf-chart__tick--minor' ?>"><?= $escape($figure($tick)) ?></li>
<?php endforeach; ?>
            </ul>
        </div>
        <svg class="wf-chart__canvas" width="<?= Chart::WIDTH ?>" height="<?= Chart::HEIGHT ?>" viewBox="0 0 <?= Chart::WIDTH ?> <?= Chart::HEIGHT ?>" preserveAspectRatio="none" role="img" aria-labelledby="<?= $id ?>-alternative">
            <title id="<?= $id ?>-alternative"><?= $escape($alternative) ?></title>
<?php foreach ($rules as $rule): ?>
            <line class="<?= $rule['zero'] ? 'wf-chart__rule wf-chart__rule--zero' : 'wf-chart__rule' ?>" x1="0" y1="<?= $rule['y'] ?>" x2="<?= Chart::WIDTH ?>" y2="<?= $rule['y'] ?>" vector-effect="non-scaling-stroke"></line>
<?php endforeach; ?>
<?php if ($band !== null): ?>
            <g class="wf-chart__series wf-chart__mark--<?= $band['slot'] ?>">
                <path class="wf-chart__band" d="<?= $band['path'] ?>"></path>
            </g>
<?php endif; ?>
<?php foreach ($plots as $plot): ?>
            <g class="wf-chart__series wf-chart__mark--<?= $plot['slot'] ?>">
<?php if ($plot['area'] !== ''): ?>
                <path class="wf-chart__fill" d="<?= $plot['area'] ?>"></path>
<?php endif; ?>
<?php if ($plot['line'] !== ''): ?>
                <path class="wf-chart__stroke" d="<?= $plot['line'] ?>" vector-effect="non-scaling-stroke"></path>
<?php endif; ?>
<?php if ($plot['guess'] !== ''): ?>
                <path class="wf-chart__stroke wf-chart__stroke--guess" d="<?= $plot['guess'] ?>" vector-effect="non-scaling-stroke"></path>
<?php endif; ?>
<?php if ($isBars): ?>
<?php foreach ($plot['points'] as $point): ?>
                <rect class="wf-chart__bar" x="<?= Chart::coordinate($point['bar']['x']) ?>" y="<?= Chart::coordinate($point['bar']['y']) ?>" width="<?= Chart::coordinate($point['bar']['width']) ?>" height="<?= Chart::coordinate($point['bar']['height']) ?>"></rect>
<?php endforeach; ?>
<?php endif; ?>
            </g>
<?php endforeach; ?>
<?php foreach ($marks as $mark): ?>
<?php if ($mark['drawn']): ?>
            <line class="wf-chart__threshold" x1="0" y1="<?= $mark['y'] ?>" x2="<?= Chart::WIDTH ?>" y2="<?= $mark['y'] ?>" vector-effect="non-scaling-stroke"></line>
<?php endif; ?>
<?php endforeach; ?>
        </svg>
<?php if (!$isBars || $slots > 1): ?>
        <svg class="wf-chart__marks<?= $count > Chart::DENSE_LABELS ? ' wf-chart__marks--dense' : '' ?>" width="100%" height="100%" aria-hidden="true" focusable="false">
<?php foreach ($plots as $plot): ?>
<?php if ($plot['points'] !== []): ?>
            <g class="wf-chart__series wf-chart__mark--<?= $plot['slot'] ?>">
<?php foreach ($plot['points'] as $point): ?>
                <svg class="wf-chart__point<?= $point['estimated'] ? ' wf-chart__point--guess' : '' ?><?= $point['minor'] ? ' wf-chart__point--minor' : '' ?>" x="<?= $point['at'][0] ?>" y="<?= $point['at'][1] ?>" width="1" height="1"><path class="wf-chart__dot" d="<?= $point['mark'] ?>"></path></svg>
<?php endforeach; ?>
            </g>
<?php endif; ?>
<?php endforeach; ?>
        </svg>
<?php endif; ?>
        <fieldset class="<?= $escape($probeClass) ?>">
            <legend class="sr-only"><?= $escape($component['readLabel']) ?></legend>
<?php foreach ($probe as $index => $column): ?>
            <div class="wf-chart__column"><input class="wf-chart__pick" type="radio" name="<?= $id ?>-read" id="<?= $id ?>-read-<?= (int) $index ?>" aria-label="<?= $escape($column['spoken']) ?>"<?= $column['last'] ? ' checked' : '' ?>><span class="wf-chart__readout" aria-hidden="true"><?= $readout($column) ?></span></div>
<?php endforeach; ?>
        </fieldset>
        <ol class="<?= $escape($periodsClass) ?>" aria-hidden="true">
<?php foreach ($component['labels'] as $index => $label): ?>
            <li class="<?= $major[$index] ? 'wf-chart__period' : 'wf-chart__period wf-chart__period--minor' ?>"><span class="wf-chart__period-text"><?= $escape($label) ?></span></li>
<?php endforeach; ?>
        </ol>
    </div>
<?php if ($slots > 1 || $estimated || $marks !== []): ?>
    <ul class="wf-chart__legend">
<?php // I bordi della fascia sono rappresentati dalla superficie. ?>
<?php foreach ($component['series'] as $position => $series): ?>
        <li class="wf-chart__entry wf-chart__mark--<?= $series['slot'] ?>">
<?php if ($isBand && $position < Chart::BAND_EDGES): ?>
            <svg class="wf-chart__swatch" width="<?= Chart::SWATCH_SIZE ?>" height="<?= Chart::SWATCH_SIZE ?>" viewBox="0 0 <?= Chart::SWATCH_SIZE ?> <?= Chart::SWATCH_SIZE ?>" aria-hidden="true" focusable="false"><rect class="wf-chart__band" x="0" y="<?= Chart::POINT_RADIUS ?>" width="<?= Chart::SWATCH_SIZE ?>" height="<?= Chart::POINT_RADIUS * 2 ?>"></rect></svg>
<?php else: ?>
            <svg class="wf-chart__swatch" width="<?= Chart::SWATCH_SIZE ?>" height="<?= Chart::SWATCH_SIZE ?>" viewBox="0 0 <?= Chart::SWATCH_SIZE ?> <?= Chart::SWATCH_SIZE ?>" aria-hidden="true" focusable="false"><path class="wf-chart__dot" d="<?= Chart::marker($series['slot'], Chart::POINT_RADIUS * 2, Chart::POINT_RADIUS * 2) ?>"></path></svg>
<?php endif; ?>
            <span class="wf-chart__name"><?= $escape($series['label']) ?></span>
        </li>
<?php endforeach; ?>
<?php if ($estimated): ?>
        <li class="wf-chart__entry">
            <svg class="wf-chart__swatch" width="<?= Chart::SWATCH_SIZE ?>" height="<?= Chart::SWATCH_SIZE ?>" viewBox="0 0 <?= Chart::SWATCH_SIZE ?> <?= Chart::SWATCH_SIZE ?>" aria-hidden="true" focusable="false"><path class="wf-chart__stroke wf-chart__stroke--guess" d="M0 <?= Chart::POINT_RADIUS * 2 ?> L<?= Chart::SWATCH_SIZE ?> <?= Chart::POINT_RADIUS * 2 ?>"></path></svg>
            <span class="wf-chart__name"><?= $escape($component['guessLabel']) ?></span>
        </li>
<?php endif; ?>
<?php // Il nome di una soglia sta in legenda, fuori dal disegno. ?>
<?php foreach ($marks as $mark): ?>
        <li class="wf-chart__entry wf-chart__entry--threshold">
            <svg class="wf-chart__swatch" width="<?= Chart::SWATCH_SIZE ?>" height="<?= Chart::SWATCH_SIZE ?>" viewBox="0 0 <?= Chart::SWATCH_SIZE ?> <?= Chart::SWATCH_SIZE ?>" aria-hidden="true" focusable="false"><path class="wf-chart__threshold" d="M0 <?= Chart::POINT_RADIUS * 2 ?> L<?= Chart::SWATCH_SIZE ?> <?= Chart::POINT_RADIUS * 2 ?>"></path></svg>
            <span class="wf-chart__name"><?= $escape($mark['label']) ?> <span class="wf-chart__value"><?= $escape($mark['reading']) ?></span></span>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php endif; ?>
<?php if (!$component['pending'] && !$nothing && $component['note'] !== null): ?>
    <p class="wf-chart__note k-scheda-nota"><?= $escape($component['note']) ?></p>
<?php endif; ?>
<?php if (!$component['pending'] && !$nothing): ?>
    <details class="wf-chart__data k-dettagli" id="<?= $id ?>-data">
        <summary class="wf-chart__disclosure"><?= $escape($component['dataLabel']) ?></summary>
<?= $table ?>
    </details>
<?php endif; ?>
</figure>
