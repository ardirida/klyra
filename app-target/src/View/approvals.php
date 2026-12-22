<?php
declare(strict_types=1);

/**
 * L'operazione da confermare e le richieste che aspettano una seconda persona.
 *
 * Con un proprietario solo il modulo chiede password e nome e lo dichiara; con due o più mostra a che punto è
 * la richiesta, e l'operazione si compie solo dopo il consenso. L'elenco lo vede solo chi governa lo spazio.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notice: string, gate: ?array{operation: string, title: string, text: string, subject: string, member: string, fields: string, actionPath: string, submitLabel: string, reinforced: bool, aloneText: string, waitingText: string, pending: bool, granted: bool, pendingText: string, grantedText: string, expires: string, askLabel: string, askPath: string, passwordLabel: string, confirmLabel: string, confirmHint: string, passwordField: string, confirmField: string, passwordMax: int, requester: bool}, listTitle: string, listEmpty: string, listCaption: string, columns: list<string>, requests: ?list<array{id: string, operation: string, subject: string, requester: string, expires: string, state: string, granter: string, grantable: bool}>, grantLabel: string, grantPath: string, dropLabel: string, dropPath: string, requestField: string, operationField: string, memberField: string, backLabel: string, backPath: string, token: string, tokenField: string} $data
 *
 * @markup notice, fields
 */
$columns = $data['columns'];
$gate = $data['gate'];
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
<?php if ($gate !== null): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="approvals-gate-title"><?= $out($gate['title']) ?></h2><p class="k-scheda-riga"><?= $out($gate['text']) ?></p></div></div>
<?php if ($gate['reinforced']): ?>
        <p><?= $out($gate['aloneText']) ?></p>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($gate['actionPath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
<?php if ($gate['member'] !== ''): ?>
            <input type="hidden" name="<?= $out($data['memberField']) ?>" value="<?= $out($gate['member']) ?>">
<?php endif; ?>
<?= $gate['fields'] ?>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="approvals-password"><?= $out($gate['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="approvals-password" type="password" name="<?= $out($gate['passwordField']) ?>" autocomplete="current-password" enterkeyhint="next" maxlength="<?= (int) $gate['passwordMax'] ?>" required<?php if ($data['passwordInvalid'] ?? false): ?> aria-invalid="true" aria-describedby="approvals-notice"<?php endif; ?>></span>
            </div>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="approvals-confirm"><?= $out($gate['confirmLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="approvals-confirm" type="text" name="<?= $out($gate['confirmField']) ?>" autocomplete="off" enterkeyhint="send" spellcheck="false" required<?= ($data['confirmInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="approvals-confirm-hint<?= ($data['confirmInvalid'] ?? false) ? ' approvals-notice' : '' ?>"></span>
                <span class="wf-field__hint k-aiuto" id="approvals-confirm-hint"><?= $out($gate['confirmHint']) ?></span>
            </div>
            <button class="k-b k-b-quieto k-b-pericolo" type="submit"><?= $out($gate['submitLabel']) ?></button>
        </form>
<?php elseif ($gate['granted']): ?>
        <p><?= $out($gate['grantedText']) ?></p>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($gate['actionPath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
<?php if ($gate['member'] !== ''): ?>
            <input type="hidden" name="<?= $out($data['memberField']) ?>" value="<?= $out($gate['member']) ?>">
<?php endif; ?>
<?= $gate['fields'] ?>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="approvals-granted-password"><?= $out($gate['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="approvals-granted-password" type="password" name="<?= $out($gate['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $gate['passwordMax'] ?>" required></span>
            </div>
            <button class="k-b k-b-quieto k-b-pericolo" type="submit"><?= $out($gate['submitLabel']) ?></button>
        </form>
<?php elseif ($gate['pending']): ?>
        <p><?= $out($gate['pendingText']) ?> <?= $out($gate['expires']) ?></p>
<?php else: ?>
        <p><?= $out($gate['waitingText']) ?></p>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($gate['askPath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($gate['operation']) ?>">
<?php if ($gate['member'] !== ''): ?>
            <input type="hidden" name="<?= $out($data['memberField']) ?>" value="<?= $out($gate['member']) ?>">
<?php endif; ?>
            <button class="k-b k-b-principale" type="submit"><?= $out($gate['askLabel']) ?></button>
        </form>
<?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($data['requests'] !== null): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="approvals-list-title"><?= $out($data['listTitle']) ?></h2></div></div>
<?php if ($data['requests'] === []): ?>
        <p><?= $out($data['listEmpty']) ?></p>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption><?= $out($data['listCaption']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($columns as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['requests'] as $request): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?= $out($request['operation']) ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><?= $out($request['subject']) ?></td>
                        <td data-col="<?= $out($columns[2]) ?>"><?= $out($request['requester']) ?></td>
                        <td data-col="<?= $out($columns[3]) ?>"><?= $out($request['expires']) ?></td>
                        <td data-col="<?= $out($columns[4]) ?>"><?= $out($request['state']) ?><?= $request['granter'] === '' ? '' : ' ' . $out($request['granter']) ?></td>
                        <td data-col="<?= $out($columns[5]) ?>">
                            <div class="k-ge-azioni">
<?php if ($request['grantable']): ?>
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['grantPath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['requestField']) ?>" value="<?= $out($request['id']) ?>">
                                <button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($data['grantLabel']) ?><span class="sr-only">, <?= $out($request['operation']) ?>, <?= $out($request['subject']) ?></span></button>
                            </form>
<?php endif; ?>
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['dropPath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['requestField']) ?>" value="<?= $out($request['id']) ?>">
                                <button class="k-b k-b-quieto k-b-pericolo k-b-sm" type="submit"><?= $out($data['dropLabel']) ?><span class="sr-only">, <?= $out($request['operation']) ?>, <?= $out($request['subject']) ?></span></button>
                            </form>
                            </div>
                        </td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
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
