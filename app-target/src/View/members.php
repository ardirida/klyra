<?php
declare(strict_types=1);

/**
 * Chi sta nello spazio, chi è invitato e i comandi di chi può cambiarlo.
 *
 * Chi non può cambiare niente non vede comandi né indirizzi. Togliere qualcuno e decidere chi possiede lo spazio sono
 * collegamenti alla schermata della conferma, non pulsanti. Il modulo che invita sta in fondo.
 *
 * @var array{view: string, inviteInvalid?: bool, inviteEmail: string, passwordLabel: string, passwordField: string, passwordMax: int, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notice: string, caption: string, columns: list<string>, rows: list<array{id: string, name: string, email: ?string, role: string, requested: ?string, closed: ?string, self: bool, observable: bool, decisions: list<array{label: string, path: string}>}>, writes: bool, emails: bool, request: ?array{text: string, form: ?string}, selfLabel: string, observeLabel: string, observePath: string, removeLabel: string, removePath: string, keepText: string, inviteTitle: string, inviteText: string, inviteLabel: string, inviteHint: string, inviteSubmit: string, invitePath: string, inviteId: string, pendingTitle: string, pendingEmpty: string, pendingCaption: string, inviterColumn: string, pendingColumn: string, pending: list<array{id: string, email: string, inviter: string, expires: string}>, withdrawLabel: string, withdrawPath: string, emailField: string, memberField: string, invitationField: string, operationField: string, operation: string, backLabel: string, backPath: string, token: string, tokenField: string} $data
 *
 * @markup notice, form
 */
$columns = $data['columns'];
$writes = $data['writes'];
$emails = $data['emails'];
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
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="members-people-title"><?= $out($data['caption']) ?></h2></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($columns[0]) ?></th>
<?php if ($emails): ?>
                        <th scope="col"><?= $out($columns[1]) ?></th>
<?php endif; ?>
                        <th scope="col"><?= $out($columns[2]) ?></th>
<?php if ($writes): ?>
                        <th scope="col"><?= $out($columns[3]) ?></th>
<?php endif; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr<?= $row['self'] ? ' aria-current="true"' : '' ?>>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?php if ($row['self']): ?><strong><?= $out($row['name']) ?></strong> <span class="k-distintivo"><?= $out($data['selfLabel']) ?></span><?php else: ?><?= $out($row['name']) ?><?php endif; ?></th>
<?php if ($emails && $row['email'] !== null): ?>
<?php /* Dove lo spazio è poco l'indirizzo va a capo dopo la chiocciola. */ [$box, $domain] = explode('@', $row['email'], 2) + ['', '']; ?>
                        <td data-col="<?= $out($columns[1]) ?>"><span class="k-cella-valore"><?= $out($box) ?>@<wbr><?= $out($domain) ?></span></td>
<?php endif; ?>
                        <td data-col="<?= $out($columns[2]) ?>"><span class="k-cella-valore"><?= $out($row['role']) ?>
<?php if ($row['requested'] !== null): ?>
                            <span class="wf-table__note k-aiuto block"><?= $out($row['requested']) ?></span>
<?php endif; ?>
<?php if ($row['closed'] !== null): ?>
                            <span class="wf-table__note k-aiuto block"><?= $out($row['closed']) ?></span>
<?php endif; ?>
                        </span></td>
<?php if ($writes): ?>
                        <td<?= $row['self'] ? '' : ' data-col="' . $out($columns[3]) . '"' ?>>
<?php if (!$row['self']): ?>
                            <div class="k-ge-azioni">
<?php foreach ($row['decisions'] as $decision): ?>
                            <a class="k-b k-b-quieto k-b-sm" href="<?= $out(\Wf\Core\Url::to($decision['path'])) ?>"><?= $out($decision['label']) ?><span class="sr-only">: <?= $out($row['name']) ?></span></a>
<?php endforeach; ?>
<?php if ($row['observable']): ?>
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['observePath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['memberField']) ?>" value="<?= $out($row['id']) ?>">
                                <button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($data['observeLabel']) ?><span class="sr-only">: <?= $out($row['name']) ?></span></button>
                            </form>
<?php endif; ?>
                            <a class="k-b k-b-quieto k-b-pericolo k-b-sm" href="<?= $out(\Wf\Core\Url::to($data['removePath'] . $row['id'])) ?>"><?= $out($data['removeLabel']) ?><span class="sr-only">: <?= $out($row['name']) ?></span></a>
                            </div>
<?php endif; ?>
                        </td>
<?php endif; ?>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php if ($data['request'] !== null): ?>
        <div class="k-ge-premessa">
            <p class="m-0"><?= $out($data['request']['text']) ?></p>
<?php if ($data['request']['form'] !== null): ?>
<?= $data['request']['form'] ?>
<?php endif; ?>
        </div>
<?php endif; ?>
    </section>
<?php if ($writes): ?>
    <p class="k-ge-premessa"><?= $out($data['keepText']) ?></p>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="members-pending-title"><?= $out($data['pendingTitle']) ?></h2></div></div>
<?php if ($data['pending'] === []): ?>
        <p><?= $out($data['pendingEmpty']) ?></p>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption><?= $out($data['pendingCaption']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= $out($columns[1]) ?></th>
                        <th scope="col"><?= $out($data['inviterColumn']) ?></th>
                        <th scope="col"><?= $out($data['pendingColumn']) ?></th>
                        <th scope="col"><?= $out($columns[3]) ?></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['pending'] as $invitation): ?>
                    <tr>
<?php [$box, $domain] = explode('@', $invitation['email'], 2) + ['', '']; ?>
                        <th scope="row" data-col="<?= $out($columns[1]) ?>"><?= $out($box) ?>@<wbr><?= $out($domain) ?></th>
                        <td data-col="<?= $out($data['inviterColumn']) ?>"><?= $out($invitation['inviter']) ?></td>
                        <td class="k-num" data-col="<?= $out($data['pendingColumn']) ?>"><?= $out($invitation['expires']) ?></td>
                        <td data-col="<?= $out($columns[3]) ?>">
                            <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['withdrawPath'])) ?>">
                                <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
                                <input type="hidden" name="<?= $out($data['invitationField']) ?>" value="<?= $out($invitation['id']) ?>">
                                <button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($data['withdrawLabel']) ?><span class="sr-only">, <?= $out($invitation['email']) ?></span></button>
                            </form>
                        </td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="members-invite-title"><?= $out($data['inviteTitle']) ?></h2><p class="k-scheda-riga"><?= $out($data['inviteText']) ?></p></div></div>
        <form class="wf-form k-ge-form" id="<?= $out($data['inviteId']) ?>" method="post" action="<?= $out(\Wf\Core\Url::to($data['invitePath'])) ?>">
            <input type="hidden" name="<?= $out($tokenField) ?>" value="<?= $out($token) ?>">
            <input type="hidden" name="<?= $out($data['operationField']) ?>" value="<?= $out($data['operation']) ?>">
            <div class="k-ge-form-griglia">
                <div class="wf-field k-lab">
                    <label class="wf-field__label" for="members-invite-email"><?= $out($data['inviteLabel']) ?></label>
                    <span class="k-in"<?= ($data['inviteInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="members-invite-email" name="<?= $out($data['emailField']) ?>" value="<?= $out($data['inviteEmail']) ?>" type="email" inputmode="email" enterkeyhint="next" autocapitalize="off" spellcheck="false" autocomplete="off" aria-describedby="members-invite-hint<?= ($data['inviteInvalid'] ?? false) ? ' members-notice' : '' ?>" required<?= ($data['inviteInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?>></span>
                    <span class="wf-field__hint k-aiuto" id="members-invite-hint"><?= $out($data['inviteHint']) ?></span>
                </div>
                <div class="wf-field k-lab">
                    <label class="wf-field__label" for="members-invite-password"><?= $out($data['passwordLabel']) ?></label>
                    <span class="k-in"><input class="wf-field__input" id="members-invite-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required></span>
                </div>
            </div>
            <button class="k-b k-b-principale" type="submit"><?= $out($data['inviteSubmit']) ?></button>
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
