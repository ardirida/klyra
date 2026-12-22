<?php
declare(strict_types=1);

/**
 * Il secondo passo dell'accesso: il codice del telefono, oppure un codice di rientro. Una forma alla volta.
 *
 * @var array{view: string, calm?: bool, username?: string, invalid?: bool, title: string, name: string, share: ?array, intro: string, recovery: bool, passcode: array, recoveryLabel: string, recoveryHint: string, switchLabel: string, switchPath: string, submitLabel: string, backLabel: string, backPath: string, actionPath: string, notice: ?string, countdown: ?array<string, string>, token: string, tokenField: string, codeField: string, destinationField: string, destination: ?string, methodField: string, methodRecovery: string, recoveryLength: int, recoveryWidth: ?string} $data
 */
$notice = $data['notice'];

$describe = $notice === null ? 'code-hint' : 'code-hint code-notice';

/* Lo script delle caselle serve solo al codice del telefono. */
$scripts = ['passcode'];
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
    <div class="k-fuori-avviso" data-tipo="<?= ($data['calm'] ?? false) ? 'notizia' : 'errore' ?>" id="code-notice" role="<?= ($data['calm'] ?? false) ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= ($data['calm'] ?? false) ? 'info' : 'warning' ?>"/></svg>
        <p<?php foreach ($data['countdown'] ?? [] as $attribute => $value): ?> <?= htmlspecialchars($attribute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?php if ($data['countdown'] === null): ?><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php else: ?><span aria-hidden="true"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="sr-only"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['actionPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php /* Il nome del conto per il gestore di password: nascosto, senza nome e senza fuoco. */ ?>
<?php if (($data['username'] ?? '') !== ''): ?>
        <input type="email" autocomplete="username" value="<?= htmlspecialchars($data['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" hidden readonly>
<?php endif; ?>
<?php if ($data['destination'] !== null): ?>
        <input type="hidden" name="<?= htmlspecialchars($data['destinationField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['destination'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endif; ?>
<?php if ($data['recovery']): ?>
        <input type="hidden" name="<?= htmlspecialchars($data['methodField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['methodRecovery'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="code-value"><?= htmlspecialchars($data['recoveryLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><input class="wf-field__input<?= $data['recoveryWidth'] === null ? '' : ' wf-field__input--width-' . htmlspecialchars($data['recoveryWidth'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" id="code-value" type="text" name="<?= htmlspecialchars($data['codeField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="one-time-code" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="send" inputmode="text" maxlength="<?= (int) $data['recoveryLength'] ?>" required autofocus<?= ($data['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= htmlspecialchars($describe, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></span>
            <span class="wf-field__hint k-aiuto" id="code-hint"><?= htmlspecialchars($data['recoveryHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
<?php else: ?>
<?php require __DIR__ . '/partials/passcode.php'; ?>
<?php endif; ?>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
    <div class="k-fuori-azioni">
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['switchPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['switchLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['backPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
