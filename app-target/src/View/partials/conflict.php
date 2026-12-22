<?php
declare(strict_types=1);

/**
 * Il conflitto di scrittura, letto campo per campo e risolto sul posto.
 *
 * Senza script il server applica comunque la scelta.
 *
 * @markup theirsMarkup, mineMarkup
 *
 * @var array{id: string, arrival: bool, title: string, lead: string, fields: list<array{name: string, id: string, label: string, field: string, mine: string, theirs: string, written: string, current: string}>, theirsValue: string, mineValue: string, theirsLabel: string, mineLabel: string, note: string, reopen: array{label: string, path: string}} $component
 */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="wf-conflict k-ge-messaggio" data-tono="sapere" id="<?= $escape($component['id']) ?>" role="alert" tabindex="-1"<?= $component['arrival'] ? ' data-wf-summary' : '' ?>>
    <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg>
    <div class="flex! flex-col! [gap:var(--k-s-3)]! [min-width:0]!">
        <p class="wf-conflict__title m-0"><strong><?= $escape($component['title']) ?></strong></p>
        <p class="wf-conflict__lead m-0"><?= $escape($component['lead']) ?></p>
<?php foreach ($component['fields'] as $field): ?>
<?php $theirsMarkup = \Wf\View\Formatter::amounts($escape($field['theirs'])); $mineMarkup = \Wf\View\Formatter::amounts($escape($field['mine'])); ?>
        <fieldset class="wf-choice wf-conflict__field">
            <legend class="wf-choice__legend"><?= $escape($field['label']) ?></legend>
            <label class="wf-conflict__option" for="<?= $escape($field['id']) ?>-theirs"><input id="<?= $escape($field['id']) ?>-theirs" type="radio" name="<?= $escape($field['name']) ?>" value="<?= $escape($component['theirsValue']) ?>" data-wf-take="<?= $escape($field['field']) ?>" data-wf-value="<?= $escape($field['current']) ?>"> <span><span class="wf-conflict__which"><?= $escape($component['theirsLabel']) ?></span> <span class="wf-conflict__value"><?= $theirsMarkup ?></span></span></label>
            <label class="wf-conflict__option" for="<?= $escape($field['id']) ?>-mine"><input id="<?= $escape($field['id']) ?>-mine" type="radio" name="<?= $escape($field['name']) ?>" value="<?= $escape($component['mineValue']) ?>" checked data-wf-take="<?= $escape($field['field']) ?>" data-wf-value="<?= $escape($field['written']) ?>"> <span><span class="wf-conflict__which"><?= $escape($component['mineLabel']) ?></span> <span class="wf-conflict__value"><?= $mineMarkup ?></span></span></label>
        </fieldset>
<?php endforeach; ?>
        <p class="wf-conflict__note m-0"><?= $escape($component['note']) ?> <a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($component['reopen']['path'])) ?>"><?= $escape($component['reopen']['label']) ?></a></p>
    </div>
</div>
