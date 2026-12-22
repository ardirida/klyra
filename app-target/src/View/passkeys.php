<?php
declare(strict_types=1);

/**
 * Le chiavi del dispositivo: l'elenco, l'aggiunta, la rimozione e l'interruttore della password.
 *
 * I moduli che parlano con il dispositivo arrivano nascosti e li mostra lo script quando il browser lo
 * sa fare. Ogni rimozione chiede la password; per spegnere la password servono due chiavi.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, unsupported: string, notice: ?string, caption: string, columns: list<string>, rows: list<array{id: string, name: string, synced: bool, created: string, used: ?string}>, syncedLabel: string, neverLabel: string, empty: ?string, full: bool, fullText: string, add: array{title: string, text: string, nameLabel: string, nameHint: string, nameField: string, nameMax: int, passwordLabel: string, submit: string, working: string, path: string, attestationField: string, transportsField: string, handle: string, userName: string, displayName: string, algorithms: string}, remove: ?array{title: string, text: string, label: string, field: string, choices: list<array{value: string, label: string}>, passwordLabel: string, submit: string, path: string}, password: array{title: string, disabled: bool, text: string, enough: bool, fewText: string, passwordLabel: string, offSubmit: string, offPath: string, onSubmit: string, onPath: string, working: string}, passkey: array{challengeField: string, challenge: string, clientField: string, credentialField: string, authenticatorField: string, signatureField: string, rpId: string, rpName: string, timeout: string, known: string}, passwordField: string, passwordMax: int, backLabel: string, backPath: string, token: string, tokenField: string} $data
 *
 * @markup notice, empty
 */
$scripts = ['passkey'];

$columns = $data['columns'];
$notice = $data['notice'];
$empty = $data['empty'];
$passkey = $data['passkey'];
$add = $data['add'];
$remove = $data['remove'];
$password = $data['password'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/** Gli attributi che dicono allo script il sito e i campi della risposta del dispositivo. */
$ceremony = [
    'data-wf-passkey-rp' => $passkey['rpId'],
    'data-wf-passkey-rp-name' => $passkey['rpName'],
    'data-wf-passkey-timeout' => $passkey['timeout'],
    'data-wf-passkey-known' => $passkey['known'],
    'data-wf-passkey-challenge' => $passkey['challengeField'],
    'data-wf-passkey-client' => $passkey['clientField'],
    'data-wf-passkey-credential' => $passkey['credentialField'],
    'data-wf-passkey-authenticator' => $passkey['authenticatorField'],
    'data-wf-passkey-signature' => $passkey['signatureField'],
];
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina k-ip-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?= $notice ?>
    <div class="k-ge-messaggio" data-tono="sapere" data-wf-passkey-unsupported>
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
        <p><?= $out($data['unsupported']) ?></p>
    </div>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['caption']) ?></h2></div></div>
<?php if ($empty !== null): ?>
<?= $empty ?>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($columns as $index => $column): ?>
<?php if ($index === 1): ?>
                        <th scope="col" aria-sort="descending"><span class="inline-flex! items-center! [gap:var(--k-s-1)]!"><?= $out($column) ?><svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sort-down"/></svg></span></th>
<?php else: ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endif; ?>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><strong><?= $out($row['name']) ?></strong><?php if ($row['synced']): ?> <span class="k-distintivo"><?= $out($data['syncedLabel']) ?></span><?php endif; ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><?= $out($row['created']) ?></td>
                        <td data-col="<?= $out($columns[2]) ?>"><?= $out($row['used'] ?? $data['neverLabel']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($add['title']) ?></h2><p class="k-scheda-riga"><?= $out($add['text']) ?></p></div></div>
<?php if ($data['full']): ?>
        <p><?= $out($data['fullText']) ?></p>
<?php else: ?>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($add['path'])) ?>" data-wf-passkey="create"<?php foreach ($ceremony as $attribute => $value): ?> <?= $out($attribute) ?>="<?= $out($value) ?>"<?php endforeach; ?> data-wf-passkey-handle="<?= $out($add['handle']) ?>" data-wf-passkey-user="<?= $out($add['userName']) ?>" data-wf-passkey-display="<?= $out($add['displayName']) ?>" data-wf-passkey-algorithms="<?= $out($add['algorithms']) ?>" data-wf-passkey-attestation="<?= $out($add['attestationField']) ?>" data-wf-passkey-transports="<?= $out($add['transportsField']) ?>" data-wf-passkey-working="<?= $out($add['working']) ?>" hidden>
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <input type="hidden" name="<?= $out($passkey['challengeField']) ?>" value="<?= $out($passkey['challenge']) ?>">
            <input type="hidden" name="<?= $out($add['attestationField']) ?>" value="">
            <input type="hidden" name="<?= $out($passkey['clientField']) ?>" value="">
            <input type="hidden" name="<?= $out($add['transportsField']) ?>" value="">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="passkeys-name"><?= $out($add['nameLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="passkeys-name" type="text" name="<?= $out($add['nameField']) ?>" value="<?= $out($add['nameValue'] ?? '') ?>" autocomplete="off" enterkeyhint="next" maxlength="<?= (int) $add['nameMax'] ?>" aria-describedby="passkeys-name-hint<?= ($data['nameInvalid'] ?? false) ? ' passkeys-notice' : '' ?>" required<?= ($data['nameInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?>></span>
                <span class="wf-field__hint k-aiuto" id="passkeys-name-hint"><?= $out($add['nameHint']) ?></span>
            </div>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="passkeys-add-password"><?= $out($add['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="passkeys-add-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required></span>
            </div>
            <button class="k-b k-b-principale" type="submit"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-key"/></svg><?= $out($add['submit']) ?></button>
            <p class="wf-field__hint k-aiuto m-0" data-wf-passkey-status aria-live="polite"></p>
        </form>
<?php endif; ?>
    </section>
<?php if ($remove !== null): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($remove['title']) ?></h2><p class="k-scheda-riga"><?= $out($remove['text']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($remove['path'])) ?>">
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="passkeys-remove-key"><?= $out($remove['label']) ?></label>
                <span class="k-in"><select class="wf-field__input k-ge-select" id="passkeys-remove-key" name="<?= $out($remove['field']) ?>" required>
                    <option value=""><?= $out($remove['choose']) ?></option>
<?php foreach ($remove['choices'] as $choice): ?>
                    <option value="<?= $out($choice['value']) ?>"><?= $out($choice['label']) ?></option>
<?php endforeach; ?>
                </select></span>
            </div>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="passkeys-remove-password"><?= $out($remove['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="passkeys-remove-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required></span>
            </div>
            <button class="k-b k-b-quieto" type="submit"><?= $out($remove['submit']) ?></button>
        </form>
    </section>
<?php endif; ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($password['title']) ?></h2><p class="k-scheda-riga"><?= $out($password['text']) ?></p></div></div>
<?php if ($password['disabled']): ?>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($password['onPath'])) ?>" data-wf-passkey="get"<?php foreach ($ceremony as $attribute => $value): ?> <?= $out($attribute) ?>="<?= $out($value) ?>"<?php endforeach; ?> data-wf-passkey-working="<?= $out($password['working']) ?>" hidden>
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <input type="hidden" name="<?= $out($passkey['challengeField']) ?>" value="<?= $out($passkey['challenge']) ?>">
            <input type="hidden" name="<?= $out($passkey['credentialField']) ?>" value="">
            <input type="hidden" name="<?= $out($passkey['clientField']) ?>" value="">
            <input type="hidden" name="<?= $out($passkey['authenticatorField']) ?>" value="">
            <input type="hidden" name="<?= $out($passkey['signatureField']) ?>" value="">
            <button class="k-b k-b-principale" type="submit"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-key"/></svg><?= $out($password['onSubmit']) ?></button>
            <p class="wf-field__hint k-aiuto m-0" data-wf-passkey-status aria-live="polite"></p>
        </form>
<?php elseif (!$password['enough']): ?>
        <p><?= $out($password['fewText']) ?></p>
<?php else: ?>
        <form class="wf-form k-ge-form" method="post" action="<?= $out(\Wf\Core\Url::to($password['offPath'])) ?>">
            <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="passkeys-off-password"><?= $out($password['passwordLabel']) ?></label>
                <span class="k-in"><input class="wf-field__input" id="passkeys-off-password" type="password" name="<?= $out($data['passwordField']) ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required></span>
            </div>
            <button class="k-b k-b-quieto" type="submit"><?= $out($password['offSubmit']) ?></button>
        </form>
<?php endif; ?>
    </section>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
