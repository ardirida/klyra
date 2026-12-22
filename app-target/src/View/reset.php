<?php
declare(strict_types=1);

/**
 * La scelta della password nuova da un collegamento di recupero.
 *
 * Il valore del collegamento sta solo nell'indirizzo a cui il modulo invia. La password si chiede una volta
 * sola, con le regole sotto il campo.
 *
 * @var array{view: string, calm?: bool, username?: string, title: string, name: string, share: ?array, intro: string, password: array, submitLabel: string, resetPath: string, notice: ?string, token: string, tokenField: string} $data
 */
$notice = $data['notice'];
$scripts = ['password'];
?>
<?php
$script = false;
require __DIR__ . '/partials/document.php';
?>
<body class="wf-body wf-body--centred k-fondo k-fuori" data-direzione="lastra">
<?php require __DIR__ . '/partials/icons.php'; ?>
<main class="wf-panel k-fuori-colonna">
    <div class="k-card k-fuori-carta">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/partials/logo.php'; ?>
    </p>
    <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <div class="k-fuori-intro"><p><?= htmlspecialchars($data['intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div>
<?php if ($notice !== null): ?>
    <div class="k-fuori-avviso" data-tipo="<?= ($data['calm'] ?? false) ? 'notizia' : 'errore' ?>" id="reset-notice" role="<?= ($data['calm'] ?? false) ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= ($data['calm'] ?? false) ? 'info' : 'warning' ?>"/></svg>
        <p><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['resetPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php /* Il nome del conto per il gestore di password: nascosto, senza nome e senza fuoco. */ ?>
<?php if (($data['username'] ?? '') !== ''): ?>
        <input type="email" autocomplete="username" value="<?= htmlspecialchars($data['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" hidden readonly>
<?php endif; ?>
<?php $passwordOutside = true; ?>
<?php require __DIR__ . '/partials/password.php'; ?>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
