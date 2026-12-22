<?php
declare(strict_types=1);

/**
 * Il modulo che chiede l'indirizzo per il recupero. Non promette che il conto esista: un messaggio parte
 * comunque. Campo esca e marcatore temporale come nella registrazione.
 *
 * @var array{view: string, calm?: bool, invalid?: bool, title: string, name: string, share: ?array, intro: string, emailLabel: string, emailHint: string, challengeField: string, solutionField: string, challenge: string, decoyId: string, decoyLabel: string, submitLabel: string, signInLabel: string, signInPath: string, recoverPath: string, notice: ?string, countdown: ?array<string, string>, token: string, tokenField: string, emailField: string, emailValue: string, decoyField: string, stampField: string, stamp: string, emailMax: int} $data
 */
/* Lo script della prova di lavoro, solo dove serve. */
$scripts = ['proof'];

$notice = $data['notice'];

$describe = $notice === null ? 'recovery-email-hint' : 'recovery-email-hint recovery-notice';
?>
<?php require __DIR__ . '/partials/document.php'; ?>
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
    <div class="k-fuori-avviso" data-tipo="<?= ($data['calm'] ?? false) ? 'notizia' : 'errore' ?>" id="recovery-notice" role="<?= ($data['calm'] ?? false) ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= ($data['calm'] ?? false) ? 'info' : 'warning' ?>"/></svg>
        <p<?php foreach ($data['countdown'] ?? [] as $attribute => $value): ?> <?= htmlspecialchars($attribute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?php if ($data['countdown'] === null): ?><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php else: ?><span aria-hidden="true"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="sr-only"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['recoverPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php require __DIR__ . '/partials/decoy.php'; ?>
<?php require __DIR__ . '/partials/proof.php'; ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="recovery-email"><?= htmlspecialchars($data['emailLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><input class="wf-field__input" id="recovery-email" type="email" name="<?= htmlspecialchars($data['emailField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['emailValue'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="username" inputmode="email" enterkeyhint="send" autocapitalize="off" spellcheck="false" maxlength="<?= (int) $data['emailMax'] ?>" required autofocus<?= ($data['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= htmlspecialchars($describe, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></span>
            <span class="wf-field__hint k-aiuto" id="recovery-email-hint"><?= htmlspecialchars($data['emailHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
    <div class="k-fuori-azioni">
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['signInPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['signInLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
