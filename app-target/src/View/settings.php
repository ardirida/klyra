<?php
declare(strict_types=1);

/**
 * Le impostazioni: prima i numeri che cambiano i calcoli, poi l'indirizzo di posta, poi l'aspetto; la
 * chiusura del conto per ultima.
 *
 * Il cambio di indirizzo chiede la password, perché è la credenziale del recupero. Ogni gruppo è una scheda,
 * con l'indice a sinistra che da 1024 px resta fermo mentre si scorre.
 *
 * @var array{view: string, addressInvalid?: bool, passwordInvalid?: bool, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, nameTitle: string, nameText: string, nameLabel: string, nameHint: string, nameSubmit: string, namePath: string, nameField: string, nameCurrent: string, nameMax: int, planTitle: string, planText: string, plan: string, addressTitle: string, addressText: string, addressCurrent: string, addressPending: ?string, addressLabel: string, addressHint: string, addressPasswordLabel: string, addressSubmit: string, addressPath: string, addressField: string, addressValue: string, passwordField: string, addressMax: int, passwordMax: int, token: string, tokenField: string, exportTitle: string, exportText: string, exportLabel: string, exportPath: string, moreTitle: string, indexLabel: string, appearance: array{title: string, intro: string, submit: string, path: string, token: string, tokenField: string, groups: list<array{field: string, legend: string, hint: string, options: list<array{value: string, label: string, chosen: bool}>}>}, board: array{title: string, intro: string, legend: string, path: string, token: string, tokenField: string, upField: string, downField: string, resetField: string, up: string, down: string, reset: string, rows: list<array{name: string, label: string, position: string, first: bool, last: bool}>}, sessionsLabel: string, sessionsPath: string, apiLabel: string, apiPath: string, closureLabel: string, closurePath: string, versionLabel: string, versionPath: string, backLabel: string, backPath: string, notice: ?string} $data
 *
 * @markup notice, plan
 */
$appearance = $data['appearance'];
$board = $data['board'];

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
    <div class="wf-sections k-ip-layout">
        <nav class="wf-sections__index k-ge-indice k-ip-indice" aria-label="<?= $out($data['indexLabel']) ?>">
            <ul class="wf-sections__list">
                <li><a class="wf-sections__link" href="#settings-plan-section"><?= $out($data['planTitle']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-appearance-section"><?= $out($appearance['title']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-board-section"><?= $out($board['title']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-name-section"><?= $out($data['nameTitle']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-address-section"><?= $out($data['addressTitle']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-export-section"><?= $out($data['exportTitle']) ?></a></li>
                <li><a class="wf-sections__link" href="#settings-more-section"><?= $out($data['moreTitle']) ?></a></li>
            </ul>
        </nav>
        <div class="wf-sections__body k-ip-sezioni">
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-plan-section" aria-labelledby="settings-plan-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-plan-title"><?= $out($data['planTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['planText']) ?></p></div></div>
<?= $data['plan'] ?>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-appearance-section" aria-labelledby="settings-appearance-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-appearance-title"><?= $out($appearance['title']) ?></h2><p class="k-scheda-riga"><?= $out($appearance['intro']) ?></p></div></div>
                <form class="wf-form k-ip-aspetti" id="appearance" method="post" action="<?= $out(\Wf\Core\Url::to($appearance['path'])) ?>">
                    <input type="hidden" name="<?= $out($appearance['tokenField']) ?>" value="<?= $out($appearance['token']) ?>">
<?php foreach ($appearance['groups'] as $group): $longest = max(array_map(static fn (array $option): int => mb_strlen($option['label']), $group['options'])); ?>
                    <fieldset class="wf-choice k-ip-aspetto">
                        <legend class="wf-choice__legend"><strong><?= $out($group['legend']) ?></strong></legend>
                        <p class="wf-field__hint" id="<?= $out('appearance-' . $group['field'] . '-hint') ?>"><?= $out($group['hint']) ?></p>
                        <div class="wf-choice__options k-seg k-ip-seg">
<?php foreach ($group['options'] as $option): $id = 'appearance-' . $group['field'] . '-' . $option['value']; ?>
                            <label class="wf-choice__option<?= mb_strlen($option['label']) === $longest ? ' wf-choice__option--long' : '' ?>" for="<?= $out($id) ?>" title="<?= $out($option['label']) ?>"><input class="sr-only" id="<?= $out($id) ?>" type="radio" name="<?= $out($group['field']) ?>" value="<?= $out($option['value']) ?>"<?= $option['chosen'] ? ' checked' : '' ?> aria-describedby="<?= $out('appearance-' . $group['field'] . '-hint') ?>"><span class="wf-choice__text"><?= $out($option['label']) ?></span></label>
<?php endforeach; ?>
                        </div>
                    </fieldset>
<?php endforeach; ?>
                    <button class="k-b k-b-principale" id="appearance-save" type="submit"><?= $out($appearance['submit']) ?></button>
                </form>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-board-section" aria-labelledby="settings-board-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-board-title"><?= $out($board['title']) ?></h2><p class="k-scheda-riga"><?= $out($board['intro']) ?></p></div></div>
                <form class="wf-form k-ip-ordinamento" id="board" method="post" action="<?= $out(\Wf\Core\Url::to($board['path'])) ?>">
                    <input type="hidden" name="<?= $out($board['tokenField']) ?>" value="<?= $out($board['token']) ?>">
                    <ol class="wf-order k-ip-ordine" aria-label="<?= $out($board['legend']) ?>">
<?php foreach ($board['rows'] as $place => $row): ?>
                        <li class="wf-order__item">
                            <span class="wf-order__name"><b class="k-num" aria-hidden="true"><?= (int) $place + 1 ?></b> <?= $out($row['label']) ?><span class="sr-only">, <?= $out($row['position']) ?></span></span>
                            <span class="wf-order__moves">
<?php if (!$row['first']): ?>
                                <button class="k-i wf-order__move wf-order__move--up" type="submit" name="<?= $out($board['upField']) ?>" value="<?= $out($row['name']) ?>"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sort-up"/></svg><span class="sr-only"><?= $out($board['up']) ?> <?= $out($row['label']) ?></span></button>
<?php endif; ?>
<?php if (!$row['last']): ?>
                                <button class="k-i wf-order__move" type="submit" name="<?= $out($board['downField']) ?>" value="<?= $out($row['name']) ?>"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sort-down"/></svg><span class="sr-only"><?= $out($board['down']) ?> <?= $out($row['label']) ?></span></button>
<?php endif; ?>
                            </span>
                        </li>
<?php endforeach; ?>
                    </ol>
                    <button class="k-b k-b-quieto" type="submit" name="<?= $out($board['resetField']) ?>" value="<?= $out($board['resetField']) ?>"><?= $out($board['reset']) ?></button>
                </form>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-name-section" aria-labelledby="settings-name-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-name-title"><?= $out($data['nameTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['nameText']) ?></p></div></div>
                <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['namePath'])) ?>">
                    <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
                    <div class="wf-field k-lab">
                        <label class="wf-field__label" for="settings-name"><?= $out($data['nameLabel']) ?></label>
                        <span class="k-in"><input class="wf-field__input" id="settings-name" type="text" name="<?= $out($data['nameField']) ?>" value="<?= $out($data['nameCurrent']) ?>" autocomplete="name" enterkeyhint="done" maxlength="<?= (int) $data['nameMax'] ?>" required aria-describedby="settings-name-hint"></span>
                        <span class="wf-field__hint k-aiuto" id="settings-name-hint"><?= $out($data['nameHint']) ?></span>
                    </div>
                    <button class="k-b k-b-principale" type="submit"><?= $out($data['nameSubmit']) ?></button>
                </form>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-address-section" aria-labelledby="settings-address-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-address-title"><?= $out($data['addressTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['addressCurrent']) ?> <?= $out($data['addressText']) ?></p></div></div>
<?php if ($data['addressPending'] !== null): ?>
                <div class="k-ge-messaggio" data-tono="sapere" role="status">
                    <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
                    <p><?= $out($data['addressPending']) ?></p>
                </div>
<?php endif; ?>
                <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['addressPath'])) ?>" data-wf-form>
                    <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
                    <div class="k-ge-form-griglia">
                        <div class="wf-field k-lab">
                            <label class="wf-field__label" for="settings-address"><?= $out($data['addressLabel']) ?></label>
                            <span class="k-in"<?= ($data['addressInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="settings-address" type="email" name="<?= $out($data['addressField']) ?>" value="<?= $out($data['addressValue']) ?>" autocomplete="email" inputmode="email" enterkeyhint="next" autocapitalize="off" spellcheck="false" maxlength="<?= (int) $data['addressMax'] ?>" required<?= ($data['addressInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="settings-address-hint<?= ($data['addressInvalid'] ?? false) ? ' settings-notice' : '' ?>"></span>
                            <span class="wf-field__hint k-aiuto" id="settings-address-hint"><?= $out($data['addressHint']) ?></span>
                        </div>
                        <div class="wf-field k-lab">
                            <label class="wf-field__label" for="settings-address-password"><?= $out($data['addressPasswordLabel']) ?></label>
                            <span class="k-in"<?= ($data['passwordInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="settings-address-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required<?php if ($data['passwordInvalid'] ?? false): ?> aria-invalid="true" aria-describedby="settings-notice"<?php endif; ?>></span>
                        </div>
                    </div>
                    <button class="k-b k-b-principale" type="submit"><?= $out($data['addressSubmit']) ?></button>
                </form>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-export-section" aria-labelledby="settings-export-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-export-title"><?= $out($data['exportTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['exportText']) ?></p></div></div>
                <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['exportPath'])) ?>"><?= $out($data['exportLabel']) ?></a></p>
            </section>
            <section class="k-scheda k-ge-scheda k-ip-ancora" id="settings-more-section" aria-labelledby="settings-more-title">
                <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="settings-more-title"><?= $out($data['moreTitle']) ?></h2></div></div>
                <ul class="wf-sections__more k-ip-links">
                    <li><a class="k-ip-link-riga" href="<?= $out(\Wf\Core\Url::to($data['sessionsPath'])) ?>"><span><?= $out($data['sessionsLabel']) ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                    <li><a class="k-ip-link-riga" href="<?= $out(\Wf\Core\Url::to($data['apiPath'])) ?>"><span><?= $out($data['apiLabel']) ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                    <li><a class="k-ip-link-riga" href="<?= $out(\Wf\Core\Url::to($data['closurePath'])) ?>"><span><?= $out($data['closureLabel']) ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                    <li><a class="k-ip-link-riga" href="<?= $out(\Wf\Core\Url::to($data['versionPath'])) ?>"><span><?= $out($data['versionLabel']) ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                </ul>
            </section>
        </div>
    </div>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
