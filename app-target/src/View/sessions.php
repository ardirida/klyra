<?php
declare(strict_types=1);

/**
 * Le sessioni aperte, con il pulsante che ne chiude una. La sessione da cui si guarda porta il proprio nome
 * al posto del pulsante; il modulo che chiude tutte le altre sta sotto la tabella.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, caption: string, orderedBy: int, columns: list<string>, rows: list<array{id: string, current: bool, device: string, started: string, seen: string}>, currentLabel: string, revokeLabel: string, revokePath: string, allTitle: string, allText: string, allLabel: string, allPath: string, keysChoice: string, limitTitle: string, limitText: string, limitLabel: string, limitSubmit: string, limitPath: string, limitField: string, limitChoices: list<array{value: string, chosen: bool}>, limitWidth: ?string, sessionField: string, backLabel: string, backPath: string, notice: ?string, token: string, tokenField: string} $data
 *
 * @markup notice, keysChoice
 */
$columns = $data['columns'];
$token = $data['token'];
$tokenField = $data['tokenField'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?= $data['notice'] ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="sessions-open-title"><?= $out($data['caption']) ?></h2></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($columns as $index => $column): ?>
<?php if ($index === $data['orderedBy']): ?>
                        <th scope="col" aria-sort="descending"><span class="inline-flex! items-center! [gap:var(--k-s-1)]!"><?= $out($column) ?><svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sort-down"/></svg></span></th>
<?php else: ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endif; ?>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr<?= $row['current'] ? ' aria-current="true"' : '' ?>>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?php if ($row['current']): ?><strong><?= $out($row['device']) ?></strong><?php else: ?><?= $out($row['device']) ?><?php endif; ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><?= $out($row['started']) ?></td>
                        <td data-col="<?= $out($columns[2]) ?>"><?= $out($row['seen']) ?></td>
                        <td data-col="<?= $out($columns[3]) ?>">
<?php if ($row['current']): ?>
                            <span class="k-distintivo"><?= $out($data['currentLabel']) ?></span>
<?php else: ?>
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['revokePath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['sessionField']) ?>" value="<?= $out($row['id']) ?>">
                                <button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($data['revokeLabel']) ?><span class="sr-only">, <?= $out($row['device']) ?>, <?= $out($row['started']) ?></span></button>
                            </form>
<?php endif; ?>
                        </td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="sessions-all-title"><?= $out($data['allTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['allText']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['allPath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
<?= $data['keysChoice'] ?>
            <button class="k-b k-b-principale" type="submit"><?= $out($data['allLabel']) ?></button>
        </form>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="sessions-limit-title"><?= $out($data['limitTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['limitText']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['limitPath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="sessions-limit"><?= $out($data['limitLabel']) ?></label>
                <span class="k-in"><select class="wf-field__input k-ge-select<?= $data['limitWidth'] === null ? '' : ' wf-field__input--width-' . $out($data['limitWidth']) ?>" id="sessions-limit" name="<?= $out($data['limitField']) ?>">
<?php foreach ($data['limitChoices'] as $choice): ?>
                    <option value="<?= $out($choice['value']) ?>"<?= $choice['chosen'] ? ' selected' : '' ?>><?= $out($choice['value']) ?></option>
<?php endforeach; ?>
                </select></span>
            </div>
            <button class="k-b k-b-principale" type="submit"><?= $out($data['limitSubmit']) ?></button>
        </form>
    </section>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
