<?php
declare(strict_types=1);

/**
 * Il simulatore di finanziamento, il suo piano e i finanziamenti tenuti da parte.
 *
 * Il simulatore sta in alto e usa GET: non cambia niente e l'indirizzo si può conservare. Il pulsante resta
 * anche con JavaScript, per non rifare la pagina mentre si scrive.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notices: list<string>, quotaText: string, simulator: array{action: string, legend: string, fields: string, submit: string}, plan: ?string, keep: ?string, list: string, more: ?array{label: string, path: string}, advice: string} $data
 *
 * @markup notice, fields, plan, keep, list, advice
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* Le tabelle del calcolo diventano a schede, come nel sistema visivo; la prima è la madre. */
$cardTables = static function (string $cards): string {
    $cards = str_replace(
        ['wf-table wf-table--numeric k-ge-tab-num', 'class="wf-table__grid k-tab"', ' class="k-dx k-su"', ' class="k-dx"'],
        ['wf-table', 'class="wf-table__grid k-tab k-tab-carte k-ge-tabella"', ' class="k-su"', ''],
        $cards,
    );
    $first = strpos($cards, 'class="k-scheda k-ge-scheda"');

    return $first === false ? $cards : substr_replace($cards, 'class="k-scheda k-ge-scheda k-ge-madre"', $first, strlen('class="k-scheda k-ge-scheda"'));
};
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page wf-page--stack k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $escape($data['title']) ?></h1>
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p><?= $escape($data['intro']) ?></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
    <section class="k-scheda k-ge-scheda">
        <form class="wf-form" method="get" action="<?= $escape(\Wf\Core\Url::to($data['simulator']['action'])) ?>">
            <fieldset class="wf-choice k-ge-form">
                <legend class="wf-choice__legend [padding-inline:0]! [font-weight:inherit]!"><?= $escape($data['simulator']['legend']) ?></legend>
                <div class="k-ge-form-griglia">
<?= $data['simulator']['fields'] ?>
                </div>
                <button class="k-b k-b-principale" type="submit"><?= $escape($data['simulator']['submit']) ?></button>
            </fieldset>
        </form>
    </section>
<?php if ($data['plan'] !== null): ?>
<?php $plan = $cardTables($data['plan']); ?>
<?= $plan ?>
<?php endif; ?>
<?php if ($data['keep'] !== null): ?>
<?= $data['keep'] ?>
<?php endif; ?>
    <p class="k-ge-limite m-0"><?= $escape($data['quotaText']) ?></p>
<?= $data['list'] ?>
<?php if ($data['more'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['more']['path'])) ?>"><?= $escape($data['more']['label']) ?></a></p>
<?php endif; ?>
<?= $data['advice'] ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
