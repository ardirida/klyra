<?php
declare(strict_types=1);

/**
 * Il messaggio che annuncia un esito: status per i successi, alert per gli errori.
 *
 * Un messaggio con un'azione non sparisce mai da solo.
 *
 * @var array{id: ?string, tone: string, title: string, text: string, dismissible: bool, transient: bool, close: string, action: ?array{label: string, path: string, token?: string, tokenField?: string, fields?: array<string, string>}, countdown?: ?array<string, string>} $component
 */
$urgent = $component['tone'] === \Wf\View\Component::TONE_DANGER;
$transient = $component['transient'] && $component['action'] === null;
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* Il tono del messaggio e la sua icona. */
$tones = [
    \Wf\View\Component::TONE_SUCCESS => ['riuscito', 'success'],
    \Wf\View\Component::TONE_DANGER => ['errore', 'danger'],
    \Wf\View\Component::TONE_WARNING => ['sapere', 'info'],
    \Wf\View\Component::TONE_INFO => ['nota', 'info'],
];
[$tone, $icon] = $tones[$component['tone']] ?? $tones[\Wf\View\Component::TONE_INFO];

/* L'identificativo solo per chi deve puntare a questo messaggio. */
$anchor = $component['id'] === null ? '' : ' id="' . $out($component['id']) . '"';
?>
<?php if ($transient): ?>
<div class="k-esiti">
<?php endif; ?>
<div class="wf-toast <?= $transient ? 'k-esito' : 'k-ge-messaggio' ?>" data-tono="<?= $out($tone) ?>"<?= $anchor ?> role="<?= $urgent ? 'alert' : 'status' ?>"<?= $transient ? ' data-wf-toast' : '' ?><?= $component['tone'] === 'danger' && $component['id'] !== null ? ' tabindex="-1" data-wf-alert' : '' ?>>
    <svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($icon) ?>"/></svg>
    <div<?= $transient ? ' class="flex-1 min-w-0 [line-height:var(--k-lh-snug)]"' : '' ?>>
        <strong><?= $out($component['title']) ?></strong>
        <span<?php foreach ($component['countdown'] ?? [] as $attribute => $value): ?> <?= $out($attribute) ?>="<?= $out($value) ?>"<?php endforeach; ?>><?php if (($component['countdown'] ?? null) === null): ?><?= $out($component['text']) ?><?php else: ?><span aria-hidden="true"><?= $out($component['text']) ?></span><span class="sr-only"><?= $out($component['text']) ?></span><?php endif; ?></span>
<?php if ($component['action'] !== null && isset($component['action']['token'])): ?>
        <form class="wf-form wf-toast__action [margin-top:var(--k-s-2)]!" method="post" action="<?= $out(\Wf\Core\Url::to($component['action']['path'])) ?>">
            <input type="hidden" name="<?= $out($component['action']['tokenField']) ?>" value="<?= $out($component['action']['token']) ?>">
<?php foreach ($component['action']['fields'] ?? [] as $name => $value): ?>
            <input type="hidden" name="<?= $out((string) $name) ?>" value="<?= $out($value) ?>">
<?php endforeach; ?>
            <button class="k-b k-b-quieto k-b-sm [margin-inline-start:calc(var(--k-s-4)_*_-1)]!" type="submit"><?= $out($component['action']['label']) ?></button>
        </form>
<?php elseif ($component['action'] !== null): ?>
        <p class="[margin:var(--k-s-2)_0_0]!"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($component['action']['path'])) ?>"><?= $out($component['action']['label']) ?></a></p>
<?php endif; ?>
    </div>
<?php if ($component['dismissible']): ?>
    <button class="k-i" type="button" data-wf-dismiss aria-label="<?= $out($component['close']) ?>"><svg width="16" height="16" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-close"/></svg></button>
<?php endif; ?>
</div>
<?php if ($transient): ?>
</div>
<?php endif; ?>
