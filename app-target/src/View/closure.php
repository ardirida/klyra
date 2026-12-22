<?php
declare(strict_types=1);

/**
 * La chiusura del conto: che cosa si perde, quando, che cosa resta, poi il modulo.
 *
 * Se serve il consenso di un altro proprietario, al posto del modulo c'è il pulsante che lo chiede.
 *
 * @var array{view: string, passwordInvalid?: bool, confirmInvalid?: bool, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>, signOut: ?array{path: string, label: string, token: string, tokenField: string}}, intro: string, countsTitle: string, countsCaption: string, countColumns: list<string>, counts: list<array{label: string, total: string}>, whenTitle: string, whenText: string, whereTitle: string, whereText: string, keptText: string, exportText: string, exportLabel: string, exportPath: string, aloneText: string, stakeText: string, awaits: bool, awaitsText: string, askLabel: string, askPath: string, approvalsLabel: string, approvalsPath: string, operationField: string, operation: string, formTitle: string, formText: string, passwordLabel: string, confirmLabel: string, confirmHint: string, submitLabel: string, actionPath: string, backLabel: string, backPath: string, notice: ?string, token: string, tokenField: string, passwordField: string, confirmField: string, passwordMax: int} $data
 *
 * @markup notice
 */
$columns = $data['countColumns'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel k-contenuto" id="content">
    <div class="k-ge-pagina k-ip-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?= $data['notice'] ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['countsTitle']) ?></h2></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption><?= $out($data['countsCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($columns[0]) ?></th>
                        <th scope="col"><?= $out($columns[1]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['counts'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><?= $out($row['total']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['whenTitle']) ?></h2></div></div>
        <p><?= $out($data['whenText']) ?></p>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['whereTitle']) ?></h2></div></div>
        <p><?= $out($data['whereText']) ?></p>
        <p><?= $out($data['keptText']) ?></p>
    </section>
    <p class="k-ge-premessa"><?= $out($data['exportText']) ?> <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['exportPath'])) ?>"><?= $out($data['exportLabel']) ?></a></p>
<?php if ($data['stakeText'] !== ''): ?>
    <p class="k-ge-premessa"><?= $out($data['stakeText']) ?></p>
<?php endif; ?>
<?php if ($data['awaits']): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['formTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['awaitsText']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['askPath'])) ?>">
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($data['operation']) ?>">
            <button class="k-b k-b-principale" type="submit"><?= $out($data['askLabel']) ?></button>
        </form>
        <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['approvalsPath'])) ?>"><?= $out($data['approvalsLabel']) ?></a></p>
    </section>
<?php else: ?>
    <section class="k-scheda k-ge-scheda k-ge-pericolo">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['formTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['formText']) ?></p></div></div>
<?php if ($data['aloneText'] !== ''): ?>
        <p><?= $out($data['aloneText']) ?></p>
<?php endif; ?>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['actionPath'])) ?>">
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="closure-password"><?= $out($data['passwordLabel']) ?></label>
                <span class="k-in"<?= ($data['passwordInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="closure-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="next" maxlength="<?= (int) $data['passwordMax'] ?>" required<?php if ($data['passwordInvalid'] ?? false): ?> aria-invalid="true" aria-describedby="closure-notice"<?php endif; ?>></span>
            </div>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="closure-confirm"><?= $out($data['confirmLabel']) ?></label>
                <span class="k-in"<?= ($data['confirmInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="closure-confirm" type="text" name="<?= $out($data['confirmField']) ?>" autocomplete="off" enterkeyhint="send" autocapitalize="off" spellcheck="false" required<?= ($data['confirmInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="closure-confirm-hint<?= ($data['confirmInvalid'] ?? false) ? ' closure-notice' : '' ?>"></span>
                <span class="wf-field__hint k-aiuto" id="closure-confirm-hint"><?= $out($data['confirmHint']) ?></span>
            </div>
            <button class="k-b k-b-quieto k-b-pericolo" type="submit"><?= $out($data['submitLabel']) ?></button>
        </form>
    </section>
<?php endif; ?>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
