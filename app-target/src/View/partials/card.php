<?php
declare(strict_types=1);

/**
 * La scheda: un titolo e il contenuto che gli appartiene.
 *
 * Il titolo esiste sempre, anche quando non si vede.
 *
 * @var array{title: string, level: int, hidden: bool, lead: ?string, body: string, note: ?string, action: ?array{label: string, path: string}, id?: ?string} $component
 *
 * @markup body, noteMarkup
 */
$level = $component['level'] === 3 ? 'h3' : 'h2';
$titleClass = $component['hidden'] ? 'k-scheda-titolo sr-only' : 'k-scheda-titolo';
$id = $component['id'] ?? null;
$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<section class="k-scheda k-ge-scheda"<?= $id === null ? '' : ' id="' . $out($id) . '"' ?>>
    <div class="k-scheda-testa">
        <div class="[min-width:0]!">
            <<?= $level ?> class="<?= $titleClass ?>"><?= $out($component['title']) ?></<?= $level ?>>
<?php if ($component['lead'] !== null): ?>
            <p class="k-scheda-riga"><?= $out($component['lead']) ?></p>
<?php endif; ?>
        </div>
<?php if ($component['action'] !== null): ?>
        <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($component['action']['path'])) ?>"><?= $out($component['action']['label']) ?></a>
<?php endif; ?>
    </div>
    <div class="flex! flex-col! [gap:var(--k-s-4)]! [min-width:0]!">
<?= $component['body'] ?>
    </div>
<?php if ($component['note'] !== null): ?>
<?php $noteMarkup = \Wf\View\Formatter::amounts($out($component['note'])); ?>
    <p class="k-scheda-nota"><?= $noteMarkup ?></p>
<?php endif; ?>
</section>
