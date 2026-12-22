<?php
declare(strict_types=1);

/**
 * Il secondo fattore nei suoi tre stati, sulla stessa pagina: spento, proposto e acceso.
 *
 * Il segreto arriva all'applicazione in tre modi: il collegamento sul telefono, il codice QR disegnato qui,
 * sempre scuro su chiaro, e la chiave da scrivere a mano. Il codice non si chiede a un indirizzo a parte,
 * che porterebbe il segreto nei registri.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, requiredText: ?string, notice: ?string, countdown: ?array<string, string>, available: bool, unavailableText: string, armed: bool, armedText: string, remainingText: ?string, lowText: ?string, offText: string, startLabel: string, secret: ?string, secretLabel: string, secretHint: string, uri: ?string, linkTitle: string, linkText: string, openLabel: string, qr: ?array{path: string, side: int, label: string}, copyLabel: string, copiedText: string, copyFailedText: string, passcode: array, confirmLabel: string, passwordLabel: string, passwordHint: string, removeLabel: string, backLabel: ?string, backPath: string, startPath: string, confirmPath: string, removePath: string, token: string, tokenField: string, passwordField: string, passwordMax: int, passwordInvalid?: bool, calm?: bool} $data
 */
$notice = $data['notice'];
$token = '<input type="hidden" name="' . htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    . '" value="' . htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';

/* Lo script delle caselle serve solo quando il segreto va confermato. */
$scripts = ['passcode'];

/* Titoli e parole dei comandi dal catalogo; un avviso che non è un rifiuto prende il tono della notizia. */
$catalog = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT);
$revealLabel = $catalog['password.reveal'] ?? '';
$armedTitle = $catalog['factor.armed.title'] ?? '';
$offTitle = $catalog['factor.off.title'] ?? '';
$confirmHint = $catalog['factor.password.confirm.hint'] ?? '';
$calm = ($data['calm'] ?? false) || ($notice !== null && in_array($notice, [$catalog['factor.already'] ?? '', $catalog['factor.removed'] ?? ''], true));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel k-contenuto" id="content">
    <div class="k-ge-pagina k-ge-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($data['intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </header>
<?php if ($data['requiredText'] !== null): ?>
    <p class="m-0"><?= htmlspecialchars($data['requiredText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php endif; ?>
<?php if ($notice !== null): ?>
    <div class="k-fuori-avviso" data-tipo="<?= $calm ? 'notizia' : 'errore' ?>" id="factor-notice" role="<?= $calm ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $calm ? 'info' : 'warning' ?>"/></svg>
        <p<?php foreach ($data['countdown'] ?? [] as $attribute => $value): ?> <?= htmlspecialchars($attribute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?php if ($data['countdown'] === null): ?><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php else: ?><span aria-hidden="true"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="sr-only"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></p>
    </div>
<?php endif; ?>
<?php if ($data['armed']): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="factor-armed-title"><?= htmlspecialchars($armedTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2><p class="k-scheda-riga"><?= htmlspecialchars($data['armedText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div></div>
        <p><?= htmlspecialchars((string) $data['remainingText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php if ($data['lowText'] !== null): ?>
        <div class="k-fuori-avviso" data-tipo="errore" id="factor-low" role="alert">
            <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
            <p><?= htmlspecialchars($data['lowText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        </div>
<?php endif; ?>
        <form class="wf-form contents" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['removePath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <?= $token ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="factor-password"><?= htmlspecialchars($data['passwordLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><span class="wf-field__control k-ip-password"><input class="wf-field__input" id="factor-password" type="password" name="<?= htmlspecialchars($data['passwordField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required<?= ($data['passwordInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="factor-password-hint<?= ($data['passwordInvalid'] ?? false) ? ' factor-notice' : '' ?>"><button class="wf-field__reveal k-i" type="button" aria-pressed="false" aria-controls="factor-password" data-wf-show-password hidden><svg class="wf-field__reveal-show" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><svg class="wf-field__reveal-hide" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye-off"/></svg><span class="sr-only"><?= htmlspecialchars($revealLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></button></span></span>
            <span class="wf-field__hint k-aiuto" id="factor-password-hint"><?= htmlspecialchars($data['passwordHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <button class="k-b k-b-principale" type="submit"><?= htmlspecialchars($data['removeLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
        </form>
    </section>
<?php elseif ($data['secret'] !== null): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="factor-link-title"><?= htmlspecialchars($data['linkTitle'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2><p class="k-scheda-riga"><?= htmlspecialchars($data['linkText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div></div>
        <a class="k-b k-b-quieto k-2fa-apri" href="<?= htmlspecialchars((string) $data['uri'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-key"/></svg><?= htmlspecialchars($data['openLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
<?php if ($data['qr'] !== null): ?>
        <svg class="k-2fa-qr" viewBox="0 0 <?= (int) $data['qr']['side'] ?> <?= (int) $data['qr']['side'] ?>" width="<?= (int) $data['qr']['side'] * \Wf\View\QrCode::MODULE_PIXELS ?>" height="<?= (int) $data['qr']['side'] * \Wf\View\QrCode::MODULE_PIXELS ?>" role="img" aria-label="<?= htmlspecialchars($data['qr']['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" shape-rendering="crispEdges" focusable="false"><path d="<?= htmlspecialchars($data['qr']['path'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"/></svg>
<?php endif; ?>
        <p class="wf-field__label" id="factor-secret-label"><?= htmlspecialchars($data['secretLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <output class="wf-code k-2fa-segreto" id="factor-secret" aria-labelledby="factor-secret-label" aria-describedby="factor-secret-hint"><?= htmlspecialchars((string) $data['secret'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></output>
        <p class="k-2fa-copia"><button class="k-b k-b-quieto k-b-sm" type="button" hidden data-wf-copy="factor-secret" data-wf-copy-done="<?= htmlspecialchars($data['copiedText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-copy-failed="<?= htmlspecialchars($data['copyFailedText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['copyLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button> <span class="k-aiuto" role="status"></span></p>
        <p class="wf-field__hint k-aiuto" id="factor-secret-hint"><?= htmlspecialchars($data['secretHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <form class="wf-form contents" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['confirmPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <?= $token ?>
<?php require __DIR__ . '/partials/passcode.php'; ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="factor-password-confirm"><?= htmlspecialchars($data['passwordLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><span class="wf-field__control k-ip-password"><input class="wf-field__input" id="factor-password-confirm" type="password" name="<?= htmlspecialchars($data['passwordField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required aria-describedby="factor-password-confirm-hint"><button class="wf-field__reveal k-i" type="button" aria-pressed="false" aria-controls="factor-password-confirm" data-wf-show-password hidden><svg class="wf-field__reveal-show" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><svg class="wf-field__reveal-hide" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye-off"/></svg><span class="sr-only"><?= htmlspecialchars($revealLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></button></span></span>
            <span class="wf-field__hint k-aiuto" id="factor-password-confirm-hint"><?= htmlspecialchars($confirmHint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <button class="k-b k-b-principale" type="submit"><?= htmlspecialchars($data['confirmLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
        </form>
    </section>
<?php elseif (!$data['available']): ?>
    <div class="k-fuori-avviso" data-tipo="errore" role="alert">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
        <p><?= htmlspecialchars($data['unavailableText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </div>
<?php else: ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="factor-off-title"><?= htmlspecialchars($offTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2><p class="k-scheda-riga"><?= htmlspecialchars($data['offText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div></div>
        <form class="wf-form contents" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['startPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <?= $token ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="factor-password-start"><?= htmlspecialchars($data['passwordLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><span class="wf-field__control k-ip-password"><input class="wf-field__input" id="factor-password-start" type="password" name="<?= htmlspecialchars($data['passwordField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="current-password" enterkeyhint="send" maxlength="<?= (int) $data['passwordMax'] ?>" required aria-describedby="factor-password-start-hint"><button class="wf-field__reveal k-i" type="button" aria-pressed="false" aria-controls="factor-password-start" data-wf-show-password hidden><svg class="wf-field__reveal-show" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><svg class="wf-field__reveal-hide" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye-off"/></svg><span class="sr-only"><?= htmlspecialchars($revealLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></button></span></span>
            <span class="wf-field__hint k-aiuto" id="factor-password-start-hint"><?= htmlspecialchars($confirmHint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <button class="k-b k-b-principale" type="submit"><?= htmlspecialchars($data['startLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
        </form>
    </section>
<?php endif; ?>
<?php if ($data['backLabel'] !== null): ?>
    <p class="m-0"><a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['backPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></p>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
