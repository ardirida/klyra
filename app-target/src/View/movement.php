<?php
declare(strict_types=1);

/**
 * La scheda di un movimento ricorrente: com'è adesso, il modulo, lo storico dell'importo e i gesti.
 *
 * In fondo i gesti in ordine di costo: lo storico, poi quelli che si disfano, per ultimo quello che non si
 * disfa. Il titolo della finestra non nomina la voce, che finirebbe nella cronologia.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, companion: string, heading: string, continuity: string, notices: list<string>, summary: string, form: ?string, history: string, historyMore: ?array{label: string, path: string}, state: ?string, removal: ?string, backLabel: string, backPath: string, advice: string} $data
 *
 * @markup companion, notice, summaryCard, form, history, stateCard, removalCard, advice
 */

/* Lo script dei comandi che cambiano parola prima della risposta serve solo qui. */
$scripts = ['live'];

$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda con il solo gesto distruttivo prende lo stile del pericolo. */
$danger = static fn (string $card): string => str_contains($card, 'k-b-distruttivo') && !str_contains($card, 'k-b-principale')
    ? (string) preg_replace('/class="k-scheda k-ge-scheda"/', 'class="k-scheda k-ge-scheda k-ge-pericolo"', $card, 1)
    : $card;

/* I due gesti immediati sono comandi secondari larghi quanto la scheda. */
$toggles = static fn (string $card): string => str_replace(
    ['class="k-scheda k-ge-scheda"', '[gap:var(--k-s-4)]!', 'class="k-b k-b-principale"'],
    ['class="k-scheda k-ge-scheda k-ge-stati"', '[gap:var(--k-s-5)]!', 'class="k-b k-b-secondario"'],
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
        <p></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
<?php $summaryCard = \Wf\View\Component::readByRow($data['summary'], false); ?>
<?= $summaryCard ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
<?php endif; ?>
<?= $data['history'] ?>
<?php if ($data['historyMore'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['historyMore']['path'])) ?>"><?= $escape($data['historyMore']['label']) ?></a></p>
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
