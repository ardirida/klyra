<?php
declare(strict_types=1);

/**
 * La scheda di quello che scade nei prossimi giorni.
 *
 * @var array{rows: list<array{date: string, day: string, month: string, path: string, title: string, subtitle: string, amount: string, incoming: bool}>, empty: ?string} $card
 */
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php if ($card['rows'] === []): ?>
            <div class="k-vuoto"><div class="k-vuoto-figura" aria-hidden="true"><svg class="k-ico" stroke-width="1.5" focusable="false"><use href="#wf-icon-calendar-empty"/></svg></div><p><?= $out((string) $card['empty']) ?></p></div>
<?php else: ?>
            <ul class="k-righe">
<?php foreach ($card['rows'] as $row): ?>
                <li class="k-riga">
                    <time class="k-giorno" datetime="<?= $out($row['date']) ?>"><b><?= $out($row['day']) ?></b><span><?= $out($row['month']) ?></span></time>
                    <a class="min-w-0! flex! flex-col!" href="<?= $out(\Wf\Core\Url::to($row['path'])) ?>"><span><?= $out($row['title']) ?></span><span class="[font-size:var(--k-a-xs)]! [color:var(--k-ink-2)]! [font-weight:var(--k-w-regular)]!"><?= $out($row['subtitle']) ?></span></a>
                    <span class="k-num<?= $row['incoming'] ? ' [color:var(--k-up)]!' : '' ?>"><?= $out($row['amount']) ?></span>
                </li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
