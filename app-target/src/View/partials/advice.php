<?php
declare(strict_types=1);

/**
 * Un consiglio per risparmiare: la lampadina, il titolo, il testo e la strada verso gli altri della stessa area.
 *
 * Sta fuori dai moduli e ha una superficie sua, perché non spiega come si riempie un campo.
 *
 * @var array{id: string, eyebrow: string, title: string, text: string, more: array{label: string, path: string}} $component
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<aside class="k-scheda k-ge-scheda k-consiglio" aria-labelledby="<?= $out($component['id']) ?>">
    <div class="k-scheda-testa">
        <div class="[min-width:0]!">
            <p class="k-consiglio-testa"><svg width="18" height="18" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-advice"/></svg><span><?= $out($component['eyebrow']) ?></span></p>
            <h2 class="k-scheda-titolo" id="<?= $out($component['id']) ?>"><?= $out($component['title']) ?></h2>
        </div>
    </div>
    <p class="k-consiglio-testo"><?= $out($component['text']) ?></p>
    <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($component['more']['path'])) ?>"><?= $out($component['more']['label']) ?></a></p>
</aside>
