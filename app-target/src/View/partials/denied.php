<?php
declare(strict_types=1);

/**
 * Il comando che il ruolo di chi guarda non porta: il suo nome, di chi è e come chiederlo.
 *
 * @var array{label: string, level: int, text: string, ask: ?array{label: string, path: string}} $component
 */
$level = $component['level'] === 3 ? 'h3' : 'h2';
?>
<section class="wf-denied k-ge-premessa flex! flex-col! items-start! [gap:var(--k-s-2)]!">
    <<?= $level ?> class="wf-denied__title k-scheda-titolo"><?= htmlspecialchars($component['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></<?= $level ?>>
    <p class="wf-denied__text m-0"><?= htmlspecialchars($component['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php if ($component['ask'] !== null): ?>
    <p class="wf-denied__ask m-0"><a class="k-b k-b-principale" href="<?= htmlspecialchars(\Wf\Core\Url::to($component['ask']['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['ask']['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></p>
<?php endif; ?>
</section>
