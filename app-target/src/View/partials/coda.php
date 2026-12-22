<?php
declare(strict_types=1);

/**
 * La coda della colonna del guscio: il piè di pagina e i collegamenti alle regioni della navigazione.
 *
 * @var array{colophon?: array{label: string, entries: list<array{path: string, label: string}>, operator?: string}} $data
 *
 * @var list<array{id: string, label: string, where: string}>|null $shellRegions
 *
 * @var string|null $shellRegionsLabel
 */
$escapeTail = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$tailPrinted = true;
?>
<div class="k-contenuto k-contenuto-coda">
<?php if (isset($data['colophon'])): $colophon = $data['colophon']; ?>
    <footer class="k-pie">
        <nav class="flex! flex-wrap! [gap:var(--k-s-2)_var(--k-s-4)]!" aria-label="<?= $escapeTail($colophon['label']) ?>">
<?php foreach ($colophon['entries'] as $entry): ?>
            <a href="<?= $escapeTail(\Wf\Core\Url::to($entry['path'])) ?>"><?= $escapeTail($entry['label']) ?></a>
<?php endforeach; ?>
        </nav>
<?php if (($colophon['operator'] ?? '') !== ''): ?>
        <p class="m-0"><?= $escapeTail($colophon['operator']) ?></p>
<?php endif; ?>
    </footer>
<?php endif; ?>
<?php if (($shellRegions ?? []) !== []): ?>
    <nav class="wf-regions [margin-top:var(--k-s-2)]!" aria-label="<?= $escapeTail($shellRegionsLabel ?? '') ?>">
<?php foreach ($shellRegions ?? [] as $region): ?>
        <a class="wf-skip k-collegamento [font-size:var(--k-a-xs)]! [color:var(--k-ink-2)]! <?= $region['where'] === 'wide' ? 'hidden lg:inline' : 'lg:hidden' ?>" href="#<?= $escapeTail($region['id']) ?>"><?= $escapeTail($region['label']) ?></a>
<?php endforeach; ?>
    </nav>
<?php endif; ?>
</div>
