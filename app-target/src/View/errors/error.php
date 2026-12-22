<?php
declare(strict_types=1);

/**
 * La pagina di errore, una sola per tutti i codici: che cosa è successo, che cosa fare e quale codice riportare.
 *
 * Niente menu, perché si serve anche prima di sapere chi chiede o con la configurazione guasta.
 *
 * @var array{view: string, status: int, title: string, text: string, name: string, share: null, reference: ?string, referenceLabel: string, referenceText: string, actionPath: ?string, actionLabel: ?string} $data
 */
$reference = $data['reference'];
$actionLabel = $data['actionLabel'];
?>
<?php
$script = false;
require __DIR__ . '/../partials/document.php';
?>
<body class="wf-body wf-body--centred k-fondo k-fuori" data-direzione="lastra">
<main class="wf-panel k-fuori-colonna">
    <div class="k-card k-fuori-carta k-fuori-errore">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/../partials/logo.php'; ?>
    </p>
    <p class="wf-error__code k-fuori-codice"><?= htmlspecialchars((string) $data['status'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <div class="k-fuori-intro"><p><?= htmlspecialchars($data['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div>
<?php if ($actionLabel !== null): ?>
    <a class="wf-panel__action k-b k-b-principale k-fuori-pieno" href="<?= htmlspecialchars(\Wf\Core\Url::to((string) $data['actionPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($actionLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
<?php endif; ?>
<?php if ($reference !== null): ?>
    <div class="wf-error__reference k-fuori-guasto">
        <span class="wf-error__reference-label"><?= htmlspecialchars($data['referenceLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        <code class="wf-error__reference-code"><?= htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></code>
        <p class="wf-error__reference-text"><?= htmlspecialchars($data['referenceText'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </div>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../partials/foot.php'; ?>
