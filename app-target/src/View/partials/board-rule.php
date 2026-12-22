<?php
declare(strict_types=1);

/**
 * La scheda che divide quello che entra fra necessità, desideri e risparmi.
 *
 * @var array{table: ?array{caption: string, columns: list<string>, rows: list<array{name: string, amount: string, share: string, target: string, status: string, tone: string}>}, empty: ?string, bar: list<array{at: float, share: float, tone: string}>, ticks: list<array{at: string, label: string}>, barLabel: string, legend: list<array{label: string, text: string, tone: string}>, reading: ?string} $card
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$tints = [
    'cyan' => '[background:var(--tinta-ciano)]!',
    'violet' => '[background:var(--tinta-viola)]!',
    'amber' => '[background:var(--tinta-ambra)]!',
    'green' => '[background:var(--tinta-verde)]!',
    'greenSoft' => '[background:var(--tinta-verde-tenue)]!',
];
$pills = ['up' => 'k-capsule k-esito-cap k-capsule-up', 'down' => 'k-capsule k-esito-cap k-capsule-down', 'flat' => 'k-capsule k-esito-cap [background:var(--k-surface-2)]! [color:var(--k-ink-2)]!'];
?>
<?php if ($card['table'] === null): ?>
            <div class="k-vuoto"><div class="k-vuoto-figura" aria-hidden="true"><svg class="k-ico" stroke-width="1.5" focusable="false"><use href="#wf-icon-pie"/></svg></div><p><?= $out((string) $card['empty']) ?></p></div>
<?php else: ?>
            <div class="k-regola">
                <div class="k-divisa [height:28px]!" role="img" aria-label="<?= $out($card['barLabel']) ?>">
<?php foreach ($card['bar'] as $part): ?>
                    <span class="k-draw-x <?= $tints[$part['tone']] ?? $tints['violet'] ?> [min-width:6px]! [border-radius:var(--k-r-chip)]!" data-k-flex="<?= $out((string) $part['share']) ?>"></span>
<?php endforeach; ?>
                </div>
                <div class="k-regola-tacche" aria-hidden="true">
<?php foreach ($card['ticks'] as $tick): ?>
                    <span class="k-regola-tacca" data-k-v="<?= $out($tick['at']) ?>"><span class="k-num"><?= $out($tick['label']) ?></span></span>
<?php endforeach; ?>
                </div>
            </div>
            <ul class="grid! [grid-template-columns:repeat(auto-fit,minmax(128px,1fr))]! [gap:var(--k-s-3)]!">
<?php foreach ($card['legend'] as $key): ?>
                <li class="flex! flex-col! [gap:2px]! [font-size:var(--k-a-sm)]!"><span class="inline-flex! items-center! [gap:6px]! [color:var(--k-ink-2)]!"><span class="k-dot <?= $tints[$key['tone']] ?? $tints['violet'] ?>" aria-hidden="true"></span> <?= $out($key['label']) ?></span><span class="[font-size:var(--k-a-h2)]! [font-weight:var(--k-w-num)]!"><span class="k-num"><?= $out($key['text']) ?></span></span></li>
<?php endforeach; ?>
            </ul>
            <div>
                <table class="k-tab k-tab-carte">
                    <caption class="sr-only"><?= $out($card['table']['caption']) ?></caption>
                    <thead>
                        <tr>
<?php foreach ($card['table']['columns'] as $column => $label): ?>
                            <th scope="col"<?= $column === 0 ? '' : ' class="[text-align:end]!"' ?>><?= $out($label) ?></th>
<?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
<?php foreach ($card['table']['rows'] as $row): ?>
                        <tr>
                            <th class="[font-weight:var(--k-w-strong)]!" scope="row"><?= $out($row['name']) ?></th>
                            <td class="k-dx k-cella-etichettata"><span class="k-cella-etichetta" aria-hidden="true"><?= $out($card['table']['columns'][1]) ?></span><span class="k-num"><?= $out($row['amount']) ?></span></td>
                            <td class="k-dx k-cella-etichettata"><span class="k-cella-etichetta" aria-hidden="true"><?= $out($card['table']['columns'][2]) ?></span><?= $out($row['share']) ?></td>
                            <td class="k-dx k-cella-etichettata"><span class="k-cella-etichetta" aria-hidden="true"><?= $out($card['table']['columns'][3]) ?></span><?= $out($row['target']) ?></td>
                            <td class="k-dx k-cella-etichettata"><span class="k-cella-etichetta" aria-hidden="true"><?= $out($card['table']['columns'][4] ?? '') ?></span><span class="<?= $pills[$row['tone']] ?? $pills['flat'] ?>"><?= $out($row['status']) ?></span></td>
                        </tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </div>
<?php if ($card['reading'] !== null): ?>
            <p class="k-regola-lettura"><?= $out($card['reading']) ?></p>
<?php endif; ?>
<?php endif; ?>
