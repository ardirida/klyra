<?php
declare(strict_types=1);

use Wf\View\Asset;

/**
 * La chiusura del documento: il foglio di stile intero, il piè di pagina e gli script.
 *
 * Il foglio intero arriva in fondo, così il primo dipinto non aspetta file esterni.
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php if (!isset($tailPrinted) && isset($data['colophon'])): $colophon = $data['colophon']; ?>
<?php require __DIR__ . '/colophon.php'; ?>
<?php endif; ?>
<?php if (!isset($tailPrinted) && ($shellRegions ?? []) !== []): ?>
<nav class="wf-regions" aria-label="<?= $escape($shellRegionsLabel ?? '') ?>">
<?php foreach ($shellRegions as $region): ?>
    <a class="wf-skip wf-skip--back wf-skip--<?= $escape($region['where']) ?>" href="#<?= $escape($region['id']) ?>"><?= $escape($region['label']) ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<link rel="stylesheet" href="<?= $escape(Asset::url(Asset::SHEET)) ?>">
<?php /* Il foglio per la stampa vale per ogni pagina. */ ?>
<?php foreach (array_values(array_unique(array_merge(['print'], $sheets ?? []))) as $sheet): $media = Asset::sheetMedia($sheet); ?>
<link rel="stylesheet" href="<?= $escape(Asset::routeSheet($sheet)) ?>"<?= $media === null ? '' : ' media="' . $escape($media) . '"' ?>>
<?php endforeach; ?>
<?php foreach ($scripts ?? [] as $script): ?>
<script type="module" src="<?= $escape(Asset::routeScript($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
