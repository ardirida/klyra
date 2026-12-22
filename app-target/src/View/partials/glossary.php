<?php
declare(strict_types=1);

/**
 * La spiegazione di una parola difficile, accanto alla parola, senza script.
 *
 * @var array{term: string, definition: string, label: string, id?: string} $component
 */
$id = $component['id'] ?? 'gloss-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($component['term']));
?>
<div class="wf-gloss k-ge-gloss">
    <span class="k-ancora"><button class="wf-gloss__mark k-collegamento" type="button" popovertarget="<?= htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-controls="<?= htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button><span class="k-comparsa" id="<?= htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" popover="auto" data-k-lato="sinistra"><span class="wf-gloss__text k-comparsa-testo block"><strong class="wf-gloss__term"><?= htmlspecialchars($component['term'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong> <?= htmlspecialchars($component['definition'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></span></span>
</div>
