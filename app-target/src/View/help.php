<?php
declare(strict_types=1);

/**
 * La pagina di aiuto: nel guscio per chi è entrato, da sola per gli altri. Il glossario è un elenco di
 * definizioni.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: ?array, intro: string, shortcuts: array{id: string, title: string, text: string, open: string, off: string}, palette: array{title: string, text: string, open: string}, sections: list<array{heading: string, text: string}>, wordsHeading: string, wordsText: string, entries: list<array{term: string, definition: string}>, back: string, backLabel: string, statementLabel: string, statementPath: string} $data
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$inside = $data['navigation'] !== null;
?>
<?php
$script = $inside;
require __DIR__ . '/partials/document.php';
?>
<body class="wf-body<?= $inside ? '' : ' wf-body--centred k-fondo k-fuori' ?>"<?= $inside ? '' : ' data-direzione="lastra"' ?>>
<?php if ($inside): ?>
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel k-contenuto" id="content">
<?php else: ?>
<main class="wf-panel wf-panel--wide k-fuori-colonna">
    <p class="wf-panel__mark k-fuori-logo">
<?php require __DIR__ . '/partials/logo.php'; ?>
    </p>
<?php endif; ?>
    <div class="k-ge-pagina k-ip-stretta">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
<?php foreach ($data['sections'] as $section): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($section['heading']) ?></h2></div></div>
        <p><?= $out($section['text']) ?></p>
    </section>
<?php endforeach; ?>
<?php if ($data['navigation'] !== null): ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['shortcuts']['title']) ?></h2><p class="k-scheda-riga"><?= $out($data['shortcuts']['text']) ?></p></div></div>
        <button class="k-b k-b-quieto" type="button" aria-haspopup="dialog" commandfor="<?= $out($data['shortcuts']['id']) ?>" command="show-modal" data-wf-opens="<?= $out($data['shortcuts']['id']) ?>"><?= $out($data['shortcuts']['open']) ?></button>
        <div hidden data-wf-keys>
            <label class="wf-field__choice-label k-ip-check" for="help-keys-off"><input class="wf-field__check" id="help-keys-off" type="checkbox" data-wf-keys-off> <?= $out($data['shortcuts']['off']) ?></label>
        </div>
    </section>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['palette']['title']) ?></h2><p class="k-scheda-riga"><?= $out($data['palette']['text']) ?></p></div></div>
        <button class="k-b k-b-quieto" type="button" aria-haspopup="dialog" data-wf-palette-open hidden><?= $out($data['palette']['open']) ?></button>
    </section>
<?php endif; ?>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['wordsHeading']) ?></h2><p class="k-scheda-riga"><?= $out($data['wordsText']) ?></p></div></div>
        <dl class="wf-words k-ip-glossario">
<?php foreach ($data['entries'] as $entry): ?>
            <div class="wf-words__entry">
                <dt class="wf-words__term"><?= $out($entry['term']) ?></dt>
                <dd class="wf-words__definition"><?= $out($entry['definition']) ?></dd>
            </div>
<?php endforeach; ?>
        </dl>
    </section>
    <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['statementPath'])) ?>"><?= $out($data['statementLabel']) ?></a></p>
<?php if (!$inside): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['back'])) ?>"><?= $out($data['backLabel']) ?></a></p>
<?php endif; ?>
    </div>
</main>
<?php if ($inside): ?>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/partials/foot.php'; ?>
