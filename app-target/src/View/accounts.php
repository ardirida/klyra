<?php
declare(strict_types=1);

/**
 * L'elenco dei conti: il patrimonio, il limite, l'elenco e in fondo il modulo per aprirne uno.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notices: list<string>, wealth: string, others: ?string, quotaText: string, filters: string, views: string, shape: string, list: string, more: ?array{label: string, path: string}, balances: ?string, form: ?string, advice: string} $data
 *
 * @markup notice, others, filters, views, shape, list, balances, form, mother, advice
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda del patrimonio è la madre della pagina. */
$mother = str_replace('class="k-scheda k-ge-scheda"', 'class="k-scheda k-ge-scheda k-ge-madre"', $data['wealth']);
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel wf-panel--wide k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= $escape($data['title']) ?></h1>
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p><?= $escape($data['intro']) ?></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
<?= $mother ?>
<?php if ($data['others'] !== null): ?>
<?= $data['others'] ?>
<?php endif; ?>
    <p class="k-ge-limite m-0"><?= $escape($data['quotaText']) ?></p>
<?= $data['filters'] ?>
    <div class="k-ge-pannello-controlli">
<?= $data['views'] ?>
<?= $data['shape'] ?>
    </div>
<?= $data['list'] ?>
<?php if ($data['more'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['more']['path'])) ?>"><?= $escape($data['more']['label']) ?></a></p>
<?php endif; ?>
<?php if ($data['balances'] !== null): ?>
<?php $balances = $data['balances']; ?>
<?= $balances ?>
<?php endif; ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
<?php endif; ?>
<?= $data['advice'] ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
