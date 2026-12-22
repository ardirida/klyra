<?php
declare(strict_types=1);

/**
 * L'avvio guidato: la fila dei tre passi con il loro stato, il passo aperto con il suo modulo e la scheda
 * degli esempi. Ogni passo è un collegamento, così si può saltare.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notice: ?string, steps: list<array{number: string, label: string, state: string, stateLabel: string, path: string, current: bool}>, cards: list<string>} $data
 *
 * @markup notice, samples
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda degli esempi è una strada a parte: il suo pulsante prende la forma secondaria. */
$samples = static fn (string $card): string => str_contains($card, 'id="start-samples"')
    ? str_replace('class="k-b k-b-principale"', 'class="k-b k-b-secondario k-fuori-pieno"', $card)
    : $card;
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel wf-panel--wide k-contenuto" id="content">
    <div class="k-ge-pagina k-avvio">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= $escape($data['title']) ?></h1>
        <p><?= $escape($data['intro']) ?></p>
    </header>
<?php if ($data['notice'] !== null): ?>
<?= $data['notice'] ?>
<?php endif; ?>
    <ol class="wf-steps k-avvio-passi">
<?php foreach ($data['steps'] as $step): ?>
        <li class="wf-steps__item" data-wf-step="<?= $escape($step['state']) ?>">
            <a class="wf-steps__link" href="<?= $escape(\Wf\Core\Url::to($step['path'])) ?>"<?= $step['current'] ? ' aria-current="step"' : '' ?>>
                <b class="wf-steps__number" aria-hidden="true"><?= $escape($step['number']) ?></b>
                <span class="wf-steps__label"><?= $escape($step['label']) ?> <small class="wf-steps__state"><?= $escape($step['stateLabel']) ?></small></span>
            </a>
        </li>
<?php endforeach; ?>
    </ol>
<?php foreach ($data['cards'] as $card): ?>
<?= $samples($card) ?>
<?php endforeach; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
