<?php
declare(strict_types=1);

/**
 * L'elenco dei movimenti: prima il totale mensile, poi il limite, l'elenco e il modulo.
 *
 * I filtri stanno in due file perché sono domande indipendenti; la fila delle etichette compare solo se ce
 * n'è almeno una.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, notices: list<string>, monthly: string, quotaText: string, filters: string, labels: ?string, views: string, shape: string, applied: string, list: string, more: ?array{label: string, path: string}, form: ?string, importLabel: string, importPath: string, advice: string} $data
 *
 * @markup notice, monthly, filters, labels, views, shape, applied, form, advice
 */

/* Si stampa: il foglio della carta evita righe spezzate fra due fogli. */
$sheets = ['print'];

$escape = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

/* La scheda che apre la pagina è la madre. */
$mother = static fn (string $card): string => str_replace('class="k-scheda k-ge-scheda"', 'class="k-scheda k-ge-scheda k-ge-madre"', $card);

/*
 * Dietro ogni riga una fascia lunga quanto il suo peso sul totale mensile. Con gli importi nascosti non c'è,
 * perché direbbe proprio quello che il velo nasconde.
 */
$weighted = static function (string $list, string $column): string {
    if (preg_match('~<tbody>(.*?)</tbody>~s', $list, $body, PREG_OFFSET_CAPTURE) !== 1) {
        return $list;
    }

    preg_match_all('~<tr(?=[\s>])~', $body[1][0], $rows, PREG_OFFSET_CAPTURE);
    preg_match_all('~data-col="' . preg_quote(htmlspecialchars($column, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), '~') . '"><span class="k-num">([^<]*)</span>~u', $body[1][0], $cells);
    $amounts = [];

    foreach ($cells[1] as $cell) {
        if (preg_match('/[0-9][0-9.]*,[0-9]+/', $cell, $figure) !== 1) {
            return $list;
        }

        $amounts[] = (float) str_replace(['.', ','], ['', '.'], $figure[0]);
    }

    $top = $amounts === [] ? 0.0 : max($amounts);

    if ($top <= 0.0 || count($amounts) !== count($rows[0])) {
        return $list;
    }

    $marked = $body[1][0];

    foreach (array_reverse($rows[0], true) as $index => [, $offset]) {
        $marked = substr_replace($marked, '<tr class="k-gesto-peso" data-k-peso="' . number_format($amounts[$index] / $top, 3, '.', '') . '" data-k-i="' . $index . '"', $offset, 3);
    }

    return substr_replace($list, $marked, $body[1][1], strlen($body[1][0]));
};
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-panel wf-panel--wide k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-panel__title k-display"><?= $escape($data['title']) ?></h1>
<?php require __DIR__ . '/partials/moment.php'; ?>
        <p><?= $escape($data['intro']) ?></p>
    </header>
<?php foreach ($data['notices'] as $notice): ?>
<?= $notice ?>
<?php endforeach; ?>
<?php $monthly = $mother($data['monthly']); ?>
<?= $monthly ?>
    <p class="k-ge-limite m-0"><?= $escape($data['quotaText']) ?></p>
<?= $data['filters'] ?>
    <div class="k-ge-pannello-controlli">
<?php if ($data['labels'] !== null): ?>
<?= $data['labels'] ?>
<?php endif; ?>
<?= $data['views'] ?>
<?= $data['shape'] ?>
<?= $data['applied'] ?>
    </div>
<?php $list = $weighted($data['list'], \Wf\View\Text::catalog(\Wf\View\Preferences::rootAttributes($data['view'])['lang'] ?? \Wf\Core\Language::DEFAULT)['movements.column.share'] ?? ''); ?>
<?= $list ?>
<?php if ($data['more'] !== null): ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['more']['path'])) ?>"><?= $escape($data['more']['label']) ?></a></p>
<?php endif; ?>
<?php if ($data['form'] !== null): ?>
<?= $data['form'] ?>
<?php endif; ?>
    <p class="m-0"><a class="k-collegamento" href="<?= $escape(\Wf\Core\Url::to($data['importPath'])) ?>"><?= $escape($data['importLabel']) ?></a></p>
<?= $data['advice'] ?>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
