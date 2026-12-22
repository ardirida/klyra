<?php
declare(strict_types=1);

/**
 * Il modulo di registrazione.
 *
 * Le regole stanno sotto ogni campo, prima dell'invio. Il rifiuto risponde 422 con la stessa pagina e i valori,
 * tranne la password. Campo esca nascosto e marcatore temporale firmato contro gli invii automatici.
 *
 * @var array{view: string, title: string, name: string, share: ?array, intro: string, nameLabel: string, nameHint: string, emailLabel: string, emailHint: string, password: array, challengeField: string, solutionField: string, challenge: string, decoyId: string, decoyLabel: string, consentLabel: string, noticeLabel: string, noticePath: string, submitLabel: string, signInLabel: string, signInPath: string, signUpPath: string, notice: ?string, countdown: ?array<string, string>, token: string, tokenField: string, nameField: string, emailField: string, consentField: string, consentValue: string, decoyField: string, stampField: string, stamp: string, nameMax: int, emailMax: int, values: array{name: string, email: string, emailAgain: string, consent: bool, age: bool}} $data
 */
/* Gli script della prova di lavoro e delle regole della password, solo dove servono. */
$scripts = ['proof', 'password'];

$notice = $data['notice'];

$describe = static fn (string $hintId): string => $notice === null ? $hintId : $hintId . ' signup-notice';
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
    <div class="k-fuori-avviso" data-tipo="errore" id="signup-notice" role="alert">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
        <p<?php foreach ($data['countdown'] ?? [] as $attribute => $value): ?> <?= htmlspecialchars($attribute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?php if ($data['countdown'] === null): ?><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?php else: ?><span aria-hidden="true"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><span class="sr-only"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><?php endif; ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['signUpPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php require __DIR__ . '/partials/decoy.php'; ?>
<?php require __DIR__ . '/partials/proof.php'; ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="signup-name"><?= htmlspecialchars($data['nameLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><input class="wf-field__input" id="signup-name" type="text" name="<?= htmlspecialchars($data['nameField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['values']['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="name" enterkeyhint="next" maxlength="<?= (int) $data['nameMax'] ?>" required autofocus aria-describedby="<?= htmlspecialchars($describe('signup-name-hint'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></span>
            <span class="wf-field__hint k-aiuto" id="signup-name-hint"><?= htmlspecialchars($data['nameHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="signup-email"><?= htmlspecialchars($data['emailLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><input class="wf-field__input" id="signup-email" type="email" name="<?= htmlspecialchars($data['emailField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['values']['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="username" inputmode="email" enterkeyhint="next" autocapitalize="off" spellcheck="false" maxlength="<?= (int) $data['emailMax'] ?>" required<?= ($data['emailInvalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= htmlspecialchars($describe('signup-email-hint'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></span>
            <span class="wf-field__hint k-aiuto" id="signup-email-hint"><?= htmlspecialchars($data['emailHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="signup-email-again"><?= htmlspecialchars($data['emailAgainLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
            <span class="k-in"><input class="wf-field__input" id="signup-email-again" type="email" name="<?= htmlspecialchars($data['emailAgainField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['values']['emailAgain'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="off" inputmode="email" enterkeyhint="next" autocapitalize="off" spellcheck="false" maxlength="<?= (int) $data['emailMax'] ?>" required aria-describedby="<?= htmlspecialchars($describe('signup-email-again-hint'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></span>
            <span class="wf-field__hint k-aiuto" id="signup-email-again-hint"><?= htmlspecialchars($data['emailAgainHint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>
<?php $passwordOutside = true; ?>
<?php require __DIR__ . '/partials/password.php'; ?>
        <label class="wf-field__choice-label k-fuori-check" for="signup-consent"><input class="wf-field__check" id="signup-consent" type="checkbox" name="<?= htmlspecialchars($data['consentField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['consentValue'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $data['values']['consent'] ? ' checked' : '' ?> required> <span><?= htmlspecialchars($data['consentLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['noticePath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['noticeLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></span></label>
        <label class="wf-field__choice-label k-fuori-check" for="signup-age"><input class="wf-field__check" id="signup-age" type="checkbox" name="<?= htmlspecialchars($data['ageField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['ageValue'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $data['values']['age'] ? ' checked' : '' ?> required> <span><?= htmlspecialchars($data['ageLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></label>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
    <div class="k-fuori-azioni">
        <a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['signInPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['signInLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
