<?php
declare(strict_types=1);

/**
 * Il proprio conto e il modulo che cambia la password.
 *
 * Si chiede la password corrente, e la nuova una volta sola. Sopra il modulo si dice che le altre sessioni
 * verranno chiuse.
 *
 * @var array{view: string, currentInvalid?: bool, username?: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, currentLabel: string, password: array, keysChoice: string, submitLabel: string, submittingLabel: string, backLabel: string, backPath: string, factorLabel: string, factorPath: string, keysLabel: string, keysPath: string, sessionsLabel: string, sessionsPath: string, activityLabel: string, activityPath: string, settingsLabel: string, settingsPath: string, actionPath: string, notice: ?string, token: string, tokenField: string, currentField: string, passwordMax: int} $data
 *
 * @markup notice, keysChoice
 */
$notice = $data['notice'];

/* Il campo della password nuova porta lo script che spunta le regole. */
$scripts = ['password'];
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel k-contenuto" id="content">
    <div class="k-ge-pagina k-ip-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($data['intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </header>
<?= $notice ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2></div></div>
        <form class="wf-form k-ge-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($data['actionPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-form>
            <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php /* Il nome del conto per il gestore di password: nascosto, senza nome e senza fuoco. */ ?>
<?php if (($data['username'] ?? '') !== ''): ?>
            <input type="email" autocomplete="username" value="<?= htmlspecialchars($data['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" hidden readonly>
<?php endif; ?>
            <div class="wf-field k-lab">
                <label class="wf-field__label" for="profile-current"><?= htmlspecialchars($data['currentLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
                <span class="k-in"<?= ($data['currentInvalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="profile-current" type="password" name="<?= htmlspecialchars($data['currentField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="current-password" enterkeyhint="next" maxlength="<?= (int) $data['passwordMax'] ?>" required autofocus<?php if ($data['currentInvalid'] ?? false): ?> aria-invalid="true" aria-describedby="profile-notice"<?php endif; ?>></span>
            </div>
<?php require __DIR__ . '/partials/password.php'; ?>
<?= $data['keysChoice'] ?>
            <button class="k-b k-b-principale" type="submit" data-wf-busy="<?= htmlspecialchars($data['submittingLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
        </form>
        <ul class="wf-sections__more k-ip-links">
                <li><a class="k-ip-link-riga" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['factorPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><span><?= htmlspecialchars($data['factorLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                <li><a class="k-ip-link-riga" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['keysPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><span><?= htmlspecialchars($data['keysLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                <li><a class="k-ip-link-riga" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['sessionsPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><span><?= htmlspecialchars($data['sessionsLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                <li><a class="k-ip-link-riga" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['activityPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><span><?= htmlspecialchars($data['activityLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
                <li><a class="k-ip-link-riga" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['settingsPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><span><?= htmlspecialchars($data['settingsLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg></a></li>
        </ul>
    </section>
    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= htmlspecialchars(\Wf\Core\Url::to($data['backPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
