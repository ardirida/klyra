<?php
declare(strict_types=1);

/**
 * Due scenari affiancati, con la differenza. Il modulo usa GET senza prova di provenienza: non cambia
 * niente e l'indirizzo del confronto si può conservare.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, heading: string, intro: string, picker: array{action: string, legend: string, fields: string, submit: string}, comparison: string, backLabel: string, backPath: string} $data
 *
 * @markup fields, comparisonCard
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda del confronto è la madre della pagina. */
$mother = static fn (string $card): string => str_replace('class="k-scheda k-ge-scheda"', 'class="k-scheda k-ge-scheda k-ge-madre"', $card);

?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $escape($data['heading']) ?></h1>
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p><?= $escape($data['intro']) ?></p>
    </header>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa" aria-hidden="true"></div>
        <form class="wf-form k-ge-form" method="get" action="<?= $escape(\Wf\Core\Url::to($data['picker']['action'])) ?>">
            <fieldset class="wf-choice">
                <legend class="wf-choice__legend"><?= $escape($data['picker']['legend']) ?></legend>
                <div class="k-ge-form-griglia">
<?= $data['picker']['fields'] ?>
                </div>
                <button class="k-b k-b-principale" type="submit"><?= $escape($data['picker']['submit']) ?></button>
            </fieldset>
        </form>
    </section>
<?php $comparisonCard = \Wf\View\Component::readByRow($mother($data['comparison']), true); ?>
<?= $comparisonCard ?>
    <p class="wf-page__back m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $escape($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
