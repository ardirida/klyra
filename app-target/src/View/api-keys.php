<?php
declare(strict_types=1);

/**
 * Le chiavi dell'interfaccia di programmazione: l'elenco, il modulo e il valore appena creato, mostrato una
 * volta sola. Chi non possiede lo spazio vede solo l'elenco.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notice: ?string, writes: bool, readOnly: ?string, born: ?array{name: string, token: string}, bornTitle: string, bornText: string, bornLabel: string, caption: string, columns: list<string>, rows: list<array{id: string, name: string, holder: string, scopes: list<string>, expires: string, lastUsed: ?string, revoked: ?string}>, revokedLabel: string, neverLabel: string, revokeLabel: string, revokePath: string, keyField: string, empty: ?string, createTitle: string, createText: string, nameLabel: string, nameHint: string, nameField: string, nameMax: int, scopesLabel: string, scopeChoices: list<array{field: string, value: string, label: string}>, lifetimeLabel: string, lifetimeField: string, lifetimes: list<array{value: string, label: string, chosen: bool}>, createSubmit: string, createPath: string, full: bool, fullText: string, backLabel: string, backPath: string, token: string, tokenField: string, passwordField: string, passwordLabel: string, passwordMax: int} $data
 *
 * @markup notice, empty
 */
$notice = $data['notice'];
$empty = $data['empty'];
$born = $data['born'];
$columns = $data['columns'];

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
<?= $notice ?>
<?php if ($born !== null): ?>
    <section class="k-scheda k-ge-scheda" aria-labelledby="api-born-title">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="api-born-title"><?= $out($data['bornTitle']) ?></h2></div></div>
        <div class="k-ge-messaggio" data-tono="sapere" role="alert">
            <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
            <p><?= $out($data['bornText']) ?></p>
        </div>
        <p class="m-0"><strong><?= $out($data['bornLabel']) ?> <?= $out($born['name']) ?></strong></p>
        <div class="k-ip-codice"><code class="wf-codes__item"><?= $out($born['token']) ?></code></div>
    </section>
<?php endif; ?>
<?php if (!$data['writes'] && $data['readOnly'] !== null): ?>
    <div class="k-ge-messaggio" data-tono="nota">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
        <p><?= $out($data['readOnly']) ?></p>
    </div>
<?php endif; ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="api-keys-title"><?= $out($data['caption']) ?></h2></div></div>
<?php if ($empty !== null): ?>
<?= $empty ?>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($columns as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
<?php if ($data['writes']): ?>
                        <th scope="col"><?= $out($data['revokeLabel']) ?></th>
<?php endif; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr<?= $row['revoked'] !== null ? ' aria-disabled="true"' : '' ?>>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?= $out($row['name']) ?><?php if ($row['revoked'] !== null): ?> <span class="wf-table__mark k-aiuto"><?= $out($data['revokedLabel']) ?> <?= $out($row['revoked']) ?></span><?php endif; ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><?= $out($row['holder']) ?></td>
                        <td data-col="<?= $out($columns[2]) ?>"><code><?= $out(implode(', ', $row['scopes'])) ?></code></td>
                        <td class="k-num" data-col="<?= $out($columns[3]) ?>"><?= $out($row['expires']) ?></td>
                        <td data-col="<?= $out($columns[4]) ?>"><?= $out($row['lastUsed'] ?? $data['neverLabel']) ?></td>
<?php if ($data['writes']): ?>
                        <td data-col="<?= $out($data['revokeLabel']) ?>">
<?php if ($row['revoked'] === null): ?>
                            <details class="k-ip-revoca">
                                <summary class="k-b k-b-quieto k-b-pericolo k-b-sm"><?= $out($data['revokeLabel']) ?><span class="sr-only">, <?= $out($row['name']) ?></span></summary>
                                <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['revokePath'])) ?>">
                                    <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
                                    <input type="hidden" name="<?= $out($data['keyField']) ?>" value="<?= $out($row['id']) ?>">
                                    <button class="k-b k-b-pericolo k-b-sm" type="submit"><?= $out($data['revokeLabel']) ?> <?= $out($row['name']) ?></button>
                                </form>
                            </details>
<?php endif; ?>
                        </td>
<?php endif; ?>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>
<?php if ($data['writes']): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="api-create-title"><?= $out($data['createTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['createText']) ?></p></div></div>
<?php if ($data['full']): ?>
        <p><?= $out($data['fullText']) ?></p>
<?php else: ?>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['createPath'])) ?>" data-wf-form>
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($data['operation']) ?>">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="api-name"><?= $out($data['nameLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="api-name" type="text" name="<?= $out($data['nameField']) ?>" value="<?= $out($data['nameValue']) ?>" autocomplete="off" enterkeyhint="next" maxlength="<?= (int) $data['nameMax'] ?>" aria-describedby="api-name-hint" required></span>
                <span class="wf-field__hint k-aiuto" id="api-name-hint"><?= $out($data['nameHint']) ?></span>
            </div>
            <fieldset class="wf-choice">
                <legend class="wf-choice__legend"><?= $out($data['scopesLabel']) ?></legend>
<?php foreach ($data['scopeChoices'] as $index => $choice): ?>
                <label class="wf-choice__option" for="api-scope-<?= (int) $index ?>"><input id="api-scope-<?= (int) $index ?>" type="checkbox" name="<?= $out($choice['field']) ?>" value="<?= $out($choice['value']) ?>"<?= $choice['checked'] ? ' checked' : '' ?>> <?= $out($choice['label']) ?></label>
<?php endforeach; ?>
            </fieldset>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="api-lifetime"><?= $out($data['lifetimeLabel']) ?></label>
                <span class="k-in"><select class="wf-field__input k-ge-select" id="api-lifetime" name="<?= $out($data['lifetimeField']) ?>">
<?php foreach ($data['lifetimes'] as $choice): ?>
                    <option value="<?= $out($choice['value']) ?>"<?= $choice['chosen'] ? ' selected' : '' ?>><?= $out($choice['label']) ?></option>
<?php endforeach; ?>
                </select></span>
            </div>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="api-password"><?= $out($data['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="api-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required></span>
            </div>
            <button class="k-b k-b-principale" type="submit"><?= $out($data['createSubmit']) ?></button>
        </form>
<?php endif; ?>
    </section>
<?php endif; ?>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
