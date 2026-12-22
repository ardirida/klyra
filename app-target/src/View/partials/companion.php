<?php
declare(strict_types=1);

/**
 * L'elenco accanto alla scheda, sugli schermi larghi.
 *
 * @var array{id: string, title: string, items: list<array{name: string, value: ?string, path: string, current: bool, continuity: ?string}>, rest: ?array{label: string, path: string}, empty: string} $component
 */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = $component['id'];
?>
<nav class="wf-companion k-ge-indice" aria-labelledby="<?= $escape($id) ?>-title">
    <span class="wf-companion__title k-label" id="<?= $escape($id) ?>-title"><?= $escape($component['title']) ?></span>
<?php if ($component['items'] === []): ?>
    <p class="wf-companion__empty k-aiuto m-0"><?= $escape($component['empty']) ?></p>
<?php else: ?>
    <ul class="wf-companion__list flex! flex-col! [gap:var(--k-s-1)]!">
<?php foreach ($component['items'] as $item): ?>
        <li class="wf-companion__item">
            <a class="wf-companion__link" href="<?= $escape(\Wf\Core\Url::to($item['path'])) ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?><?= $item['continuity'] === null ? '' : ' data-wf-continuity="' . $escape($item['continuity']) . '"' ?>>
                <span class="wf-companion__name k-ge-identita"><?= $escape($item['name']) ?></span>
<?php if ($item['value'] !== null): ?>
                <span class="wf-companion__value k-num"><?= $escape($item['value']) ?></span>
<?php endif; ?>
            </a>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($component['rest'] !== null): ?>
    <p class="wf-companion__rest m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($component['rest']['path'])) ?>"><?= $escape($component['rest']['label']) ?></a></p>
<?php endif; ?>
</nav>
