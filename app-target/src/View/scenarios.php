<?php
declare(strict_types=1);

/**
 * L'elenco degli scenari: prima quello che resta ogni mese, poi il limite, il confronto, l'elenco e il
 * modulo.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notices: list<string>, baseText: string, quotaText: string, compareLabel: string, comparePath: string, list: string, more: ?array{label: string, path: string}, form: ?string} $data
 *
 * @markup notice, list, form, premise
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
/* La scheda che apre la pagina è la madre. */
$mother = static fn (string $card): string => str_replace('class="k-scheda k-ge-scheda"', 'class="k-scheda k-ge-scheda k-ge-madre"', $card);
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
<?php $premise = \Wf\View\Formatter::numerals($escape($data['baseText'])); ?>
    <p class="k-ge-premessa"><?= $premise ?></p>
    <p class="k-ge-limite m-0"><?= $escape($data['quotaText']) ?></p>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['comparePath'])) ?>"><?= $escape($data['compareLabel']) ?></a></p>
<?php $list = $mother($data['list']); ?>
<?= $list ?>
<?php if ($data['more'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['more']['path'])) ?>"><?= $escape($data['more']['label']) ?></a></p>
<?php endif; ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
<?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
