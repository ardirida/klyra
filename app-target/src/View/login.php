<?php
declare(strict_types=1);

/**
 * Il modulo di accesso.
 *
 * Con credenziali sbagliate l'avviso non dice quale campo, per non aiutare chi prova indirizzi altrui.
 * Un'attesa si stampa due volte: una che lo script aggiorna e una ferma per chi ascolta. Il collegamento al
 * recupero sta sotto il modulo, non nel rifiuto.
 *
 * @var array{view: string, revision: ?string, invalid?: bool, title: string, name: string, share: ?array, intro: string, emailLabel: string, passwordLabel: string, submitLabel: string, recoveryLabel: string, recoveryPath: string, signUpLabel: string, signUpPath: ?string, signUpClosed: string, notice: ?string, calm: bool, countdown: ?array<string, string>, token: string, tokenField: string, emailField: string, emailValue: string, passwordField: string, destinationField: string, destination: ?string, challengeField: string, solutionField: string, challenge: string, decoyId: string, decoyLabel: string, decoyField: string, stampField: string, stamp: string, passkey: array<string, string>} $data
 */
/* Gli script della prova di lavoro e della chiave del dispositivo, solo su questa pagina. */
$scripts = ['proof', 'passkey'];

/* Le parole del comando che mostra la password e la riga che ricorda quale password si chiede. */
$catalog = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT);
$revealLabel = $catalog['password.reveal'] ?? '';
$passwordHint = $catalog['signin.password.hint'] ?? '';

$notice = $data['notice'];
$revision = $data['revision'];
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
    <div class="k-fuori-avviso" data-tipo="<?= $data['calm'] ? 'notizia' : 'errore' ?>" id="signin-notice" role="<?= $data['calm'] ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $data['calm'] ? 'info' : 'warning' ?>"/></svg>
        <p<?php foreach ($data['countdown'] ?? [] as $attribute => $value): ?> <?= htmlspecialchars($attribute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?php if ($data['countdown'] === null): ?><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php else: ?><span aria-hidden="true"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="sr-only"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to(\Wf\Core\Routes::SIGN_IN), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-no-session>
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php if ($data['destination'] !== null): ?>
        <input type="hidden" name="<?= htmlspecialchars($data['destinationField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['destination'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endif; ?>
<?php require __DIR__ . '/partials/decoy.php'; ?>
<?php require __DIR__ . '/partials/proof.php'; ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="signin-email"><?= htmlspecialchars($data['emailLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"<?= ($data['invalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="signin-email" type="email" name="<?= htmlspecialchars($data['emailField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['emailValue'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="username" inputmode="email" enterkeyhint="next" autocapitalize="off" spellcheck="false" maxlength="190" required autofocus<?= ($data['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?><?php if ($notice !== null): ?> aria-describedby="signin-notice"<?php endif; ?>></span>
        </div>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="signin-password"><?= htmlspecialchars($data['passwordLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"<?= ($data['invalid'] ?? false) ? ' data-errore' : '' ?>><span class="wf-field__control k-ip-password"><input class="wf-field__input" id="signin-password" type="password" name="<?= htmlspecialchars($data['passwordField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="current-password" enterkeyhint="send" maxlength="512" required<?= ($data['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="signin-password-hint<?= $notice !== null ? ' signin-notice' : '' ?>"><button class="wf-field__reveal k-i" type="button" aria-pressed="false" aria-controls="signin-password" data-wf-show-password hidden><svg class="wf-field__reveal-show" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><svg class="wf-field__reveal-hide" width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye-off"/></svg><span class="sr-only"><?= htmlspecialchars($revealLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></button></span></span>
            <span class="wf-field__hint k-aiuto" id="signin-password-hint"><?= htmlspecialchars($passwordHint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
    <form class="wf-form wf-passkey k-fuori-chiave" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['passkey']['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey="get" data-wf-passkey-rp="<?= htmlspecialchars($data['passkey']['rpId'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-timeout="<?= htmlspecialchars($data['passkey']['timeout'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-challenge="<?= htmlspecialchars($data['passkey']['challengeField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-credential="<?= htmlspecialchars($data['passkey']['credentialField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-client="<?= htmlspecialchars($data['passkey']['clientField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-authenticator="<?= htmlspecialchars($data['passkey']['authenticatorField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-passkey-signature="<?= htmlspecialchars($data['passkey']['signatureField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" hidden>
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php if ($data['destination'] !== null): ?>
        <input type="hidden" name="<?= htmlspecialchars($data['destinationField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['destination'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endif; ?>
        <input type="hidden" name="<?= htmlspecialchars($data['passkey']['challengeField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['passkey']['challenge'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['passkey']['credentialField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="">
        <input type="hidden" name="<?= htmlspecialchars($data['passkey']['clientField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="">
        <input type="hidden" name="<?= htmlspecialchars($data['passkey']['authenticatorField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="">
        <input type="hidden" name="<?= htmlspecialchars($data['passkey']['signatureField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="">
        <button class="k-b k-b-secondario k-fuori-pieno wf-passkey__button" type="submit"><svg width="24" height="24" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-fingerprint"/></svg><?= htmlspecialchars($data['passkey']['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
        <p class="wf-field__hint wf-passkey__hint k-aiuto m-0"><?= htmlspecialchars($data['passkey']['hint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </form>
    <div class="k-fuori-azioni">
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['recoveryPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['recoveryLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
<?php if ($data['signUpPath'] !== null): ?>
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['signUpPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['signUpLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
<?php else: ?>
        <p class="m-0"><?= htmlspecialchars($data['signUpClosed'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php endif; ?>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
