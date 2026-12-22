<?php
declare(strict_types=1);

/**
 * La fila di scelte sopra un elenco: i filtri e la forma della vista.
 *
 * Ogni scelta è un collegamento, perché quello che cambia è l'indirizzo.
 *
 * @var array{name: ?string, id: ?string, page: bool, sort: bool, choices: list<array{label: string, path: string, current: bool, mark?: ?string, markAfter?: bool, note?: ?string}>} $component
 */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$named = $component['name'] !== null;

if ($named && $component['id'] === null) {
    throw new RuntimeException('Fila di scelte con un nome davanti ma senza identificativo.');
}

/* La scelta in vigore: la pagina per un filtro, la scelta accesa per la forma della vista. */
$current = htmlspecialchars($component['page'] ? 'page' : 'true', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$describedBy = $named ? ' aria-describedby="' . htmlspecialchars((string) $component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '';

$mark = static function (array $choice): string {
    $icon = $choice['mark'] ?? null;

    if ($icon === null) {
        return '';
    }

    return '<svg class="wf-filters__mark" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-'
        . htmlspecialchars($icon, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"/></svg>';
};

$hiddenNote = static function (array $choice): string {
    $note = $choice['note'] ?? null;

    if ($note === null) {
        return '';
    }

    return '<span class="sr-only">' . htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
};
?>
<?php if (!$named): ?>
<div class="wf-filters k-seg k-ge-segmenti">
    <ul class="wf-filters__list flex! [gap:2px]!">
<?php foreach ($component['choices'] as $choice): ?>
<?php $after = $choice['markAfter'] ?? false; ?>
        <li class="wf-filters__entry flex! flex-none!"><a class="wf-filters__choice" href="<?= $escape(\Wf\Core\Url::to($choice['path'])) ?>"<?= $choice['current'] ? ' aria-current="' . $current . '"' : '' ?>><?= $after ? '' : $mark($choice) ?><?= $escape($choice['label']) ?><?= $hiddenNote($choice) ?><?= $after ? $mark($choice) : '' ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php else: ?>
<div class="<?= $component['sort'] ? 'wf-filters wf-filters--sort k-ge-controlli' : 'wf-filters k-ge-controlli' ?>">
    <span class="wf-filters__name" id="<?= $escape((string) $component['id']) ?>"><?= $escape((string) $component['name']) ?></span>
    <div>
        <ul class="wf-filters__list flex! flex-wrap!" aria-labelledby="<?= $escape((string) $component['id']) ?>">
<?php foreach ($component['choices'] as $choice): ?>
<?php $after = $choice['markAfter'] ?? false; ?>
            <li class="wf-filters__entry"><a class="k-ge-chip wf-filters__choice" href="<?= $escape(\Wf\Core\Url::to($choice['path'])) ?>"<?= $describedBy ?><?= $choice['current'] ? ' aria-current="' . $current . '"' : '' ?><?= ($choice['mark'] ?? null) === 'check' ? ' data-acceso' : '' ?>><?= $after ? '' : $mark($choice) ?><?= $escape($choice['label']) ?><?= $hiddenNote($choice) ?><?= $after ? $mark($choice) : '' ?></a></li>
<?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>
