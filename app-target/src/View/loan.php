<?php
declare(strict_types=1);

/**
 * La scheda di un finanziamento: il piano in cima, poi il modulo, la cancellazione per ultima. Il titolo della
 * finestra non nomina la voce, che finirebbe nella cronologia.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, companion: string, heading: string, continuity: string, notices: list<string>, plan: string, summary: string, instalment: string, form: ?string, removal: ?string, backLabel: string, backPath: string, advice: string} $data
 *
 * @markup companion, notice, plan, summaryCard, instalment, form, removalCard, advice
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* Le tabelle del piano diventano a schede, come nel sistema visivo; la prima scheda è la madre. */
$cardTables = static function (string $cards): string {
    $cards = str_replace(
        ['wf-table wf-table--numeric k-ge-tab-num', 'class="wf-table__grid k-tab"', ' class="k-dx k-su"', ' class="k-dx"'],
        ['wf-table', 'class="wf-table__grid k-tab k-tab-carte k-ge-tabella"', ' class="k-su"', ''],
        $cards,
    );
    $first = strpos($cards, 'class="k-scheda k-ge-scheda"');
    $cards = $first === false ? $cards : substr_replace($cards, 'class="k-scheda k-ge-scheda k-ge-madre"', $first, strlen('class="k-scheda k-ge-scheda"'));

    $opening = strpos($cards, '<section');
    $second = $opening === false ? false : strpos($cards, '<section', $opening + 1);

    return $second === false
        ? \Wf\View\Component::readByRow($cards, false)
        : \Wf\View\Component::readByRow(substr($cards, 0, $second), false) . substr($cards, $second);
};

/* La scheda con il solo gesto distruttivo prende lo stile del pericolo. */
$danger = static fn (string $card): string => str_contains($card, 'k-b-distruttivo') && !str_contains($card, 'k-b-principale')
    ? (string) preg_replace('/class="k-scheda k-ge-scheda"/', 'class="k-scheda k-ge-scheda k-ge-pericolo"', $card, 1)
    : $card;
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
<?php $plan = $cardTables($data['plan']); ?>
<?= $plan ?>
<?php $summaryCard = \Wf\View\Component::readByRow($data['summary'], false); ?>
<?= $summaryCard ?>
<?php $instalment = $data['instalment']; ?>
<?= $instalment ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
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
