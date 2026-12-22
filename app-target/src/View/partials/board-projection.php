<?php
declare(strict_types=1);

/**
 * La scheda della proiezione: mediana, fascia e punto di arrivo dei prossimi anni.
 *
 * Il punto di arrivo sta sopra il disegno, che si stira e lo deformerebbe.
 *
 * @var array{action: ?array{label: string, path: string}, chart: ?array{width: int, height: int, label: string, grid: list<int|float>, band: string, area: string, line: string, end: array{x: int|float, y: int|float}}, state: ?string, legend: array{middle: string, band: string}, axis: list<string>} $card
 */
$chart = $card['chart'];
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* L'altezza del disegno, in pixel. */
$drawn = 220;
?>
<?php if ($chart !== null): ?>
            <div class="[position:relative]!">
                <svg class="block! [overflow:visible]!" viewBox="0 0 <?= (int) $chart['width'] ?> <?= (int) $chart['height'] ?>" width="100%" height="<?= $drawn ?>" preserveAspectRatio="none" role="img" aria-label="<?= $out($chart['label']) ?>">
                    <defs>
                        <linearGradient id="q-area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--k-brand)" stop-opacity="0.22"/><stop offset="1" stop-color="var(--k-brand)" stop-opacity="0"/></linearGradient>
                        <linearGradient id="q-linea" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="var(--tinta-viola)"/><stop offset="1" stop-color="var(--k-brand)"/></linearGradient>
                    </defs>
<?php foreach ($chart['grid'] as $line): ?>
                    <line x1="0" x2="<?= (int) $chart['width'] ?>" y1="<?= $out((string) $line) ?>" y2="<?= $out((string) $line) ?>" stroke="var(--k-line)" stroke-dasharray="2 5" vector-effect="non-scaling-stroke"/>
<?php endforeach; ?>
                    <path class="k-band [transform-origin:bottom]!" d="<?= $out($chart['area']) ?>" fill="url(#q-area)"/>
                    <path class="k-band" d="<?= $out($chart['band']) ?>" fill="var(--tinta-viola)" opacity="0.18"/>
                    <path class="k-draw" d="<?= $out($chart['line']) ?>" fill="none" stroke="url(#q-linea)" stroke-width="3" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                </svg>
                <span class="k-q-punto [position:absolute]! [width:12px]! [height:12px]! [border-radius:999px]! [background:var(--k-brand)]! [box-shadow:0_0_0_6px_var(--k-brand-soft),0_0_0_2px_var(--k-surface)_inset]!" aria-hidden="true" data-k-x="<?= $out((string) round(100 * (float) $chart['end']['x'] / max(1, (int) $chart['width']), 3)) ?>%" data-k-y="<?= $out((string) round($drawn * (float) $chart['end']['y'] / max(1, (int) $chart['height']), 2)) ?>px"></span>
            </div>
<?php else: ?>
            <div class="[min-height:220px]! flex! flex-col! justify-center! [gap:var(--k-s-3)]! items-start!">
                <p class="k-scheda-riga [max-width:58ch]! m-0!"><?= $out((string) $card['state']) ?></p>
<?php if ($card['action'] !== null): ?>
                <a class="k-b k-b-secondario k-b-sm" href="<?= $out(\Wf\Core\Url::to($card['action']['path'])) ?>"><?= $out($card['action']['label']) ?></a>
<?php endif; ?>
            </div>
<?php endif; ?>
            <div class="flex! flex-wrap! justify-between! [gap:var(--k-s-3)]! [font-size:var(--k-a-xs)]! [color:var(--k-ink-2)]!">
                <p class="flex! m-0 [gap:var(--k-s-4)]!"><span class="inline-flex! items-center! [gap:6px]!"><span class="k-dot [background:var(--k-brand)]!" aria-hidden="true"></span> <?= $out($card['legend']['middle']) ?></span><span class="inline-flex! items-center! [gap:6px]!"><span class="k-dot [background:var(--tinta-viola)]! [opacity:0.35]!" aria-hidden="true"></span> <?= $out($card['legend']['band']) ?></span></p>
                <p class="k-num flex! m-0 [gap:var(--k-s-3)]! [color:var(--k-ink-3)]!" aria-hidden="true">
<?php foreach ($card['axis'] as $tick): ?>
                    <span><?= $out($tick) ?></span>
<?php endforeach; ?>
                </p>
            </div>
