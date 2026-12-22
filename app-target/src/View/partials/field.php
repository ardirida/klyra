<?php
declare(strict_types=1);

use Wf\Domain\CalendarDate;
use Wf\View\Component;

/**
 * Il campo di un modulo: etichetta, comando, regola ed errore.
 *
 * @var array{id: string, name: string, label: string, type: string, value: string, hint: ?string, error: ?string, required: bool, disabled: bool, autocomplete: ?string, inputmode: ?string, enterkeyhint?: ?string, verbatim?: bool, maxlength: ?int, optional?: ?string, checked?: bool, money?: bool, when?: ?array{field: string, values: list<string>}, options: list<array{value: string, label: string}>, bucket?: ?array{category: string, savings: list<string>, texts: array{savings: string, needed: string, optional: string, unset: string}, text: string}} $component
 */
$described = [];

if ($component['hint'] !== null) {
    $described[] = $component['id'] . '-hint';
}

/* In quale parte della regola finisce un'uscita: senza script resta la frase del server. */
$bucket = $component['bucket'] ?? null;

if ($bucket !== null) {
    $described[] = $component['id'] . '-bucket';
}

if ($component['error'] !== null) {
    $described[] = $component['id'] . '-error';
}

$describedBy = $described === [] ? '' : ' aria-describedby="' . htmlspecialchars(implode(' ', $described), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
$invalid = $component['error'] === null ? '' : ' aria-invalid="true"';
$required = $component['required'] ? ' required' : '';
$disabled = $component['disabled'] ? ' disabled' : '';
$checked = ($component['checked'] ?? false) ? ' checked' : '';
$autocomplete = $component['autocomplete'] === null ? '' : ' autocomplete="' . htmlspecialchars($component['autocomplete'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
$inputmode = $component['inputmode'] === null ? '' : ' inputmode="' . htmlspecialchars($component['inputmode'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

/* I valori che si scrivono lettera per lettera: niente maiuscola automatica né correttore. */
$verbatim = in_array($component['type'], ['email', 'url'], true) || ($component['verbatim'] ?? false)
    ? ' autocapitalize="off" spellcheck="false"'
    : '';
$enterKeyHint = ($component['enterkeyhint'] ?? null) === null
    ? ''
    : ' enterkeyhint="' . htmlspecialchars((string) $component['enterkeyhint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
/* Il limite di caratteri non vale per il tipo data: resta per misurare la larghezza. */
$maxlength = $component['maxlength'] === null || $component['type'] === 'date' ? '' : ' maxlength="' . (int) $component['maxlength'] . '"';
$rowClass = $component['error'] === null ? 'wf-field k-lab' : 'wf-field wf-field--invalid k-lab';
$frameError = $component['error'] === null ? '' : ' data-errore';
$choice = $component['type'] === 'checkbox';

/* La parola che segna il campo facoltativo, dentro l'etichetta. */
$optional = $component['optional'] ?? null;
$optionalMark = $optional === null
    ? ''
    : ' <small class="wf-field__optional">' . htmlspecialchars($optional, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</small>';

/* Il calendario offre solo gli anni che il server accetta. */
$bounds = $component['type'] === 'date'
    ? ' min="' . CalendarDate::FIRST_YEAR . '-01-01" max="' . CalendarDate::LAST_YEAR . '-12-31"'
    : '';

/* La larghezza: il gradino della scala che tiene il contenuto atteso. */
$widest = 0;

foreach ($component['options'] as $option) {
    $widest = max($widest, mb_strlen($option['label'], 'UTF-8'));
}

$expected = match ($component['type']) {
    'select' => $widest === 0 ? null : $widest,
    'checkbox', 'file', 'textarea' => null,
    default => $component['maxlength'],
};

$step = $expected === null ? null : Component::fieldWidth($expected);
$width = $step === null ? '' : ' wf-field__input--width-' . $step;

/* Un campo con un importo si vela quando gli importi sono nascosti. */
$money = ($component['money'] ?? false) ? ' wf-field__input--money' : '';

/* Il campo condizionale dichiara la risposta da cui dipende; senza script resta visibile. */
$when = $component['when'] ?? null;

/* Il completamento da un elenco di risposte già usate, su un campo di testo. */
$suggests = $component['type'] === 'text' && $component['options'] !== [];
$list = $suggests ? ' list="' . htmlspecialchars($component['id'] . '-list', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '';

/* Oltre la soglia il selettore porta la ricerca dentro di sé. */
$choices = 0;

if ($component['type'] === 'select') {
    foreach ($component['options'] as $option) {
        if ($option['value'] !== '') {
            $choices++;
        }
    }
}

$searchable = $choices > Component::SEARCHABLE_ABOVE ? ' data-wf-searchable' : '';
?>
<?php if ($when !== null): ?>
<div class="wf-conditional" data-wf-when="<?= htmlspecialchars($when['field'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-equals="<?= htmlspecialchars(implode(' ', $when['values']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endif; ?>
<div class="<?= $choice ? $rowClass . ' wf-field--choice' : $rowClass ?>">
<?php if ($choice): ?>
    <label class="wf-field__choice-label" for="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><input class="wf-field__check [accent-color:var(--k-brand)]! [margin-top:var(--k-s-1)]!" id="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" type="checkbox" name="<?= htmlspecialchars($component['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($component['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $checked ?><?= $required ?><?= $disabled ?><?= $invalid ?><?= $describedBy ?>> <span><?= htmlspecialchars($component['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?= $optionalMark ?></span></label>
<?php else: ?>
    <label class="wf-field__label" for="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><?= $optionalMark ?></label>
<?php endif; ?>
<?php if ($component['type'] === 'textarea'): ?>
    <span class="k-in"<?= $frameError ?>><textarea class="wf-field__input wf-field__input--area" id="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" name="<?= htmlspecialchars($component['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" rows="<?= Component::AREA_LINES ?>"<?= $required ?><?= $disabled ?><?= $maxlength ?><?= $verbatim ?><?= $invalid ?><?= $describedBy ?>><?= htmlspecialchars($component['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea></span>
<?php elseif ($component['type'] === 'select'): ?>
    <span class="k-in"<?= $frameError ?>><select class="wf-field__input wf-field__input--choice k-ge-select<?= $width ?>" id="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" name="<?= htmlspecialchars($component['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $required ?><?= $disabled ?><?= $invalid ?><?= $describedBy ?><?= $searchable ?>>
<?php foreach ($component['options'] as $option): ?>
        <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $option['value'] === $component['value'] ? ' selected' : '' ?>><?= htmlspecialchars($option['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
<?php endforeach; ?>
    </select></span>
<?php elseif (!$choice): ?>
    <span class="k-in"<?= $frameError ?>><input class="wf-field__input<?= $width ?><?= $money ?>" id="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" type="<?= htmlspecialchars($component['type'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" name="<?= htmlspecialchars($component['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($component['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $required ?><?= $disabled ?><?= $autocomplete ?><?= $inputmode ?><?= $enterKeyHint ?><?= $verbatim ?><?= $maxlength ?><?= $bounds ?><?= $invalid ?><?= $describedBy ?><?= $list ?>></span>
<?php if ($suggests): ?>
    <datalist id="<?= htmlspecialchars($component['id'] . '-list', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php foreach ($component['options'] as $option): ?>
        <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></option>
<?php endforeach; ?>
    </datalist>
<?php endif; ?>
<?php endif; ?>
<?php if ($component['hint'] !== null): ?>
    <span class="wf-field__hint k-aiuto" id="<?= htmlspecialchars($component['id'] . '-hint', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['hint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
<?php endif; ?>
<?php if ($bucket !== null): ?>
    <span class="wf-field__hint k-aiuto" id="<?= htmlspecialchars($component['id'] . '-bucket', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-live="polite" data-wf-bucket="<?= htmlspecialchars($bucket['category'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-bucket-codes="<?= htmlspecialchars(implode(' ', $bucket['savings']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php foreach ($bucket['texts'] as $case => $text): ?> data-wf-bucket-<?= htmlspecialchars($case, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>="<?= htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>><?= htmlspecialchars($bucket['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
<?php endif; ?>
<?php if ($component['error'] !== null): ?>
    <span class="wf-field__error k-aiuto" data-errore id="<?= htmlspecialchars($component['id'] . '-error', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><svg class="wf-field__error-mark" width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-absolute"/></svg> <?= htmlspecialchars($component['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
<?php endif; ?>
</div>
<?php if ($when !== null): ?>
</div>
<?php endif; ?>
