<?php
declare(strict_types=1);

/**
 * Il quadro: la scheda madre, i quattro indicatori e le schede che li spiegano.
 *
 * La gerarchia la fa la griglia e l'ordine del documento è quello di importanza, uguale per chi guarda e per
 * chi ascolta. Ogni numero ha una riga breve; il resto si apre in una comparsa.
 *
 * @var array{view: string, title: string, name: string, share: ?array<string, mixed>, navigation: array{period?: ?array{label: string, choices: list<array{path: string, label: string, current: bool}>}}, heading: string, intro: string, notices: list<string>, samples: ?array{text: string, label: string, path: string}, hero: array{label: string, major: string, minor: string, glyphs: int, change: ?array{text: string}, trend: ?array{width: int, height: int, path: string, label: string}, share: ?int, rows: list<array{label: string, text: string}>, note: string}, indicators: list<array{label: string, major: ?string, minor: string, glyphs: int, text: string, size: string, change: ?array{text: string, tone: string}, share: ?int, meter: string, note: ?string, detail: ?array{label: string, text: string}}>, cards: list<array{kind: string, name: string, html?: string, chart?: ?array<string, mixed>, id: string, title: string, lead: ?string, figure: ?array{value: string, range: string}, action: ?array{label: string, path: string}, detail: ?array{label: string, html: string}}>} $data
 *
 * @markup notice, html, heroFigure, indicatorFigure, cardHtml, rangeFigure
 */

/* Il quadro si stampa: arriva anche il foglio della carta. */
$sheets = ['print'];

$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$hero = $data['hero'];

/* La scelta del periodo sta nella barra alta; sul telefono la apre la capsula della variazione. */
$period = $data['navigation']['period'] ?? null;

/* La larghezza di ogni scheda per posizione; le classi sono intere perché il foglio le trova qui. */
$spans = ['k-b-largo', 'k-b-stretto', 'k-b-largo', 'k-b-stretto', 'k-b-stretto', 'k-b-largo', 'min-[1100px]:col-span-12'];

/* La freccia della variazione, o il trattino quando il numero resta fermo. */
$direction = static function (string $text): string {
    $first = mb_substr(ltrim($text), 0, 1);

    return match (true) {
        $first === '+' => 'up',
        $first === '-', $first === "\u{2212}" => 'down',
        default => 'flat',
    };
};

/* La capsula di una variazione nei tre toni. */
$capsules = ['up' => 'k-capsule k-capsule-up', 'down' => 'k-capsule k-capsule-down', 'flat' => 'k-capsule [background:var(--k-surface-2)]! [color:var(--k-ink-2)]!'];

/* Il colore della barra di un indicatore. */
$meters = ['brand' => '[background:var(--k-grad-words)]!', 'green' => '[background:var(--k-up)]!'];

/* Un numero grande diviso nelle due misure: parte intera grande, decimali e unità in piccolo. */
$splitFigure = static function (string $major, string $minor): array {
    if (!str_starts_with($minor, ',') && preg_match('/^(.*?)(,\d+)$/u', $major, $parts) === 1) {
        [$major, $minor] = [$parts[1], $parts[2] . ($minor === '%' ? '' : ' ') . $minor];
    }

    return [$major, $minor];
};

$bigFigure = static function (string $major, string $minor) use ($escape, $splitFigure): string {
    [$major, $minor] = $splitFigure($major, $minor);
    $spaced = !str_starts_with($minor, ',');

    return $escape($major) . '<small' . ($spaced ? ' class="[margin-inline-start:0.25em]!"' : '') . '>' . $escape($minor) . '</small>';
};

/* I caratteri di ciascuna misura, perché il foglio stringa il numero quando non entra. */
$figureCells = static function (string $major, string $minor) use ($splitFigure): array {
    [$major, $minor] = $splitFigure($major, $minor);

    return [mb_strlen($major), mb_strlen($minor) + (str_starts_with($minor, ',') || $minor === '' ? 0 : 1)];
};

/* Le cifre di una frase nel carattere dei numeri. */
$figures = static fn (string $text): string => \Wf\View\Formatter::numerals($escape($text));

/* Il posto nella fila delle schede che salgono. */
$order = 0;
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content" tabindex="-1">
<div class="flex! flex-col! [gap:var(--k-s-6)]!">
    <h1 class="sr-only"><?= $escape($data['heading']) ?></h1>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
    <div class="wf-bento k-bento">
        <div class="k-b-madre">
        <section class="k-scheda k-madre k-sale" aria-labelledby="hero-title" data-wf-zone="hero" data-osserva data-k-i="<?= $order++ ?>">
            <h2 class="k-label m-0!" id="hero-title"><?= $escape($hero['label']) ?></h2>
            <p class="k-madre-numero m-0" data-wf-glyphs="<?= (int) $hero['glyphs'] ?>"><?php [$heroBig, $heroSmall] = $figureCells($hero['major'], $hero['minor']); ?><span class="k-num k-q-grande" data-k-cifre="<?= (int) $heroBig ?>" data-k-cifre-piccole="<?= (int) $heroSmall ?>"><?php $heroFigure = $bigFigure($hero['major'], $hero['minor']); ?><?= $heroFigure ?></span></p>
<?php if ($hero['change'] !== null || $hero['trend'] !== null): ?>
            <div class="flex! items-center! [gap:var(--k-s-4)]! flex-wrap!">
<?php if ($hero['change'] !== null && $period !== null): ?>
                <div class="k-ancora">
                    <button class="k-capsule k-capsule-on-brand" type="button" popovertarget="period-choices" aria-controls="period-choices"><svg width="14" height="14" stroke-width="2.25" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $escape($direction($hero['change']['text'])) ?>"/></svg><span class="k-num"><?= $escape($hero['change']['text']) ?></span><span class="sr-only"> <?= $escape($period['label']) ?></span></button>
                    <div class="k-comparsa" id="period-choices" popover="auto" role="group" aria-labelledby="period-choices-title" data-k-lato="sinistra">
                        <p class="k-comparsa-titolo" id="period-choices-title"><?= $escape($period['label']) ?></p>
                        <div class="[padding:0_var(--k-s-2)_var(--k-s-2)]!">
                            <ul class="k-seg">
<?php foreach ($period['choices'] as $choice): ?>
                                <li class="contents"><a href="<?= $escape(\Wf\Core\Url::to($choice['path'])) ?>"<?= $choice['current'] ? ' aria-current="page"' : '' ?>><?= $escape($choice['label']) ?></a></li>
<?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
<?php elseif ($hero['change'] !== null): ?>
                <p class="k-capsule k-capsule-on-brand m-0"><svg width="14" height="14" stroke-width="2.25" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $escape($direction($hero['change']['text'])) ?>"/></svg><span class="k-num"><?= $escape($hero['change']['text']) ?></span></p>
<?php endif; ?>
<?php if ($hero['trend'] !== null): ?>
                <svg class="[overflow:visible]! block! flex-1! [min-width:80px]!" viewBox="0 0 <?= $escape((string) $hero['trend']['width']) ?> <?= $escape((string) $hero['trend']['height']) ?>" width="100%" height="44" preserveAspectRatio="none" role="img" aria-label="<?= $escape($hero['trend']['label']) ?>"><path d="<?= $escape($hero['trend']['path'] . ' L' . $hero['trend']['width'] . ' ' . $hero['trend']['height'] . ' L0 ' . $hero['trend']['height'] . ' Z') ?>" fill="currentColor" opacity="0.14"/><path class="k-draw" d="<?= $escape($hero['trend']['path']) ?>" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>
<?php endif; ?>
            </div>
<?php endif; ?>
            <div class="[margin-top:auto]! flex! flex-col! [gap:var(--k-s-3)]!">
<?php if ($hero['share'] !== null): ?>
                <div class="k-divisa" role="img" aria-label="<?= $escape($hero['rows'][0]['label']) ?>: <?= $escape((string) $hero['share']) ?>%"><span class="[background:var(--k-brand-ink)]!" data-k-flex="<?= $escape((string) $hero['share']) ?>"></span><span class="[background:var(--k-on-brand-soft)]!" data-k-flex="<?= $escape((string) (100 - $hero['share'])) ?>"></span></div>
<?php endif; ?>
                <ul class="grid! [gap:var(--k-s-1)]! [font-size:var(--k-a-sm)]!">
<?php foreach ($hero['rows'] as $index => $row): ?>
                    <li class="flex! items-center! [gap:var(--k-s-2)]!"><span class="k-dot <?= $index === 0 ? '[background:var(--k-brand-ink)]!' : '[background:var(--k-on-brand-soft)]!' ?>" aria-hidden="true"></span><span class="[color:var(--k-brand-ink-2)]!"><?= $escape($row['label']) ?></span><span class="[margin-inline-start:auto]! [font-weight:var(--k-w-num)]!"><span class="k-num"><?= $escape($row['text']) ?></span></span></li>
<?php endforeach; ?>
                </ul>
            </div>
            <p class="sr-only"><?= $escape($hero['note']) ?></p>
        </section>
        </div>
        <div class="k-indicatori k-b-ind">
<?php foreach ($data['indicators'] as $number => $indicator): ?>
        <section class="k-scheda k-ind k-sale" aria-labelledby="indicator-<?= (int) $number ?>" data-wf-zone="indicator" data-osserva data-k-i="<?= $order++ ?>">
            <div class="k-scheda-titolo"><h2 id="indicator-<?= (int) $number ?>"><?= $escape($indicator['label']) ?></h2><?php if ($indicator['detail'] !== null): ?><span class="k-ancora"><button class="k-i" type="button" popovertarget="indicator-<?= (int) $number ?>-detail" aria-controls="indicator-<?= (int) $number ?>-detail"><svg width="15" height="15" stroke-width="1.75" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg><span class="sr-only"><?= $escape($indicator['detail']['label']) ?></span></button><span class="k-comparsa" id="indicator-<?= (int) $number ?>-detail" popover="auto" data-k-lato="sinistra"><span class="k-comparsa-testo block [padding-top:var(--k-s-3)]!"><?= $escape($indicator['detail']['text']) ?></span></span></span><?php endif; ?></div>
<?php if ($indicator['major'] === null): ?>
            <div class="k-ind-numero"><p class="m-0 [font-size:var(--k-a-title)]! [font-weight:var(--k-w-strong)]! [letter-spacing:-0.02em]! [color:var(--k-ink-2)]!"><?= $escape($indicator['text']) ?></p></div>
<?php else: ?>
            <p class="k-ind-numero m-0" data-wf-glyphs="<?= (int) $indicator['glyphs'] ?>"><?php [$indicatorBig, $indicatorSmall] = $figureCells($indicator['major'], $indicator['minor']); ?><span class="k-num k-q-grande" data-k-cifre="<?= (int) $indicatorBig ?>" data-k-cifre-piccole="<?= (int) $indicatorSmall ?>"><?php $indicatorFigure = $bigFigure($indicator['major'], $indicator['minor']); ?><?= $indicatorFigure ?></span></p>
<?php endif; ?>
<?php if ($indicator['change'] !== null): ?>
            <div><p class="<?= $capsules[$indicator['change']['tone']] ?? $capsules['flat'] ?> m-0"><svg width="14" height="14" stroke-width="2.25" aria-hidden="true" focusable="false"><use href="#wf-icon-<?= $escape(array_key_exists($indicator['change']['tone'], $capsules) ? $indicator['change']['tone'] : 'flat') ?>"/></svg><span class="k-num"><?= $escape($indicator['change']['text']) ?></span></p></div>
<?php endif; ?>
<?php if ($indicator['share'] !== null): ?>
            <div class="k-progress" role="img" aria-label="<?= $escape($indicator['text']) ?>"><span class="k-draw-x <?= $meters[$indicator['meter']] ?? $meters['brand'] ?>" data-k-v="<?= $escape((string) $indicator['share']) ?>%"></span></div>
<?php endif; ?>
<?php if ($indicator['note'] !== null): ?>
            <p class="k-scheda-nota"><?= $escape($indicator['note']) ?></p>
<?php endif; ?>
        </section>
<?php endforeach; ?>
        </div>
<?php foreach ($data['cards'] as $position => $card): $span = $spans[$position] ?? $spans[6]; ?>
<?php if ($card['kind'] === 'html'): ?>
        <div class="<?= $span ?> k-sale grid" data-wf-zone="<?= $escape($card['name']) ?>" data-osserva data-k-i="<?= $order++ ?>">
<?php
            /* Le schede composte per le pagine di gestione prendono la forma delle schede del quadro. */
            $cardHtml = str_replace(['class="k-scheda k-ge-scheda"', ' k-ge-tab-num"'], ['class="k-scheda"', '"'], $card['html'] ?? '');
?>
<?= $cardHtml ?>
        </div>
<?php else: ?>
        <section class="k-scheda k-sale <?= $span ?>" id="<?= $escape($card['id']) ?>" aria-labelledby="<?= $escape($card['id']) ?>-title" data-wf-zone="<?= $escape($card['name']) ?>" data-osserva data-k-i="<?= $order++ ?>">
<?php $opens = $card['detail'] !== null && $card['action'] !== null && str_starts_with($card['action']['path'], '#'); ?>
<?php /* La proiezione che non si disegna porta il comando dentro la scheda. */ $headed = !($card['kind'] === 'projection' && ($card['chart'] ?? null) === null); ?>
            <div class="k-scheda-testa">
                <div class="min-w-0!">
                    <div class="k-scheda-titolo"><h2 id="<?= $escape($card['id']) ?>-title"><?= $escape($card['title']) ?></h2><?php if ($card['detail'] !== null && !$opens): ?><button class="k-i" type="button" popovertarget="<?= $escape($card['id']) ?>-more" aria-controls="<?= $escape($card['id']) ?>-more"><svg width="15" height="15" stroke-width="1.75" aria-hidden="true" focusable="false"><use href="#wf-icon-info"/></svg><span class="sr-only"><?= $escape($card['detail']['label']) ?></span></button><?php endif; ?></div>
<?php if ($card['lead'] !== null): ?>
                    <p class="k-scheda-riga"><?= $escape($card['lead']) ?></p>
<?php endif; ?>
                </div>
<?php if ($card['figure'] !== null): ?>
                <p class="m-0 text-end! [flex:none]!"><span class="block [font-size:var(--k-a-title)]! [font-weight:var(--k-w-num)]! [letter-spacing:-0.03em]!"><span class="k-num"><?= $escape($card['figure']['value']) ?></span></span><span class="block [font-size:var(--k-a-xs)]! [color:var(--k-ink-2)]!"><?php $rangeFigure = $figures($card['figure']['range']); ?><?= $rangeFigure ?></span></p>
<?php endif; ?>
<?php if ($opens): ?>
                <button class="k-collegamento" type="button" popovertarget="<?= $escape($card['id']) ?>-more" aria-controls="<?= $escape($card['id']) ?>-more"><?= $escape($card['action']['label']) ?></button>
<?php elseif ($card['action'] !== null && $headed): ?>
                <a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($card['action']['path'])) ?>"><?= $escape($card['action']['label']) ?></a>
<?php endif; ?>
            </div>
<?php if ($card['kind'] === 'projection'): ?>
<?php require __DIR__ . '/partials/board-projection.php'; ?>
<?php elseif ($card['kind'] === 'accounts'): ?>
<?php require __DIR__ . '/partials/board-accounts.php'; ?>
<?php elseif ($card['kind'] === 'rule'): ?>
<?php require __DIR__ . '/partials/board-rule.php'; ?>
<?php elseif ($card['kind'] === 'upcoming'): ?>
<?php require __DIR__ . '/partials/board-upcoming.php'; ?>
<?php endif; ?>
<?php if ($card['detail'] !== null): ?>
            <div class="k-finestra" id="<?= $escape($card['id']) ?>-more" popover="auto" aria-labelledby="<?= $escape($card['id']) ?>-more-title">
                <div class="k-finestra-corpo">
                    <div><p class="m-0 [font-size:var(--k-a-title)]! [font-weight:var(--k-w-strong)]! [letter-spacing:-0.02em]!" id="<?= $escape($card['id']) ?>-more-title"><?= $escape($card['detail']['label']) ?></p></div>
<?= $card['detail']['html'] ?>
                </div>
            </div>
<?php endif; ?>
        </section>
<?php endif; ?>
<?php endforeach; ?>
    </div>
    <footer class="flex! flex-col! [gap:var(--k-s-3)]!">
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p class="k-scheda-nota [max-width:80ch]!"><?= $escape($data['intro']) ?></p>
<?php if ($data['samples'] !== null): ?>
        <p class="k-scheda-nota [max-width:80ch]!"><?= $escape($data['samples']['text']) ?> <a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['samples']['path'])) ?>"><?= $escape($data['samples']['label']) ?></a></p>
<?php endif; ?>
    </footer>
</div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
