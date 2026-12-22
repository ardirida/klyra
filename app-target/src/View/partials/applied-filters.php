<?php
declare(strict_types=1);

/**
 * I filtri in vigore su un elenco, ciascuno con il comando che lo toglie.
 *
 * @var array{name: string, id: string, items: list<array{label: string, path: string}>, remove: string, clear: array{label: string, path: string}} $component
 */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php if ($component['items'] !== []): ?>
<div class="wf-applied k-ge-controlli">
    <span class="wf-applied__name" id="<?= $escape($component['id']) ?>"><?= $escape($component['name']) ?></span>
    <div>
        <ul class="wf-applied__list flex! flex-wrap!" aria-labelledby="<?= $escape($component['id']) ?>">
<?php foreach ($component['items'] as $item): ?>
            <li class="wf-applied__entry"><a class="k-ge-chip wf-applied__item" href="<?= $escape(\Wf\Core\Url::to($item['path'])) ?>" aria-describedby="<?= $escape($component['id']) ?>"><?= $escape($item['label']) ?><span class="sr-only"><?= $escape($component['remove']) ?></span><svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-close"/></svg></a></li>
<?php endforeach; ?>
        </ul>
        <a class="k-collegamento wf-applied__clear self-center!" href="<?= $escape(\Wf\Core\Url::to($component['clear']['path'])) ?>"><?= $escape($component['clear']['label']) ?></a>
    </div>
</div>
<?php endif; ?>
