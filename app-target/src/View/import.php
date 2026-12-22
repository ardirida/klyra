<?php
declare(strict_types=1);

/**
 * Il caricamento di una tabella scritta altrove: in cima il rapporto, poi il file di esempio, le colonne e
 * il modulo. Il file caricato non si conserva, quindi le righe da correggere viaggiano nella pagina.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, last: ?string, refusal: ?string, report: ?array{title: string, outcome: string, previewTitle: string, previewCaption: string, previewColumns: list<string>, preview: list<array{row: string, name: string, amount: string, outcome: string}>, rejectedLabel: string, rejectedName: string, rejectedFile: ?string, rejectedLeft: ?string, separator: string, counts: list<array{label: string, total: string}>, countsCaption: string, countColumns: list<string>, faultsTitle: string, faultsCaption: string, faultColumns: list<string>, faults: list<array{row: string, column: string, reason: string}>, hidden: ?string}, templateTitle: string, templateText: string, templateLabel: string, templatePath: string, exportLabel: string, exportPath: string, exportName: string, shareLabel: string, columnsTitle: string, columnsCaption: string, columnHeads: list<string>, columns: list<array{name: string, rule: string}>, formTitle: string, formText: string, fileLabel: string, fileHint: string, drop: array{hint: string, ready: string, refused: string, taken: string, many: string, folder: string}, fileField: string, sizeField: string, keepFile: string, maxBytes: int, groups: list<array{field: string, legend: string, hint: string, options: list<array{value: string, label: string, chosen: bool}>}>, submitLabel: string, submittingLabel: string, waitText: string, actionPath: string, backLabel: string, backPath: string, token: string, tokenField: string, operation: string, operationField: string} $data
 */
$report = $data['report'];
$columnHeads = $data['columnHeads'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* Le parole nella cornice del campo del file prima della scelta; lo script le sostituisce con il nome. */
$choose = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT)['import.form.choose'] ?? '';
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina k-ge-import">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?php if ($data['last'] !== null): ?>
    <div class="wf-import__last k-ge-messaggio" data-tono="nota">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
        <p><?= $out($data['last']) ?></p>
    </div>
<?php endif; ?>
<?php if ($data['refusal'] !== null): ?>
    <div class="k-ge-messaggio" data-tono="errore" id="import-refusal" role="alert">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-danger"/></svg>
        <p><?= $out($data['refusal']) ?></p>
    </div>
<?php endif; ?>
<?php if ($report !== null): $faultColumns = $report['faultColumns']; ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($report['title']) ?></h2></div></div>
        <div class="k-ge-messaggio" data-tono="sapere" role="status">
            <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
            <p><?= $out($report['outcome']) ?></p>
        </div>
        <p><?= $out($report['separator']) ?></p>
<?php if ($report['preview'] !== []): $previewColumns = $report['previewColumns']; ?>
        <h3><?= $out($report['previewTitle']) ?></h3>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte">
                <caption><?= $out($report['previewCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($previewColumns[0]) ?></th>
                        <th scope="col"><?= $out($previewColumns[1]) ?></th>
                        <th scope="col"><?= $out($previewColumns[2]) ?></th>
                        <th scope="col"><?= $out($previewColumns[3]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($report['preview'] as $line): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($previewColumns[0]) ?>"><?= $out($line['row']) ?></th>
                        <td data-col="<?= $out($previewColumns[1]) ?>"><?= $out($line['name']) ?></td>
                        <td class="k-num" data-col="<?= $out($previewColumns[2]) ?>"><?= $out($line['amount']) ?></td>
                        <td data-col="<?= $out($previewColumns[3]) ?>"><?= $out($line['outcome']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
        <div class="wf-table wf-table--numeric">
            <table class="wf-table__grid k-tab">
                <caption><?= $out($report['countsCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($report['countColumns'][0]) ?></th>
                        <th class="k-dx" scope="col"><?= $out($report['countColumns'][1]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($report['counts'] as $count): ?>
                    <tr>
                        <th scope="row"><?= $out($count['label']) ?></th>
                        <td class="k-dx"><span class="k-num"><?= $out($count['total']) ?></span></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php if ($report['faults'] !== []): ?>
        <h3><?= $out($report['faultsTitle']) ?></h3>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte">
                <caption><?= $out($report['faultsCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($faultColumns[0]) ?></th>
                        <th scope="col"><?= $out($faultColumns[1]) ?></th>
                        <th scope="col"><?= $out($faultColumns[2]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($report['faults'] as $fault): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($faultColumns[0]) ?>"><?= $out($fault['row']) ?></th>
                        <td data-col="<?= $out($faultColumns[1]) ?>"><code><?= $out($fault['column']) ?></code></td>
                        <td data-col="<?= $out($faultColumns[2]) ?>"><?= $out($fault['reason']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
<?php if ($report['hidden'] !== null): ?>
        <p><?= $out($report['hidden']) ?></p>
<?php endif; ?>
<?php if ($report['rejectedFile'] !== null): ?>
        <p>
            <a class="k-collegamento" href="#" hidden download="<?= $out($report['rejectedName']) ?>" data-wf-file><?= $out($report['rejectedLabel']) ?></a>
        </p>
        <pre hidden data-wf-file-text><?= $out($report['rejectedFile']) ?></pre>
<?php endif; ?>
<?php if ($report['rejectedLeft'] !== null): ?>
        <p><?= $out($report['rejectedLeft']) ?></p>
<?php endif; ?>
    </section>
<?php endif; ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['templateTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['templateText']) ?></p></div></div>
        <a class="k-ge-download" href="<?= $out(\Wf\Core\Url::to($data['templatePath'])) ?>" download><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-download"/></svg><?= $out($data['templateLabel']) ?></a>
        <p class="wf-share-file flex! flex-wrap! items-center! [gap:var(--k-s-2)]!"><a class="k-ge-download" href="<?= $out(\Wf\Core\Url::to($data['exportPath'])) ?>" download><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-download"/></svg><?= $out($data['exportLabel']) ?></a> <button class="k-b k-b-quieto k-b-sm" type="button" hidden data-wf-share-file="<?= $out($data['exportPath']) ?>" data-wf-share-name="<?= $out($data['exportName']) ?>"><?= $out($data['shareLabel']) ?></button> <span class="wf-share-file__status k-aiuto" role="status"></span></p>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['columnsTitle']) ?></h2></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-tab-pila">
                <caption><?= $out($data['columnsCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($columnHeads[0]) ?></th>
                        <th scope="col"><?= $out($columnHeads[1]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['columns'] as $column): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($columnHeads[0]) ?>"><code><?= $out($column['name']) ?></code></th>
                        <td data-col="<?= $out($columnHeads[1]) ?>"><?= $out($column['rule']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['formTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['formText']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['actionPath'])) ?>" enctype="multipart/form-data" data-wf-form data-wf-keep-file="<?= $out($data['keepFile']) ?>"<?= $report === null ? '' : ' data-wf-keep-ready' ?>>
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($data['operation']) ?>">
            <input type="hidden" name="<?= $out($data['sizeField']) ?>" value="<?= (int) $data['maxBytes'] ?>">
            <div class="wf-drop" data-wf-drop=".csv,text/csv,text/plain"
                 data-wf-drop-ready="<?= $out($data['drop']['ready']) ?>"
                 data-wf-drop-refused="<?= $out($data['drop']['refused']) ?>"
                 data-wf-drop-taken="<?= $out($data['drop']['taken']) ?>"
                 data-wf-drop-many="<?= $out($data['drop']['many']) ?>"
                 data-wf-drop-folder="<?= $out($data['drop']['folder']) ?>">
                <div class="wf-field k-lab">
                    <label class="wf-field__label" for="import-file"><?= $out($data['fileLabel']) ?></label>
                    <span class="k-in"<?= $data['refusal'] !== null ? ' data-errore' : '' ?>><span class="k-ge-file"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-file-up"/></svg><input id="import-file" type="file" name="<?= $out($data['fileField']) ?>" accept=".csv,text/csv,text/plain" required<?= $data['refusal'] !== null ? ' aria-invalid="true"' : '' ?> aria-describedby="import-file-hint import-file-drop<?= $data['refusal'] !== null ? ' import-refusal' : '' ?>"><span class="wf-drop__name" aria-hidden="true" data-wf-file-name><?= $out($choose) ?></span></span></span>
                    <span class="wf-field__hint k-aiuto" id="import-file-hint"><?= $out($data['fileHint']) ?></span>
                </div>
                <p class="wf-drop__hint k-aiuto" id="import-file-drop" hidden><?= $out($data['drop']['hint']) ?></p>
                <p class="wf-drop__status k-aiuto" role="status"></p>
            </div>
<?php foreach ($data['groups'] as $group): ?>
            <fieldset class="wf-choice">
                <legend class="wf-choice__legend"><?= $out($group['legend']) ?></legend>
<?php foreach ($group['options'] as $option): $id = 'import-' . $group['field'] . '-' . $option['value']; ?>
                <label class="wf-choice__option" for="<?= $out($id) ?>"><input id="<?= $out($id) ?>" type="radio" name="<?= $out($group['field']) ?>" value="<?= $out($option['value']) ?>"<?= $option['chosen'] ? ' checked' : '' ?> aria-describedby="<?= $out('import-' . $group['field'] . '-hint') ?>"> <?= $out($option['label']) ?></label>
<?php endforeach; ?>
                <p class="wf-field__hint k-aiuto" id="<?= $out('import-' . $group['field'] . '-hint') ?>"><?= $out($group['hint']) ?></p>
            </fieldset>
<?php endforeach; ?>
            <button class="k-b k-b-principale" type="submit" data-wf-busy="<?= $out($data['submittingLabel']) ?>"><?= $out($data['submitLabel']) ?></button>
            <div class="wf-wait" role="status" data-wf-wait hidden>
                <div class="wf-wait__bar k-progress" data-attesa role="progressbar" aria-labelledby="import-wait-text"><span></span></div>
                <p class="wf-wait__text k-aiuto" id="import-wait-text"><?= $out($data['waitText']) ?></p>
            </div>
        </form>
    </section>
    <p class="wf-page__back m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
