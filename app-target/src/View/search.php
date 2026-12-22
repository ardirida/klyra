<?php
declare(strict_types=1);

/**
 * La ricerca unica: il campo, quanti risultati e le schede di conti, movimenti e obiettivi, sempre in
 * quest'ordine. Il testo cercato va nell'indirizzo, senza prova di provenienza.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, form: array{action: string, submit: string, fields: string}, term: ?string, summary: ?string, cards: list<string>} $data
 *
 * @markup fields, card, summary
 */
$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$form = $data['form'];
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
    <section class="k-scheda k-ge-scheda">
        <form class="wf-form k-ge-form" method="get" action="<?= $escape(\Wf\Core\Url::to($form['action'])) ?>" role="search">
<?= $form['fields'] ?>
            <button class="k-b k-b-principale" type="submit"><?= $escape($form['submit']) ?></button>
        </form>
    </section>
<?php if ($data['summary'] !== null): ?>
<?php $summary = \Wf\View\Formatter::numerals($escape($data['summary'])); ?>
    <p class="k-ge-premessa" role="status"><?= $summary ?></p>
<?php endif; ?>
<?php foreach ($data['cards'] as $card): ?>
<?= $card ?>
<?php endforeach; ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
