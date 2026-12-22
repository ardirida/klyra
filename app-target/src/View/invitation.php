<?php
declare(strict_types=1);

/**
 * Il modulo con cui si accetta un invito.
 *
 * Come la registrazione, senza il campo dell'indirizzo, che compare in chiaro sopra il modulo insieme allo
 * spazio e al ruolo. Il campo esca è nascosto alla vista, alla tastiera e al lettore di schermo.
 *
 * @var array{view: string, calm?: bool, title: string, name: string, share: ?array, intro: string, address: string, username?: string, notice: ?string, formId: string, action: string, decoyId: string, decoyLabel: string, nameLabel: string, nameHint: string, password: array, consentLabel: string, submit: string, nameField: string, nameMax: string, nameValue: string, agreed: bool, consentField: string, consentValue: string, linkField: string, link: string, decoyField: string, stampField: string, stamp: string, tokenField: string, csrf: string, noticePath: string, noticeLabel: string} $data
 * @markup addressMarkup
 */
$notice = $data['notice'];
$id = $data['formId'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$describe = static fn (string $hintId): string => $notice === null ? $hintId : $hintId . ' ' . $id . '-notice';

$username = $data['username'] ?? '';
$addressMarkup = $username === ''
    ? $out($data['address'])
    : str_replace($out($username), '<strong>' . $out($username) . '</strong>', $out($data['address']));

/* Il campo della password porta lo script che spunta le regole: è l'unico della pagina. */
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
    <h1 class="wf-panel__title k-display"><?= $out($data['title']) ?></h1>
    <div class="k-fuori-intro"><p><?= $out($data['intro']) ?></p><p><?= $addressMarkup ?></p></div>
<?php if ($notice !== null): ?>
    <div class="k-fuori-avviso" data-tipo="<?= ($data['calm'] ?? false) ? 'notizia' : 'errore' ?>" id="<?= $out($id) ?>-notice" role="<?= ($data['calm'] ?? false) ? 'status' : 'alert' ?>">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= ($data['calm'] ?? false) ? 'info' : 'warning' ?>"/></svg>
        <p><?= $out($notice) ?></p>
    </div>
<?php endif; ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['action'])) ?>">
        <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['csrf']) ?>">
        <input type="hidden" name="<?= $out($data['linkField']) ?>" value="<?= $out($data['link']) ?>">
<?php /* Il nome del conto per il gestore di password: nascosto, senza nome e senza fuoco. */ ?>
<?php if (($data['username'] ?? '') !== ''): ?>
        <input type="email" autocomplete="username" value="<?= $out($data['username']) ?>" hidden readonly>
<?php endif; ?>
<?php require __DIR__ . '/partials/decoy.php'; ?>
        <div class="wf-field k-lab">
            <label class="wf-field__label" for="<?= $out($id) ?>-name"><?= $out($data['nameLabel']) ?></label>
            <span class="k-in"><input class="wf-field__input" id="<?= $out($id) ?>-name" type="text" name="<?= $out($data['nameField']) ?>" value="<?= $out($data['nameValue']) ?>" autocomplete="name" enterkeyhint="next" maxlength="<?= (int) $data['nameMax'] ?>" required autofocus aria-describedby="<?= $out($describe($id . '-name-hint')) ?>"></span>
            <span class="wf-field__hint k-aiuto" id="<?= $out($id) ?>-name-hint"><?= $out($data['nameHint']) ?></span>
        </div>
<?php $passwordOutside = true; ?>
<?php require __DIR__ . '/partials/password.php'; ?>
        <label class="wf-field__choice-label k-fuori-check" for="<?= $out($id) ?>-consent"><input class="wf-field__check" id="<?= $out($id) ?>-consent" type="checkbox" name="<?= $out($data['consentField']) ?>" value="<?= $out($data['consentValue']) ?>"<?= $data['agreed'] ? ' checked' : '' ?> required> <span><?= $out($data['consentLabel']) ?> <a href="<?= $out(\Wf\Core\Url::to($data['noticePath'])) ?>"><?= $out($data['noticeLabel']) ?></a></span></label>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= $out($data['submit']) ?></button>
    </form>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
