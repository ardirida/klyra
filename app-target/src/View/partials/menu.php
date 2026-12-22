<?php
declare(strict_types=1);

/**
 * Il guscio delle schermate di chi è entrato: barra laterale, barra alta e barra di comando del telefono.
 *
 * Il main della pagina ha l'identificativo content; la schermata chiude la colonna dopo il suo main.
 *
 * @var array{title: string, name: string, view: string, navigation: array{nonce: string, speculation: ?string, label: string, skip: string, toggle: string, brand: string, trail: string, home: array{path: string, label: string}, dockLabel: string, regions: array{label: string, back: string}, shortcuts: array{id: string, title: string, text: string, rule: string, close: string, open: string, columns: array{keys: string, what: string, where: string}, scopes: array{global: string, layer: string}, entries: list<array{keys: string, label: string, scope: string, inFields: bool}>}, palette: ?array{id: string, module: string, title: string, label: string, hint: string, placeholder: string, close: string, empty: string, none: string, one: string, many: string, kinds: array{recent: string, section: string, action: string}, recent: int, entries: list<array{path: string, label: string, icon: string, kind: string}>, search: array{path: string, field: string, label: string}}, entries: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>, groups: list<array{label: string, entries: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>}>, dock: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>, person: ?array{label: string, name: string, initial: string, where: string, entries: list<array<string, mixed>>}, search: ?array{path: string, label: string, keys: string, keysOther: string}, alerts: ?array{label: string, title: string, empty: string, items: list<array{kind: string, title: string, text: string, path: string}>}, additions: ?array{label: string, title: string, entries: list<array{path: string, label: string, icon: string}>}, period: ?array{label: string, choices: list<array{path: string, label: string, current: bool}>}, signOut: ?array{path: string, label: string, token: string, tokenField: string, holder: string, left: string, changed: bool, probe: string, expired: string, elsewhere: string, warning: string, stay: string, refresh: string}, privacy: ?array{path: string, label: string, on: bool, token: string, tokenField: string, destinationField: string, destination: string, queryField: string, query: string}, viewing: ?array{label: string, text: string, stop: string, path: string, token: string, tokenField: string}, offline: array{received: string, label: string, frozen: string, back: string, code: string, refusedTitle: string, refusedText: string, shell: string, base: string}, sharing: array{label: string, copied: string, failed: string, fileFailed: string, filePreparing: string}, fresh: array{one: string, many: string, changed: string, show: string, check: string, none: string, checking: string, failed: string}, moment: array{received: string, moment: string, minute: string, minutes: string, hour: string, hours: string, stale: string, changed: string, reload: string}, choices: array{help: string, none: string, one: string, many: string}, install: array{title: string, text: string, accept: string, refuse: string}, beacon: ?array{path: string, token: string, tokenField: string, pathField: string, millisField: string, widthField: string, degradationsField: string, blockingField: string}}} $data
 */
$navigation = $data['navigation'];
$signOut = $navigation['signOut'];
$privacy = $navigation['privacy'];
$viewing = $navigation['viewing'];
$offline = $navigation['offline'];
$sharing = $navigation['sharing'];
$fresh = $navigation['fresh'];
$choices = $navigation['choices'];
$install = $navigation['install'];
$beacon = $navigation['beacon'];
$person = $navigation['person'] ?? null;
$search = $navigation['search'] ?? null;
$alerts = $navigation['alerts'] ?? null;
$additions = $navigation['additions'] ?? null;
$period = $navigation['period'] ?? null;
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$atHome = $navigation['entries'] !== [] && $navigation['entries'][0]['current'] !== null;
$theme = \Wf\View\Preferences::toggle($data['view'], $signOut ?? $privacy);
?>
<?php require __DIR__ . '/icons.php'; ?>
<a class="wf-skip k-salta k-b k-b-principale k-b-sm" href="#content"><?= $out($navigation['skip']) ?></a>
<nav class="k-laterale" id="navigation" aria-label="<?= $out($navigation['label']) ?>" popover="auto" data-wf-zone="sidebar">
    <div class="k-laterale-dentro">
        <a class="inline-flex! [padding:0_var(--k-s-3)]!" href="<?= $out(\Wf\Core\Url::to($navigation['home']['path'])) ?>">
<?php require __DIR__ . '/logo.php'; ?>
        </a>
        <div class="flex flex-col [gap:var(--k-s-5)]">
<?php foreach ($navigation['groups'] as $groupIndex => $group): ?>
            <div class="k-gruppo-nav">
                <p class="k-label" id="nav-group-<?= (int) $groupIndex ?>"><?= $out($group['label']) ?></p>
                <ul class="flex! flex-col! [gap:2px]!" aria-labelledby="nav-group-<?= (int) $groupIndex ?>">
<?php foreach ($group['entries'] as $entry): ?>
                    <li><a class="wf-nav__link k-side-voce" href="<?= $out(\Wf\Core\Url::to($entry['path'])) ?>"<?= $entry['current'] === null ? '' : ' aria-current="' . $out($entry['current']) . '" data-status="active"' ?>><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($entry['icon']) ?>"/></svg><?= $out($entry['label']) ?><?php if (($entry['count'] ?? null) !== null && $entry['count'] > 0): ?><span class="k-num"><?= $out((string) $entry['count']) ?></span><?php endif; ?></a></li>
<?php endforeach; ?>
                </ul>
            </div>
<?php endforeach; ?>
        </div>
<?php if ($person !== null || $signOut !== null): ?>
        <div class="k-persona-ancora [margin-top:auto] w-full">
<?php if ($person !== null): ?>
            <div class="k-ancora">
                <button class="k-persona" type="button" popovertarget="person-menu" aria-controls="person-menu">
                    <span class="k-tondo" aria-hidden="true"><?= $out($person['initial']) ?></span>
                    <span class="flex-1 min-w-0 [line-height:1.25]"><span class="block [font-size:var(--k-a-sm)] [font-weight:var(--k-w-strong)]"><?= $out($person['name']) ?></span><span class="block [font-size:var(--k-a-xs)] [color:var(--k-ink-2)]"><?= $out($person['where']) ?></span></span>
                    <svg class="k-ico [color:var(--k-ink-3)]" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-switch"/></svg>
                    <span class="sr-only"><?= $out($person['label']) ?></span>
                </button>
            </div>
<?php endif; ?>
<?php if ($person !== null): ?>
            <div class="k-comparsa" id="person-menu" popover="auto" data-k-lato="su">
<?php else: ?>
            <div class="w-full">
<?php endif; ?>
                <div class="flex flex-col [gap:2px]">
<?php if ($person !== null && $person['entries'] !== []): ?>
                    <ul class="flex! flex-col! [gap:2px]!">
<?php foreach ($person['entries'] as $entry): ?>
                        <li><a class="k-voce" href="<?= $out(\Wf\Core\Url::to($entry['path'])) ?>"<?= $entry['current'] === null ? '' : ' aria-current="' . $out($entry['current']) . '"' ?>><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($entry['icon']) ?>"/></svg><span><?= $out($entry['label']) ?></span></a></li>
<?php endforeach; ?>
                    </ul>
                    <hr aria-hidden="true">
<?php endif; ?>
<?php if ($privacy !== null): ?>
                    <form class="wf-form contents" method="post" action="<?= $out(\Wf\Core\Url::to($privacy['path'])) ?>">
                        <input type="hidden" name="<?= $out($privacy['tokenField']) ?>" value="<?= $out($privacy['token']) ?>">
                        <input type="hidden" name="<?= $out($privacy['destinationField']) ?>" value="<?= $out($privacy['destination']) ?>">
                        <input type="hidden" name="<?= $out($privacy['queryField']) ?>" value="<?= $out($privacy['query']) ?>">
                        <button class="k-voce" type="submit" aria-pressed="<?= $privacy['on'] ? 'true' : 'false' ?>"><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $privacy['on'] ? 'eye' : 'eye-off' ?>"/></svg><span><?= $out($privacy['label']) ?></span><span class="k-interr" aria-hidden="true"></span></button>
                    </form>
<?php endif; ?>
                    <div class="wf-share contents" hidden data-wf-share
                         data-wf-share-title="<?= $out($data['title']) ?>"
                         data-wf-share-copied="<?= $out($sharing['copied']) ?>"
                         data-wf-share-failed="<?= $out($sharing['failed']) ?>"
                         data-wf-share-file-failed="<?= $out($sharing['fileFailed']) ?>"
                         data-wf-share-file-preparing="<?= $out($sharing['filePreparing']) ?>">
                        <hr aria-hidden="true">
                        <button class="k-voce wf-share__button" type="button"><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-share"/></svg><span><?= $out($sharing['label']) ?></span></button>
                        <span class="wf-share__status sr-only" role="status"></span>
                    </div>
<?php if ($signOut !== null): ?>
                    <hr aria-hidden="true">
                    <form class="wf-form contents" method="post" action="<?= $out(\Wf\Core\Url::to($signOut['path'])) ?>" data-wf-session<?= $signOut['changed'] ? ' data-wf-changed' : '' ?>
                          data-wf-session-holder="<?= $out($signOut['holder']) ?>"
                          data-wf-session-left="<?= $out($signOut['left']) ?>"
                          data-wf-session-probe="<?= $out($signOut['probe']) ?>"
                          data-wf-session-expired="<?= $out($signOut['expired']) ?>"
                          data-wf-session-elsewhere="<?= $out($signOut['elsewhere']) ?>"
                          data-wf-session-warning="<?= $out($signOut['warning']) ?>"
                          data-wf-session-stay="<?= $out($signOut['stay']) ?>"
                          data-wf-session-refresh="<?= $out($signOut['refresh']) ?>">
                        <input type="hidden" name="<?= $out($signOut['tokenField']) ?>" value="<?= $out($signOut['token']) ?>">
                        <button class="k-voce" type="submit"><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-sign-out"/></svg><span><?= $out($signOut['label']) ?></span></button>
                    </form>
<?php endif; ?>
                </div>
            </div>
        </div>
<?php endif; ?>
    </div>
</nav>
<div class="k-colonna">
<header class="wf-topbar k-alta" data-wf-zone="topbar">
<?php if ($viewing !== null): ?>
    <div class="wf-viewing k-agg [padding:var(--k-s-2)_var(--k-s-2)_var(--k-s-2)_var(--k-s-4)]! [margin-bottom:var(--k-s-2)]! [border-radius:var(--k-r-button)]! [background:var(--k-surface)]! [box-shadow:var(--k-shadow-1)]! [color:var(--k-ink)]!" role="status">
        <p class="wf-viewing__body m-0 flex-1 flex flex-wrap items-center [gap:var(--k-s-2)]"><span class="k-label inline-flex items-center [gap:var(--k-s-2)]"><svg class="k-ico" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><?= $out($viewing['label']) ?></span><span><?= $out($viewing['text']) ?></span></p>
        <form class="wf-form" method="post" action="<?= $out(\Wf\Core\Url::to($viewing['path'])) ?>">
            <input type="hidden" name="<?= $out($viewing['tokenField']) ?>" value="<?= $out($viewing['token']) ?>">
            <button class="wf-viewing__stop k-b k-b-secondario k-b-sm" type="submit"><?= $out($viewing['stop']) ?></button>
        </form>
    </div>
<?php endif; ?>
    <div class="wf-offline [margin-bottom:var(--k-s-2)]!" id="offline-notice" role="status" aria-atomic="true" hidden
         data-wf-offline-received="<?= $out($offline['received']) ?>"
         data-wf-offline-frozen="<?= $out($offline['frozen']) ?>"
         data-wf-offline-back="<?= $out($offline['back']) ?>"
         data-wf-offline-code="<?= $out($offline['code']) ?>"
         data-wf-offline-title="<?= $out($offline['refusedTitle']) ?>"
         data-wf-offline-text="<?= $out($offline['refusedText']) ?>"
         data-wf-offline-shell="<?= $out($offline['shell']) ?>"
         data-wf-offline-base="<?= $out($offline['base']) ?>">
        <p class="k-agg" data-vecchi><svg class="k-ico" aria-hidden="true" focusable="false"><use href="#wf-icon-offline"/></svg><strong><?= $out($offline['label']) ?></strong><span class="wf-offline__text"></span></p>
    </div>
    <template id="wf-fresh"
         data-wf-fresh-one="<?= $out($fresh['one']) ?>"
         data-wf-fresh-many="<?= $out($fresh['many']) ?>"
         data-wf-fresh-changed="<?= $out($fresh['changed']) ?>"
         data-wf-fresh-none="<?= $out($fresh['none']) ?>"
         data-wf-fresh-checking="<?= $out($fresh['checking']) ?>"
         data-wf-fresh-failed="<?= $out($fresh['failed']) ?>">
        <div class="wf-fresh k-agg">
            <p class="wf-fresh__text m-0" role="status"></p>
            <button class="wf-fresh__show k-b k-b-quieto k-b-sm" type="button" hidden><?= $out($fresh['show']) ?></button>
            <button class="wf-fresh__check k-b k-b-quieto k-b-sm" type="button"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-refresh"/></svg><?= $out($fresh['check']) ?></button>
        </div>
    </template>
    <template id="wf-choices"
         data-wf-choices-help="<?= $out($choices['help']) ?>"
         data-wf-choices-none="<?= $out($choices['none']) ?>"
         data-wf-choices-one="<?= $out($choices['one']) ?>"
         data-wf-choices-many="<?= $out($choices['many']) ?>"></template>
    <div class="k-glass k-alta-vetro">
        <nav class="k-strada" aria-label="<?= $out($navigation['trail']) ?>">
            <ol class="flex! flex-1! items-center! [gap:var(--k-s-1)]! [min-width:0]!">
<?php if ($navigation['entries'] !== []): ?>
                <li class="flex! items-center!">
                    <button class="k-strada-casa lg:hidden" id="navigation-toggle" type="button" popovertarget="navigation" aria-controls="navigation"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-panel-left"/></svg><?= $out($navigation['home']['label']) ?><span class="sr-only"> <?= $out($navigation['toggle']) ?></span></button>
<?php if ($atHome): ?>
                    <span class="k-strada-casa hidden lg:inline [cursor:default]"><?= $out($navigation['home']['label']) ?></span>
<?php else: ?>
                    <a class="k-strada-casa hidden lg:inline" href="<?= $out(\Wf\Core\Url::to($navigation['home']['path'])) ?>"><?= $out($navigation['home']['label']) ?></a>
<?php endif; ?>
                </li>
<?php endif; ?>
                <li class="flex! items-center! [gap:var(--k-s-1)]! [min-width:0]!" aria-current="page"><?php if ($navigation['entries'] !== []): ?><svg class="[color:var(--k-ink-3)] [flex:none]" width="14" height="14" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-chevron"/></svg><?php endif; ?><span class="k-strada-titolo"><?= $out($data['title']) ?></span></li>
            </ol>
        </nav>
<?php if ($period !== null): ?>
        <nav class="k-seg k-dal-tablet" aria-label="<?= $out($period['label']) ?>">
<?php foreach ($period['choices'] as $choice): ?>
            <a href="<?= $out(\Wf\Core\Url::to($choice['path'])) ?>"<?= $choice['current'] ? ' aria-current="page"' : '' ?>><?= $out($choice['label']) ?></a>
<?php endforeach; ?>
        </nav>
<?php endif; ?>
<?php if ($privacy !== null && $privacy['on']): ?>
        <form class="wf-form contents" method="post" action="<?= $out(\Wf\Core\Url::to($privacy['path'])) ?>">
            <input type="hidden" name="<?= $out($privacy['tokenField']) ?>" value="<?= $out($privacy['token']) ?>">
            <input type="hidden" name="<?= $out($privacy['destinationField']) ?>" value="<?= $out($privacy['destination']) ?>">
            <input type="hidden" name="<?= $out($privacy['queryField']) ?>" value="<?= $out($privacy['query']) ?>">
            <button class="k-b k-b-icona k-b-sm k-b-quieto" type="submit" aria-pressed="true"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-eye"/></svg><span class="sr-only"><?= $out($privacy['label']) ?></span></button>
        </form>
<?php endif; ?>
<?php if ($theme !== null): ?>
        <form class="contents" method="post" action="<?= $out(\Wf\Core\Url::to($theme['path'])) ?>" data-k-tema="<?= $out(\Wf\View\Asset::url('/assets/js/request.mjs')) ?>">
            <input type="hidden" name="<?= $out($theme['tokenField']) ?>" value="<?= $out($theme['token']) ?>">
<?php foreach ($theme['kept'] as $field => $value): ?>
            <input type="hidden" name="<?= $out($field) ?>" value="<?= $out($value) ?>">
<?php endforeach; ?>
<?php foreach ($theme['buttons'] as $button): ?>
            <button class="k-b k-b-icona k-b-sm k-b-quieto k-cambio-tema" type="submit" name="<?= $out($theme['field']) ?>" value="<?= $out($button['value']) ?>" aria-label="<?= $out($button['label']) ?>" title="<?= $out($button['title']) ?>" data-tema="<?= $out($button['shown']) ?>"><svg class="k-ico k-cambio-sole" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-sun"/></svg><svg class="k-ico k-cambio-luna" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-moon"/></svg></button>
<?php endforeach; ?>
        </form>
<?php endif; ?>
<?php if ($search !== null): ?>
        <a class="k-cerca-finto" href="<?= $out(\Wf\Core\Url::to($search['path'])) ?>" aria-keyshortcuts="Meta+K Control+K" data-wf-palette-open data-wf-keys-other="<?= $out($search['keysOther']) ?>"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-search"/></svg><span class="k-cerca-testo flex-1 text-start"><?= $out($search['label']) ?></span><kbd class="k-tasto"><?= $out($search['keys']) ?></kbd></a>
        <a class="k-b k-b-icona k-b-sm k-b-quieto k-solo-stretto" href="<?= $out(\Wf\Core\Url::to($search['path'])) ?>" aria-keyshortcuts="Meta+K Control+K" data-wf-palette-open aria-label="<?= $out($search['label']) ?>"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-search"/></svg></a>
<?php endif; ?>
<?php if ($alerts !== null): ?>
        <div class="k-ancora">
            <button class="k-b k-b-icona k-b-sm k-b-quieto k-campanella" type="button" popovertarget="alerts" aria-controls="alerts"<?= $alerts['items'] === [] ? '' : ' data-punto data-wf-pending' ?>><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-bell"/></svg><span class="sr-only"><?= $out($alerts['label']) ?></span></button>
            <div class="k-comparsa" id="alerts" popover="auto" role="group" aria-labelledby="alerts-title">
                <p class="k-comparsa-titolo" id="alerts-title"><?= $out($alerts['title']) ?></p>
<?php if ($alerts['items'] === []): ?>
                <p class="k-comparsa-testo"><?= $out($alerts['empty']) ?></p>
<?php else: ?>
                <ul class="flex flex-col [gap:2px]">
<?php foreach ($alerts['items'] as $item): ?>
                    <li><a class="k-voce" href="<?= $out(\Wf\Core\Url::to($item['path'])) ?>"><span class="flex flex-col min-w-0 [padding-block:var(--k-s-2)]"><span class="[font-weight:var(--k-w-strong)]"><?= $out($item['title']) ?></span><span class="[font-size:var(--k-a-xs)] [color:var(--k-ink-2)]"><?= $out($item['text']) ?></span></span></a></li>
<?php endforeach; ?>
                </ul>
<?php endif; ?>
            </div>
        </div>
<?php endif; ?>
<?php if ($additions !== null): ?>
        <div class="k-ancora">
            <button class="k-b k-b-principale k-b-sm [padding-inline:var(--k-s-3)]!" type="button" popovertarget="additions" aria-controls="additions" aria-label="<?= $out($additions['label']) ?>"><svg class="k-ico" stroke-width="2" aria-hidden="true" focusable="false"><use href="#wf-icon-plus"/></svg><span class="k-solo-largo"><?= $out($additions['label']) ?></span></button>
            <div class="k-comparsa" id="additions" popover="auto" role="group" aria-labelledby="additions-title">
                <p class="k-comparsa-titolo" id="additions-title"><?= $out($additions['title']) ?></p>
                <ul>
<?php foreach ($additions['entries'] as $entry): ?>
                    <li><a class="k-voce" href="<?= $out(\Wf\Core\Url::to($entry['path'])) ?>"><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($entry['icon']) ?>"/></svg><span><?= $out($entry['label']) ?></span></a></li>
<?php endforeach; ?>
                </ul>
            </div>
        </div>
<?php endif; ?>
    </div>
</header>
<template id="wf-install">
    <div class="wf-install k-agg">
        <p class="m-0 [font-weight:var(--k-w-strong)]"><?= $out($install['title']) ?></p>
        <p class="m-0 [color:var(--k-ink-2)]"><?= $out($install['text']) ?></p>
        <div class="flex [gap:var(--k-s-2)] [margin-inline-start:auto]">
            <button class="wf-install__accept k-b k-b-principale k-b-sm" type="button"><?= $out($install['accept']) ?></button>
            <button class="wf-install__refuse k-b k-b-quieto k-b-sm" type="button"><?= $out($install['refuse']) ?></button>
        </div>
    </div>
</template>
<?php if ($navigation['dock'] !== []): ?>
<nav class="k-barra-comando" id="dock" aria-label="<?= $out($navigation['dockLabel']) ?>" data-wf-zone="dock">
    <div class="k-glass">
<?php foreach ($navigation['dock'] as $entry): ?>
        <a class="k-tab-voce" href="<?= $out(\Wf\Core\Url::to($entry['path'])) ?>"<?= $entry['current'] === null ? '' : ' aria-current="' . $out($entry['current']) . '" data-status="active"' ?>><svg class="k-ico" stroke-width="1.5" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $out($entry['icon']) ?>"/></svg><?= $out($entry['short']) ?></a>
<?php endforeach; ?>
    </div>
</nav>
<?php endif; ?>
<?php $shortcuts = $navigation['shortcuts'] ?? null; ?>
<?php if ($shortcuts !== null): ?>
<?php require __DIR__ . '/shortcuts.php'; ?>
<?php endif; ?>
<?php $palette = $navigation['palette'] ?? null; ?>
<?php if ($palette !== null): ?>
<?php require __DIR__ . '/palette.php'; ?>
<?php endif; ?>
<?php
/* Le regioni a cui si torna dal fondo della pagina: il foglio spegne quella che non serve. */
$shellRegions = [];

if ($navigation['entries'] !== []) {
    $shellRegions[] = ['id' => 'navigation', 'label' => $navigation['regions']['back'], 'where' => 'wide'];
}

if ($navigation['dock'] !== []) {
    $shellRegions[] = ['id' => 'dock', 'label' => $navigation['regions']['back'], 'where' => 'narrow'];
}
$shellRegionsLabel = $navigation['regions']['label'];
?>
<?php if ($beacon !== null): ?>
<div hidden
     data-wf-beacon="<?= $out(\Wf\Core\Url::to($beacon['path'])) ?>"
     data-wf-beacon-base="<?= $out(\Wf\Core\Url::base()) ?>"
     data-wf-beacon-token-field="<?= $out($beacon['tokenField']) ?>"
     data-wf-beacon-path-field="<?= $out($beacon['pathField']) ?>"
     data-wf-beacon-millis-field="<?= $out($beacon['millisField']) ?>"
     data-wf-beacon-width-field="<?= $out($beacon['widthField']) ?>"
     data-wf-beacon-degradations-field="<?= $out($beacon['degradationsField']) ?>"
     data-wf-beacon-blocking-field="<?= $out($beacon['blockingField']) ?>"><input type="hidden" name="<?= $out($beacon['tokenField']) ?>" value="<?= $out($beacon['token']) ?>"></div>
<?php endif; ?>
<?php require __DIR__ . '/speculation.php'; ?>
