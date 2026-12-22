<?php
declare(strict_types=1);

/**
 * La finestra di dialogo, con il comando che la apre.
 *
 * Il pulsante che conferma non condivide la fila con quello che annulla.
 *
 * @var array{id: string, title: string, text: string, body: string, cancel: string, confirm: ?array{label: string, form: string, danger: bool}, opener: ?array{label: string, danger: bool}} $component
 *
 * @markup body
 */
$confirm = $component['confirm'];
$opener = $component['opener'];
$titleId = $component['id'] . '-title';
$textId = $component['id'] . '-text';
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php if ($opener !== null): ?>
<button class="<?= $opener['danger'] ? 'k-b k-b-distruttivo' : 'k-b k-b-secondario' ?>" type="button" aria-haspopup="dialog" commandfor="<?= $out($component['id']) ?>" command="show-modal" data-wf-opens="<?= $out($component['id']) ?>"><?= $out($opener['label']) ?></button>
<?php endif; ?>
<dialog class="k-finestra" id="<?= $out($component['id']) ?>" aria-labelledby="<?= $out($titleId) ?>" aria-describedby="<?= $out($textId) ?>" closedby="any">
    <div class="k-finestra-corpo">
        <div>
            <h2 class="m-0 [font-size:var(--k-a-title)]! [font-weight:var(--k-w-strong)]! [letter-spacing:-0.02em]!" id="<?= $out($titleId) ?>"><?= $out($component['title']) ?></h2>
            <p class="k-scheda-riga" id="<?= $out($textId) ?>"><?= $out($component['text']) ?></p>
        </div>
<?= $component['body'] ?>
        <div class="k-ip-dialogo-azioni">
            <form class="contents" method="dialog"><button class="k-b k-b-quieto" type="submit"><?= $out($component['cancel']) ?></button></form>
<?php if ($confirm !== null && !$confirm['danger']): ?>
            <button class="k-b k-b-principale" type="submit" form="<?= $out($confirm['form']) ?>"><?= $out($confirm['label']) ?></button>
<?php endif; ?>
        </div>
<?php if ($confirm !== null && $confirm['danger']): ?>
        <div class="k-ip-dialogo-azioni">
            <button class="k-b k-b-pericolo" type="submit" form="<?= $out($confirm['form']) ?>"><?= $out($confirm['label']) ?></button>
        </div>
<?php endif; ?>
    </div>
</dialog>
