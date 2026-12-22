<?php
declare(strict_types=1);

/**
 * Il piè di pagina, per le schermate che ne ricevono le voci.
 *
 * @var array{label: string, entries: list<array{path: string, label: string}>} $colophon
 */
$escapeColophon = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<footer class="wf-colophon k-fuori-piede">
    <nav class="wf-colophon__nav" aria-label="<?= $escapeColophon($colophon['label']) ?>">
        <span aria-hidden="true"><?= $escapeColophon($colophon['label']) ?></span>
<?php foreach ($colophon['entries'] as $entry): ?>
        <a class="wf-colophon__link" href="<?= $escapeColophon(\Wf\Core\Url::to($entry['path'])) ?>"><?= $escapeColophon($entry['label']) ?></a>
<?php endforeach; ?>
    </nav>
<?php if (($colophon['operator'] ?? '') !== ''): ?>
    <p class="wf-colophon__operator"><?= $escapeColophon($colophon['operator']) ?></p>
<?php endif; ?>
</footer>
