<?php
declare(strict_types=1);

/**
 * Le misure aggregate: l'insieme, le rotte, il browser, poi il confronto fra due revisioni. Un blocco vuoto
 * dice perché. Il confronto va nell'indirizzo.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, window: string, summary: array{title: string, lead: string, table: string}, routes: array{title: string, lead: string, table: ?string, empty: ?string}, paints: array{title: string, lead: string, table: ?string, empty: ?string}, degradations: array{title: string, lead: string, table: ?string, empty: ?string}, comparison: array{title: string, lead: string, action: string, legend: string, submit: string, fields: string, table: ?string, empty: ?string}, backLabel: string, backPath: string} $data
 *
 * @markup fields, summaryTable, routesTable, paintsTable, degradationsTable, comparisonTable
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$comparison = $data['comparison'];
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $escape($data['title']) ?></h1>
        <p><?= $escape($data['intro']) ?></p>
    </header>
    <p class="k-ge-premessa"><?= $escape($data['window']) ?></p>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $escape($data['summary']['title']) ?></h2><p class="k-scheda-riga"><?= $escape($data['summary']['lead']) ?></p></div></div>
<?php $summaryTable = \Wf\View\Component::readByRow($data['summary']['table'], false); ?>
<?= $summaryTable ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $escape($data['routes']['title']) ?></h2><p class="k-scheda-riga"><?= $escape($data['routes']['lead']) ?></p></div></div>
<?php if ($data['routes']['table'] !== null): ?>
<?php $routesTable = \Wf\View\Component::readByRow($data['routes']['table'], false); ?>
<?= $routesTable ?>
<?php else: ?>
        <p><?= $escape((string) $data['routes']['empty']) ?></p>
<?php endif; ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $escape($data['paints']['title']) ?></h2><p class="k-scheda-riga"><?= $escape($data['paints']['lead']) ?></p></div></div>
<?php if ($data['paints']['table'] !== null): ?>
<?php $paintsTable = \Wf\View\Component::readByRow($data['paints']['table'], false); ?>
<?= $paintsTable ?>
<?php else: ?>
        <p><?= $escape((string) $data['paints']['empty']) ?></p>
<?php endif; ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $escape($data['degradations']['title']) ?></h2><p class="k-scheda-riga"><?= $escape($data['degradations']['lead']) ?></p></div></div>
<?php if ($data['degradations']['table'] !== null): ?>
<?php $degradationsTable = \Wf\View\Component::readByRow($data['degradations']['table'], false); ?>
<?= $degradationsTable ?>
<?php else: ?>
        <p><?= $escape((string) $data['degradations']['empty']) ?></p>
<?php endif; ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $escape($comparison['title']) ?></h2><p class="k-scheda-riga"><?= $escape($comparison['lead']) ?></p></div></div>
        <form class="wf-form k-ge-form" method="get" action="<?= $escape(\Wf\Core\Url::to($comparison['action'])) ?>">
            <fieldset class="wf-choice">
                <legend class="wf-choice__legend"><?= $escape($comparison['legend']) ?></legend>
                <div class="k-ge-form-griglia">
<?= $comparison['fields'] ?>
                </div>
                <button class="k-b k-b-principale" type="submit"><?= $escape($comparison['submit']) ?></button>
            </fieldset>
        </form>
<?php if ($comparison['table'] !== null): ?>
<?php $comparisonTable = \Wf\View\Component::readByRow($comparison['table'], false); ?>
<?= $comparisonTable ?>
<?php else: ?>
        <p><?= $escape((string) $comparison['empty']) ?></p>
<?php endif; ?>
    </section>

    <p class="wf-page__back m-0"><a class="k-collegamento k-ip-ritorno" href="<?= $escape(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $escape($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
