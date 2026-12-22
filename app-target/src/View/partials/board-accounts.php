<?php
declare(strict_types=1);

/**
 * La scheda dei conti nel quadro: una riga per conto, la barra del totale e la riga del totale.
 *
 * Le classi delle tinte sono scritte per intero perché il foglio le trova qui.
 *
 * @var array{rows: list<array{name: string, text: string, tone: string, path: string, note?: ?string}>, empty: ?string, bar: list<array{at: float, share: float, tone: string}>, barLabel: string, total: ?array{label: string, text: string}} $card
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$tints = [
    'cyan' => '[background:var(--tinta-ciano)]!',
    'violet' => '[background:var(--tinta-viola)]!',
    'amber' => '[background:var(--tinta-ambra)]!',
    'green' => '[background:var(--tinta-verde)]!',
];
?>
<?php if ($card['rows'] === []): ?>
            <div class="k-vuoto"><div class="k-vuoto-figura" aria-hidden="true"><svg class="k-ico" stroke-width="1.5" focusable="false"><use href="#wf-icon-accounts"/></svg></div><p><?= $out((string) $card['empty']) ?></p></div>
<?php else: ?>
            <ul class="k-righe">
<?php foreach ($card['rows'] as $row): ?>
                <li class="k-riga"><span class="k-dot <?= $tints[$row['tone']] ?? $tints['violet'] ?>" aria-hidden="true"></span><a href="<?= $out(\Wf\Core\Url::to($row['path'])) ?>"><?= $out($row['name']) ?><?php if (($row['note'] ?? null) !== null): ?><span class="k-riga-nota"><?= $out((string) $row['note']) ?></span><?php endif; ?></a><span class="k-num"><?= $out($row['text']) ?></span></li>
<?php endforeach; ?>
            </ul>
            <div class="k-divisa" role="img" aria-label="<?= $out($card['barLabel']) ?>">
<?php foreach ($card['bar'] as $part): ?>
                <span class="<?= $tints[$part['tone']] ?? $tints['violet'] ?> [min-width:4px]!" data-k-flex="<?= $out((string) $part['share']) ?>"></span>
<?php endforeach; ?>
            </div>
<?php if ($card['total'] !== null): ?>
            <p class="k-riga m-0 [border-top:1px_solid_var(--k-line-strong)]! [font-weight:var(--k-w-strong)]!"><span><?= $out($card['total']['label']) ?></span><span class="k-num"><?= $out($card['total']['text']) ?></span></p>
<?php endif; ?>
<?php endif; ?>
