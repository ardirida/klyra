<?php
declare(strict_types=1);

/**
 * Il cestino, con il pulsante che riporta indietro una riga.
 *
 * Chi non può riprendere niente non vede la colonna dei comandi. La scelta di più righe vive fuori dalla
 * tabella e richiede lo script; il pulsante di ogni riga resta per tutti.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, caption: string, orderedBy: int, columns: list<string>, rows: list<array{kind: string, code: string, item: string, name: string, when: string, left: string, operation: string}>, empty: ?string, writes: bool, denied: ?string, restoreLabel: string, restorePath: string, kindField: string, itemField: string, selection: ?array{path: string, field: string, separator: string, glue: string, operation: string, column: string, row: string, all: string, none: string, one: string, many: string, submit: string, submitOne: string, submitMany: string, clear: string, scope: string}, notice: ?string, token: string, tokenField: string, operationField: string} $data
 *
 * @markup notice, denied
 */
$columns = $data['columns'];
$token = $data['token'];
$tokenField = $data['tokenField'];
$selection = $data['selection'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page wf-page--stack k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?= $data['notice'] ?>
<?php if ($data['empty'] !== null): ?>
    <p class="k-ge-premessa"><?= $out($data['empty']) ?></p>
<?php else: ?>
    <section class="k-scheda k-ge-scheda" aria-labelledby="trash-title">
        <div class="k-scheda-testa"><div class="[min-width:0]!"><h2 class="k-scheda-titolo" id="trash-title"><?= $out($data['caption']) ?></h2></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="wf-table__caption sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
<?php if ($selection !== null): ?>
                        <th class="wf-table__head wf-choose__column" scope="col" hidden>
                            <span class="wf-choose__slot inline-flex! items-center! [gap:var(--k-s-2)]!">
                                <label class="wf-choose__label" for="trash-choose-all"><span class="sr-only"><?= $out($selection['all']) ?></span></label>
                                <input class="wf-choose__box [accent-color:var(--k-brand)]!" id="trash-choose-all" type="checkbox" data-wf-choose-all>
                            </span>
                            <span aria-hidden="true"><?= $out($selection['column']) ?></span>
                        </th>
<?php endif; ?>
<?php foreach ($data['writes'] ? $columns : array_slice($columns, 0, -1) as $index => $column): ?>
<?php if ($index === $data['orderedBy']): ?>
                        <th class="wf-table__head" scope="col" aria-sort="descending"><span class="wf-table__order inline-flex! items-center! [gap:var(--k-s-1)]!"><?= $out($column) ?><svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sort-down"/></svg></span></th>
<?php else: ?>
                        <th class="wf-table__head" scope="col"><?= $out($column) ?></th>
<?php endif; ?>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr class="wf-table__row">
<?php if ($selection !== null): ?>
                        <td class="wf-table__cell wf-choose__column" data-col="<?= $out($selection['column']) ?>" hidden>
                            <span class="wf-choose__slot inline-flex! items-center!">
                                <label class="wf-choose__label" for="<?= $out('trash-choose-' . $row['code'] . '-' . $row['item']) ?>"><span class="sr-only"><?= $out(str_replace('{name}', $row['name'], $selection['row'])) ?></span></label>
                                <input class="wf-choose__box [accent-color:var(--k-brand)]!" id="<?= $out('trash-choose-' . $row['code'] . '-' . $row['item']) ?>" type="checkbox" value="<?= $out($row['code'] . $selection['separator'] . $row['item']) ?>" data-wf-choose>
                            </span>
                        </td>
<?php endif; ?>
                        <th class="wf-table__cell wf-table__cell--head [font-weight:var(--k-w-strong)]!" scope="row" data-col="<?= $out($columns[0]) ?>"><?= $out($row['name']) ?></th>
                        <td class="wf-table__cell" data-col="<?= $out($columns[1]) ?>"><?= $out($row['kind']) ?></td>
                        <td class="wf-table__cell k-num" data-col="<?= $out($columns[2]) ?>"><?= $out($row['when']) ?></td>
                        <td class="wf-table__cell" data-col="<?= $out($columns[3]) ?>"><?= $out($row['left']) ?></td>
<?php if ($data['writes']): ?>
                        <td class="wf-table__cell" data-col="<?= $out($columns[4]) ?>">
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['restorePath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($row['operation']) ?>">
                                <input type="hidden" name="<?= $out($data['kindField']) ?>" value="<?= $out($row['code']) ?>">
                                <input type="hidden" name="<?= $out($data['itemField']) ?>" value="<?= $out($row['item']) ?>">
                                <button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($data['restoreLabel']) ?><span class="sr-only">, <?= $out($row['name']) ?>, <?= $out($row['kind']) ?></span></button>
                            </form>
                        </td>
<?php endif; ?>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php if ($selection !== null): ?>
        <form class="wf-chosen k-ge-selezione" id="trash-chosen" method="post" action="<?= $out(\Wf\Core\Url::to($selection['path'])) ?>" hidden data-wf-chosen data-wf-chosen-one="<?= $out($selection['one']) ?>" data-wf-chosen-many="<?= $out($selection['many']) ?>" data-wf-chosen-submit-one="<?= $out($selection['submitOne']) ?>" data-wf-chosen-submit-many="<?= $out($selection['submitMany']) ?>" data-wf-chosen-glue="<?= $out($selection['glue']) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($selection['operation']) ?>">
            <input type="hidden" name="<?= $out($selection['field']) ?>" value="" data-wf-chosen-value>
            <p class="wf-chosen__count [flex:none]! [font-weight:var(--k-w-strong)]! [color:var(--k-ink)]!" role="status"><?= $out($selection['none']) ?></p>
            <p class="wf-chosen__scope"><?= $out($selection['scope']) ?></p>
            <button class="k-b k-b-principale wf-chosen__submit" type="submit" disabled><?= $out($selection['submit']) ?></button>
            <button class="k-b k-b-quieto wf-chosen__all" type="button" data-wf-chosen-all><?= $out($selection['all']) ?></button>
            <button class="k-b k-b-quieto wf-chosen__clear" type="button" data-wf-chosen-clear><?= $out($selection['clear']) ?></button>
        </form>
<?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($data['denied'] !== null): ?>
<?= $data['denied'] ?>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
