<?php
declare(strict_types=1);

/**
 * La libreria dei componenti, nel guscio delle schermate vere. Un campione può stare in due larghezze; in
 * testa le condizioni della vista.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, classes: list<string>, conditions: array{note: string, rows: list<string>}, sections: list<array{name: string, title: string, note: string, samples: list<array{label: string, markup: string, widths?: bool}>}>} $data
 *
 * @markup markup, row
 */

$conditionsTitle = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT)['library.conditions.title'] ?? '';
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="<?= htmlspecialchars(implode(' ', array_merge(['k-contenuto', 'wf-gallery'], $data['classes'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= htmlspecialchars($data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($data['intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </header>
    <section class="k-scheda k-ge-scheda wf-gallery__conditions">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="library-conditions-title"><?= htmlspecialchars($conditionsTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2></div></div>
        <div class="k-ge-pannello-controlli">
<?php foreach ($data['conditions']['rows'] as $row): ?>
<?= $row ?>
<?php endforeach; ?>
        </div>
        <p class="wf-gallery__note k-scheda-nota"><?= htmlspecialchars($data['conditions']['note'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </section>
<?php foreach ($data['sections'] as $section): ?>
    <section class="k-scheda k-ge-scheda wf-gallery__section" id="<?= htmlspecialchars('component-' . $section['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="<?= htmlspecialchars('component-' . $section['name'] . '-title', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($section['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2><p class="k-scheda-riga"><?= htmlspecialchars($section['note'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></div></div>
<?php foreach ($section['samples'] as $sample): ?>
        <div class="k-ip-campione">
        <h3 class="wf-gallery__state k-label"><?= htmlspecialchars($sample['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
        <div class="wf-gallery__stage">
<?php if ($sample['widths'] ?? false): ?>
        <div class="wf-gallery__widths">
            <div class="wf-gallery__sample"><?= $sample['markup'] ?></div>
            <div class="wf-gallery__sample"><?= $sample['markup'] ?></div>
        </div>
<?php else: ?>
        <div class="wf-gallery__sample">
<?= $sample['markup'] ?>
        </div>
<?php endif; ?>
        </div>
        </div>
<?php endforeach; ?>
    </section>
<?php endforeach; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
