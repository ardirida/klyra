<?php
declare(strict_types=1);

/**
 * La pagina che apre un collegamento arrivato per posta, con il pulsante che conferma il gesto.
 *
 * Aprirla non fa niente, perché i programmi di posta caricano gli indirizzi in anticipo. Se il collegamento non
 * vale più, il modulo non c'è.
 *
 * @markup fields
 *
 * @var array{view: string, title: string, name: string, share: ?array, intro: string, submitLabel: string, actionPath: string, backLabel: string, backPath: string, failure: ?string, fields?: string, token: string, tokenField: string} $data
 */
$failure = $data['failure'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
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
<?php if ($failure === null): ?>
    <div class="k-fuori-intro"><p><?= $out($data['intro']) ?></p></div>
    <form class="wf-form k-fuori-form" method="post" action="<?= $out(\Wf\Core\Url::to($data['actionPath'])) ?>">
        <input type="hidden" name="<?= $out($data['tokenField']) ?>" value="<?= $out($data['token']) ?>">
        <?= $data['fields'] ?? '' ?>
        <button class="k-b k-b-principale k-fuori-pieno" type="submit"><?= $out($data['submitLabel']) ?></button>
    </form>
<?php else: ?>
    <div class="k-fuori-avviso" data-tipo="errore" role="alert">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
        <p><?= $out($failure) ?></p>
    </div>
<?php endif; ?>
    <div class="k-fuori-azioni">
        <a href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/foot.php'; ?>
