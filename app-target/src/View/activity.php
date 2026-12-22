<?php
declare(strict_types=1);

/**
 * Il registro delle proprie attività. I filtri stanno sopra l'elenco e vanno nell'indirizzo, senza prova di
 * provenienza perché non cambiano niente.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notices: list<string>, filters: array{action: string, legend: string, submit: string, fields: string}, applied: string, list: string, more: ?array{label: string, path: string}, backLabel: string, backPath: string} $data
 *
 * @markup notice, fields, applied, list
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$filters = $data['filters'];
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page wf-page--stack k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $escape($data['title']) ?></h1>
        <p><?= $escape($data['intro']) ?></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
    <section class="k-scheda k-ge-scheda">
        <form class="wf-form" method="get" action="<?= $escape(\Wf\Core\Url::to($filters['action'])) ?>">
            <fieldset class="wf-choice k-ge-form">
                <legend class="wf-choice__legend k-scheda-titolo [padding-inline:0]!"><?= $escape($filters['legend']) ?></legend>
                <div class="k-ge-form-griglia">
<?= $filters['fields'] ?>
                </div>
                <button class="k-b k-b-principale" type="submit"><?= $escape($filters['submit']) ?></button>
            </fieldset>
        </form>
    </section>
<?php if (trim($data['applied']) !== ''): ?>
    <div class="k-ge-pannello-controlli">
<?= $data['applied'] ?>
    </div>
<?php endif; ?>
<?= $data['list'] ?>
<?php if ($data['more'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['more']['path'])) ?>"><?= $escape($data['more']['label']) ?></a></p>
<?php endif; ?>
    <p class="wf-page__back k-ip-ritorno"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $escape($data['backLabel']) ?></a></p>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
