<?php
declare(strict_types=1);

use Wf\View\Component;

/**
 * La tabella: didascalia, intestazioni di colonna e di riga.
 *
 * Se le celle non sono quante le intestazioni la resa si ferma.
 *
 * @markup phrase
 *
 * @var array{caption: string, captionHidden: bool, numeric: bool, columns: list<array{label: string, numeric: bool, sort?: array{path: ?string, descending: ?bool, next?: string}}>, rows: list<array{cells: list<string|array{text: string, path?: string, continuity?: string, name?: string}>, current: bool}>, footer?: ?list<string>} $component
 */
$columns = $component['columns'];
$footer = $component['footer'] ?? null;

/* Il verso dell'ordinamento lo dichiara solo la colonna che ordina. */
$sortState = static function (array $column): string {
    if (!isset($column['sort']) || $column['sort']['descending'] === null) {
        return '';
    }

    $state = $column['sort']['descending'] ? 'descending' : 'ascending';

    return ' aria-sort="' . htmlspecialchars($state, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
};

$head = static function (array $column): string {
    $label = htmlspecialchars($column['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if (!isset($column['sort'])) {
        return $label;
    }

    $descending = $column['sort']['descending'];
    $icon = $descending === null ? 'sort' : ($descending ? 'sort-down' : 'sort-up');
    $mark = '<svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-'
        . $icon . '"/></svg>';

    if (!is_string($column['sort']['path'] ?? null)) {
        return '<span class="inline-flex! items-center! [gap:var(--k-s-1)]!">' . $label . $mark . '</span>';
    }

    $next = isset($column['sort']['next'])
        ? '<span class="sr-only">' . htmlspecialchars($column['sort']['next'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>'
        : '';

    return '<a class="wf-table__sort inline-flex! items-center! [gap:var(--k-s-1)]! [color:inherit]! no-underline!" href="'
        . htmlspecialchars(\Wf\Core\Url::to($column['sort']['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '">' . $label . $next . $mark . '</a>';
};

$content = static function (string|array $cell): string {
    $text = htmlspecialchars(
        is_array($cell) ? $cell['text'] : $cell,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8',
    );

    if (!is_array($cell) || !is_string($cell['path'] ?? null)) {
        return $text;
    }

    return '<a href="'
        . htmlspecialchars(\Wf\Core\Url::to($cell['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '">' . $text . '</a>';
};

$continuity = static function (string|array $cell): string {
    if (!is_array($cell) || !isset($cell['continuity'])) {
        return '';
    }

    return ' data-wf-continuity="'
        . htmlspecialchars($cell['continuity'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '"';
};
$named = static function (string|array $cell): string {
    if (!is_array($cell) || !isset($cell['name'])) {
        return '';
    }

    return ' data-wf-value="'
        . htmlspecialchars($cell['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '"';
};
$captionClass = $component['captionHidden'] ? 'sr-only' : '';

/* Il testo di una cella, da solo o con la sua destinazione. */
$cellText = static function (string|array $cell): string {
    if (is_string($cell)) {
        return $cell;
    }

    return is_string($cell['text'] ?? null) ? $cell['text'] : '';
};

/* Una cifra con il più davanti prende il colore della crescita. */
$rising = static fn (string|array $cell): bool => str_starts_with(ltrim($cellText($cell)), '+');

/* Importi, percentuali e date in una colonna di testo usano il carattere delle cifre. */
$amount = static fn (string|array $cell): bool => preg_match('/^(?:[+\-\x{2212}]?[0-9][0-9.,]*(?:[\x{00A0} ][A-Z]{3}|%)|[0-9]{2}\/[0-9]{2}\/[0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})$/u', trim($cellText($cell))) === 1;

/* Una tabella lunga tiene ferma l'intestazione. */
$tall = count($component['rows']) > Component::STICKY_HEAD_ABOVE;
$baseClass = $component['numeric'] ? 'wf-table wf-table--numeric k-ge-tab-num' : 'wf-table';
$tallClass = $tall ? ' wf-table--tall' : '';
$wrapperClass = $baseClass . $tallClass;
$gridClass = $component['numeric'] ? 'wf-table__grid k-tab' : 'wf-table__grid k-tab k-tab-carte k-ge-tabella';

/* Una tabella con righe nominate dice quante righe nuove arrivano, senza riordinarsi. */
$watched = false;

foreach ($component['rows'] as $row) {
    if (is_array($row['cells'][0] ?? null) && isset($row['cells'][0]['continuity'])) {
        $watched = true;

        break;
    }
}

foreach ($component['rows'] as $index => $row) {
    if (count($row['cells']) !== count($columns)) {
        throw new RuntimeException(
            'Riga ' . $index . ': ' . count($row['cells']) . ' celle contro ' . count($columns) . ' intestazioni.',
        );
    }
}

if ($footer !== null && count($footer) !== count($columns)) {
    throw new RuntimeException(
        'Piè di tabella: ' . count($footer) . ' celle contro ' . count($columns) . ' intestazioni.',
    );
}
?>
<div class="<?= $wrapperClass ?>"<?= $watched ? ' data-wf-watched' : '' ?>>
    <table class="<?= $gridClass ?>">
        <caption<?= $captionClass === '' ? '' : ' class="' . $captionClass . '"' ?>><?= htmlspecialchars($component['caption'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></caption>
        <thead>
            <tr>
<?php foreach ($columns as $place => $column): ?>
                <th<?= $column['numeric'] && $place > 0 ? ' class="k-dx"' : '' ?> scope="col"<?= $sortState($column) ?>><?= $head($column) ?></th>
<?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
<?php foreach ($component['rows'] as $row): ?>
            <tr<?= $row['current'] ? ' aria-current="true"' : '' ?>>
<?php foreach ($row['cells'] as $position => $cell): ?>
<?php $cellClass = $columns[$position]['numeric'] ? ($rising($cell) ? 'k-dx k-su' : 'k-dx') : ''; ?>
<?php if ($position === 0): ?>
                <th scope="row" data-col="<?= htmlspecialchars($columns[$position]['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $continuity($cell) ?>><?php if ($columns[$position]['numeric'] || $amount($cell)): ?><span class="k-num"><?= $content($cell) ?></span><?php else: ?><?= $content($cell) ?><?php endif; ?></th>
<?php else: ?>
                <td<?= $cellClass === '' ? '' : ' class="' . htmlspecialchars($cellClass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' ?> data-col="<?= htmlspecialchars($columns[$position]['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $named($cell) ?>><?php if ($columns[$position]['numeric'] || $amount($cell)): ?><span class="k-num"><?= $content($cell) ?></span><?php else: ?><?php $phrase = \Wf\View\Formatter::amounts($content($cell)); ?><span class="k-cella-valore"><?= $phrase ?></span><?php endif; ?></td>
<?php endif; ?>
<?php endforeach; ?>
            </tr>
<?php endforeach; ?>
        </tbody>
<?php if ($footer !== null): ?>
        <tfoot>
            <tr>
<?php foreach ($footer as $position => $cell): ?>
<?php if ($position === 0): ?>
                <th scope="row"><?= htmlspecialchars($cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></th>
<?php else: ?>
<?php $footLabel = $cell === '' ? '' : ' data-col="' . htmlspecialchars($columns[$position]['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'; ?>
                <td<?= $columns[$position]['numeric'] ? ' class="k-dx"' : '' ?><?= $footLabel ?>><?php if ($columns[$position]['numeric'] && $cell !== ''): ?><span class="k-num"><?= htmlspecialchars($cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php else: ?><?= htmlspecialchars($cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php endif; ?></td>
<?php endif; ?>
<?php endforeach; ?>
            </tr>
        </tfoot>
<?php endif; ?>
    </table>
</div>
