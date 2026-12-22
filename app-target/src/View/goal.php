<?php
declare(strict_types=1);

/**
 * La scheda di un obiettivo: la stima in cima, le tre rate, poi il modulo. I gesti che lo chiudono stanno in
 * fondo, la cancellazione per ultima. Il titolo della finestra non nomina la voce, che finirebbe nella cronologia.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, companion: string, heading: string, continuity: string, notices: list<string>, forecast: string, effort: string, summary: string, form: ?string, state: ?string, removal: ?string, backLabel: string, backPath: string, advice: string} $data
 *
 * @markup companion, notice, forecast, effort, summaryCard, form, stateCard, removalCard, advice
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda con il solo gesto distruttivo prende lo stile del pericolo. */
$danger = static fn (string $card): string => str_contains($card, 'k-b-distruttivo') && !str_contains($card, 'k-b-principale')
    ? (string) preg_replace('/class="k-scheda k-ge-scheda"/', 'class="k-scheda k-ge-scheda k-ge-pericolo"', $card, 1)
    : $card;

/* I gesti che cambiano lo stato sono comandi secondari. */
$toggles = static fn (string $card): string => str_replace(
    ['class="flex! flex-col! [gap:var(--k-s-4)]! [min-width:0]!"', 'class="k-b k-b-principale"'],
    ['class="k-ge-azioni"', 'class="k-b k-b-secondario"'],
    $card,
);
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<div class="wf-pair k-contenuto k-ge-dettaglio">
<?= $data['companion'] ?>
<main class="wf-panel k-ge-pagina" id="content">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display" data-wf-continuity="<?= $escape($data['continuity']) ?>"><?= $escape($data['heading']) ?></h1>
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
<?= $data['forecast'] ?>
<?= $data['effort'] ?>
<?php $summaryCard = \Wf\View\Component::readByRow($data['summary'], false); ?>
<?= $summaryCard ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
<?php endif; ?>
<?php if ($data['state'] !== null): ?>
<?php $stateCard = $toggles($danger($data['state'])); ?>
<?= $stateCard ?>
<?php endif; ?>
<?php if ($data['removal'] !== null): ?>
<?php $removalCard = $danger($data['removal']); ?>
<?= $removalCard ?>
<?php endif; ?>
<?= $data['advice'] ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $escape($data['backLabel']) ?></a></p>
</main>
</div>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
