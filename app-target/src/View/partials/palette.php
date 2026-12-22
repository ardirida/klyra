<?php
declare(strict_types=1);

/**
 * Il pannello che porta in un posto o a un comando scrivendone il nome.
 *
 * Nasce spento: lo accende lo script quando il modulo si può caricare.
 *
 * @var array{view?: string} $data
 *
 * @var array{id: string, module: string, title: string, label: string, hint: string, placeholder: string, close: string, empty: string, none: string, one: string, many: string, kinds: array{recent: string, section: string, action: string}, recent: int, entries: list<array{path: string, label: string, icon: string, kind: string}>, search?: array{path: string, field: string, label: string}} $palette
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<dialog class="wf-palette k-finestra" data-foglio id="<?= $out($palette['id']) ?>" aria-labelledby="palette-title" closedby="any"
        data-wf-palette="<?= $out($palette['module']) ?>"
        data-wf-palette-recent="<?= (int) $palette['recent'] ?>"
        data-wf-palette-none="<?= $out($palette['none']) ?>"
        data-wf-palette-one="<?= $out($palette['one']) ?>"
        data-wf-palette-many="<?= $out($palette['many']) ?>"
        data-wf-palette-recent-label="<?= $out($palette['kinds']['recent']) ?>">
<?php $sheetWords = \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'] ?? '')['lang'] ?? \Wf\Core\Language::DEFAULT); ?>
    <button class="k-finestra-maniglia" type="button" aria-expanded="false"
            data-wf-sheet
            data-wf-sheet-expand="<?= $out($sheetWords['modal.sheet.expand'] ?? '') ?>"
            data-wf-sheet-shrink="<?= $out($sheetWords['modal.sheet.shrink'] ?? '') ?>"
            data-wf-sheet-close="<?= $out($sheetWords['modal.sheet.close'] ?? '') ?>"><span class="sr-only"><?= $out($sheetWords['modal.sheet.expand'] ?? '') ?></span></button>
    <div class="k-finestra-corpo">
        <div>
            <h2 class="m-0 [font-size:var(--k-a-title)]! [font-weight:var(--k-w-strong)]! [letter-spacing:-0.02em]!" id="palette-title"><?= $out($palette['title']) ?></h2>
            <p class="k-scheda-riga" id="palette-hint"><?= $out($palette['hint']) ?></p>
        </div>
        <label class="sr-only" for="palette-field"><?= $out($palette['label']) ?></label>
        <span class="k-in"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-search"/></svg><input class="wf-palette__field" id="palette-field" type="text" autocomplete="off" spellcheck="false" enterkeyhint="go"
               role="combobox" aria-expanded="true" aria-controls="palette-list" aria-autocomplete="list" aria-describedby="palette-hint"
               placeholder="<?= $out($palette['placeholder']) ?>"></span>
        <p class="wf-palette__count k-label m-0" id="palette-count" role="status"></p>
        <div class="flex! flex-col! [gap:var(--k-s-3)]! [min-height:0]!">
            <ul class="wf-palette__list k-comandi-lista" id="palette-list" role="listbox" aria-labelledby="palette-title">
<?php foreach ($palette['entries'] as $position => $entry): ?>
                <li class="wf-palette__option k-voce" id="palette-option-<?= (int) $position ?>" role="option" aria-selected="false"
                    data-wf-palette-path="<?= $out(\Wf\Core\Url::to($entry['path'])) ?>"
                    data-wf-palette-kind="<?= $out($entry['kind']) ?>"><svg class="k-ico [color:var(--k-ink-2)]!" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($entry['icon']) ?>"/></svg><span class="wf-palette__label [min-width:0]! overflow-hidden! text-ellipsis! whitespace-nowrap!"><?= $out($entry['label']) ?></span><span class="wf-palette__kind k-specie"><?= $out($entry['kind'] === \Wf\View\Palette::KIND_ACTION ? $palette['kinds']['action'] : $palette['kinds']['section']) ?></span></li>
<?php endforeach; ?>
<?php if (isset($palette['search'])): ?>
                <li class="wf-palette__option k-voce" id="palette-option-search" role="option" aria-selected="false"
                    data-wf-palette-path="<?= $out(\Wf\Core\Url::to($palette['search']['path'])) ?>"
                    data-wf-palette-search="<?= $out($palette['search']['field']) ?>"
                    data-wf-palette-kind="<?= $out(\Wf\View\Palette::KIND_ACTION) ?>"><svg class="k-ico [color:var(--k-ink-2)]!" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-search"/></svg><span class="wf-palette__label [min-width:0]! overflow-hidden! text-ellipsis! whitespace-nowrap!"><?= $out($palette['search']['label']) ?></span><span class="wf-palette__kind k-specie"><?= $out($palette['kinds']['action']) ?></span></li>
<?php endif; ?>
            </ul>
            <p class="wf-palette__empty k-scheda-riga [padding:0_var(--k-s-3)]!" hidden><?= $out($palette['empty']) ?></p>
        </div>
        <div class="flex! justify-end!">
            <form class="contents" method="dialog"><button class="k-b k-b-quieto k-b-sm" type="submit"><?= $out($palette['close']) ?></button></form>
        </div>
    </div>
</dialog>
