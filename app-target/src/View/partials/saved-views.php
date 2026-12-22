<?php
declare(strict_types=1);

/**
 * Le viste salvate di un elenco, ciascuna con il comando che la toglie, e il modulo che ne salva una nuova.
 *
 * @var array{id: string, name: string, views: list<array{id: int, name: string, path: string, current: bool}>, current: string, forget: array{label: string, path: string, field: string}, save: array{invalid?: bool, summary: string, label: string, hint: string, submit: string, path: string, nameField: string, nameMax: int, full: bool, fullText: string}, queryField: string, query: string, token: string, tokenField: string, notice: ?string} $component
 *
 * @markup notice
 */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = $component['id'];
$save = $component['save'];
?>
<div class="wf-saved k-ge-controlli" id="<?= $escape($id) ?>">
    <span class="wf-saved__name" id="<?= $escape($id) ?>-name"><?= $escape($component['name']) ?></span>
    <div>
<?php if ($component['notice'] !== null): ?>
        <div class="basis-full!" id="<?= $escape($id) ?>-notice"><?= $component['notice'] ?></div>
<?php endif; ?>
<?php if ($component['views'] !== []): ?>
        <ul class="wf-saved__views flex! flex-wrap!" aria-labelledby="<?= $escape($id) ?>-name">
<?php foreach ($component['views'] as $view): ?>
            <li class="wf-saved__item inline-flex! items-center! [gap:var(--k-s-1)]!">
                <a class="wf-saved__link k-ge-chip" href="<?= $escape(\Wf\Core\Url::to($view['path'])) ?>" aria-describedby="<?= $escape($id) ?>-name"<?= $view['current'] ? ' aria-current="true"' : '' ?>><?= $escape($view['name']) ?><?php if ($view['current']): ?><span class="sr-only"><?= $escape($component['current']) ?></span><?php endif; ?></a>
                <form class="wf-saved__forget contents" method="post" action="<?= $escape(\Wf\Core\Url::to($component['forget']['path'])) ?>">
                    <input type="hidden" name="<?= $escape($component['tokenField']) ?>" value="<?= $escape($component['token']) ?>">
                    <input type="hidden" name="<?= $escape($component['queryField']) ?>" value="<?= $escape($component['query']) ?>">
                    <input type="hidden" name="<?= $escape($component['forget']['field']) ?>" value="<?= (int) $view['id'] ?>">
                    <button class="k-i wf-saved__remove" type="submit" aria-label="<?= $escape($component['forget']['label'] . ' ' . $view['name']) ?>"><svg width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-close"/></svg></button>
                </form>
            </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
<?php if ($save['full']): ?>
        <span class="wf-saved__full k-aiuto"><?= $escape($save['fullText']) ?></span>
<?php else: ?>
        <details class="wf-saved__add"<?= ($save['invalid'] ?? false) ? ' open' : '' ?>>
            <summary class="wf-saved__summary k-collegamento"><?= $escape($save['summary']) ?></summary>
            <form class="wf-saved__form k-ge-salva-vista" method="post" action="<?= $escape(\Wf\Core\Url::to($save['path'])) ?>">
                <input type="hidden" name="<?= $escape($component['tokenField']) ?>" value="<?= $escape($component['token']) ?>">
                <input type="hidden" name="<?= $escape($component['queryField']) ?>" value="<?= $escape($component['query']) ?>">
                <div class="wf-field wf-saved__field k-lab">
                    <label class="wf-field__label" for="<?= $escape($id) ?>-new"><?= $escape($save['label']) ?></label>
                    <span class="k-in"<?= ($save['invalid'] ?? false) ? ' data-errore' : '' ?>><input class="wf-field__input" id="<?= $escape($id) ?>-new" type="text" name="<?= $escape($save['nameField']) ?>" maxlength="<?= (int) $save['nameMax'] ?>" required autocomplete="off" enterkeyhint="send"<?= ($save['invalid'] ?? false) ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= $escape($id) ?>-new-hint<?= ($save['invalid'] ?? false) ? ' ' . $escape($id) . '-notice' : '' ?>"></span>
                    <span class="wf-field__hint k-aiuto" id="<?= $escape($id) ?>-new-hint"><?= $escape($save['hint']) ?></span>
                </div>
                <button class="k-b k-b-secondario k-b-sm" type="submit"><?= $escape($save['submit']) ?></button>
            </form>
        </details>
<?php endif; ?>
    </div>
</div>
