<?php
declare(strict_types=1);

/**
 * L'impalcatura che tiene il posto del contenuto mentre arriva, con le stesse misure.
 *
 * @var array{text: string, rows: int, wide: bool} $component
 */
$rows = max(1, min(\Wf\View\Component::SKELETON_MAX_ROWS, $component['rows']));
?>
<div class="<?= $component['wide'] ? 'wf-skeleton wf-skeleton--wide' : 'wf-skeleton' ?>" role="status">
    <span class="sr-only"><?= htmlspecialchars($component['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
    <span class="wf-skeleton__bars" aria-hidden="true">
<?php for ($bar = 0; $bar < $rows; $bar++): ?>
        <span class="wf-skeleton__bar"></span>
<?php endfor; ?>
    </span>
</div>
