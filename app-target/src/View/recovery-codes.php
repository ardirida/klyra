<?php
declare(strict_types=1);

/**
 * I dieci codici di rientro, mostrati una volta sola, con l'avvertenza sopra. Nessun pulsante per copiarli:
 * il browser lo sa già fare.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, warning: string, codes: list<string>, backLabel: string, backPath: string} $data
 */
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel k-contenuto" id="content">
    <div class="k-ge-pagina k-ge-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($data['intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </header>
    <div class="k-fuori-avviso" data-tipo="errore" role="alert">
        <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-warning"/></svg>
        <p><?= htmlspecialchars($data['warning'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </div>
    <ul class="wf-codes k-ip-recovery">
<?php foreach ($data['codes'] as $code): ?>
        <li class="wf-codes__item"><code><?= htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></code></li>
<?php endforeach; ?>
    </ul>
    <p class="m-0"><a href="<?= htmlspecialchars(\Wf\Core\Url::to($data['backPath']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($data['backLabel'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
