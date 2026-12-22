<?php
declare(strict_types=1);

/**
 * Il modulo: i campi, la prova di provenienza e l'azione.
 *
 * Ogni modulo invia con POST e porta il token e l'identificativo dell'operazione.
 *
 * @var array{id: string, action: string, token: string, tokenField: string, operation: string, operationField: string, hidden: array<string, string>, summary: ?array{title: string, items: list<array{field: string, message: string}>}, fields: string, submit: string, submitting: string, secondary: ?array{label: string, path: string}, danger: bool, guard: bool, live: ?array{flip: string, busy?: string, failure: string, value?: string}, choices?: ?array{field: string, options: list<array{value: string, label: string}>}} $component
 *
 * @markup fields, flip
 */
$summary = $component['summary'];
$showSummary = $summary !== null && count($summary['items']) >= 2;
$buttonClass = $component['danger'] ? 'k-b k-b-distruttivo' : 'k-b k-b-principale';
$live = $component['live'];
$flip = $live === null ? '' : ' data-wf-flip="' . htmlspecialchars($live['flip'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
    . (isset($live['busy']) ? ' data-wf-flip-busy="' . htmlspecialchars($live['busy'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '');
$rewrites = $live === null || !isset($live['value'])
    ? ''
    : ' data-wf-live-value="' . htmlspecialchars($live['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
$busy = ' data-wf-busy="' . htmlspecialchars($component['submitting'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

/* Le uscite del gesto: la prima è il pulsante principale, le altre stanno accanto. */
$choices = $component['choices'] ?? null;
$choiceField = $choices === null ? '' : htmlspecialchars($choices['field'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$first = $choices === null ? null : ($choices['options'][0] ?? null);
$others = $choices === null ? [] : array_slice($choices['options'], 1);
?>
<form class="wf-form k-ge-form" id="<?= htmlspecialchars($component['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" method="post" action="<?= htmlspecialchars(\Wf\Core\Url::to($component['action']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-wf-form<?= $component['guard'] ? ' data-wf-guard' : '' ?><?= $live === null ? '' : ' data-wf-live' ?><?= $rewrites ?>>
    <input type="hidden" name="<?= htmlspecialchars($component['tokenField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($component['token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <input type="hidden" name="<?= htmlspecialchars($component['operationField'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($component['operation'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php foreach ($component['hidden'] as $name => $value): ?>
    <input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endforeach; ?>
<?php if ($showSummary): ?>
    <div class="wf-summary k-ge-riepilogo" id="<?= htmlspecialchars($component['id'] . '-summary', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" role="alert" tabindex="-1" data-wf-summary>
        <p class="wf-summary__title m-0"><strong><?= htmlspecialchars($summary['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
        <ul class="wf-summary__list flex! flex-col! [gap:var(--k-s-1)]!">
<?php foreach ($summary['items'] as $item): ?>
            <li class="wf-summary__item"><a href="<?= htmlspecialchars(\Wf\Core\Url::to('#' . $item['field']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($item['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></li>
<?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
    <div class="k-ge-form-griglia">
<?= $component['fields'] ?>
    </div>
    <div class="wf-form__actions k-ge-azioni">
<?php if ($first === null): ?>
        <button class="<?= $buttonClass ?>" type="submit"<?= $busy ?><?= $flip ?>><?= htmlspecialchars($component['submit'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
<?php else: ?>
        <button class="<?= $buttonClass ?>" type="submit" name="<?= $choiceField ?>" value="<?= htmlspecialchars($first['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $busy ?>><?= htmlspecialchars($first['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
<?php endif; ?>
<?php foreach ($others as $option): ?>
        <button class="k-b k-b-quieto k-b-sm" type="submit" name="<?= $choiceField ?>" value="<?= htmlspecialchars($option['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $busy ?>><?= htmlspecialchars($option['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
<?php endforeach; ?>
    </div>
<?php if ($component['secondary'] !== null): ?>
    <a class="k-collegamento wf-form__secondary" href="<?= htmlspecialchars(\Wf\Core\Url::to($component['secondary']['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($component['secondary']['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
<?php endif; ?>
<?php if ($live !== null): ?>
    <p class="wf-form__live k-aiuto m-0" role="status" data-wf-failure="<?= htmlspecialchars($live['failure'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></p>
<?php endif; ?>
</form>
