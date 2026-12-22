<?php
declare(strict_types=1);

/**
 * La schermata di installazione, una sola per i quattro stati.
 *
 * Le verifiche stanno sopra il modulo, che compare solo dove ha senso inviarlo. Niente letture dal database,
 * che potrebbe non esistere ancora, e niente piè di pagina.
 *
 * @var array{view: string, share: null, stage: string, name: string, title: string, text: string, notice: ?string, checks: ?array, groups: ?list<array{title: string, fields: list<array<string, mixed>>}>, submitLabel: string, tokenField: string, token: string, configFile: ?string, configFileLabel: string} $data
 */
$notice = $data['notice'];
$checks = $data['checks'];
$groups = $data['groups'];
$configFile = $data['configFile'];
?>
<?php
$script = false;
require __DIR__ . '/partials/document.php';
?>
<body class="wf-body wf-body--centred k-fondo k-fuori" data-direzione="lastra">
<?php require __DIR__ . '/partials/icons.php'; ?>
<main class="wf-panel wf-panel--wide k-fuori-colonna k-fuori-larga">
    <div class="k-card k-fuori-carta k-install">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/partials/logo.php'; ?>
    </p>
    <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <div class="k-fuori-intro"><p><?= htmlspecialchars($data['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div>
<?php if ($notice !== null): ?>
    <div class="k-fuori-avviso" data-tipo="errore" id="setup-notice" role="alert" tabindex="-1" autofocus>
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
        <p><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </div>
<?php endif; ?>
<?php if ($configFile !== null): ?>
    <p><?= htmlspecialchars($data['configFileLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <code class="wf-code"><?= htmlspecialchars($configFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></code>
<?php endif; ?>
<?php if ($checks !== null): ?>
<?php $component = $checks; require __DIR__ . '/partials/table.php'; ?>
<?php endif; ?>
<?php if ($groups !== null): ?>
    <form class="wf-form k-fuori-form" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to('/install.php'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="<?= htmlspecialchars($data['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($data['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php foreach ($groups as $group): ?>
        <h2 class="wf-panel__heading k-scheda-titolo"><?= htmlspecialchars($group['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
<?php foreach ($group['fields'] as $field): ?>
<?php $component = $field; require __DIR__ . '/partials/field.php'; ?>
<?php endforeach; ?>
<?php endforeach; ?>
        <button class="k-b k-b-principale" type="submit"><?= htmlspecialchars($data['submitLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
