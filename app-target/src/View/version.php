<?php
declare(strict_types=1);

/**
 * Il codice in servizio, dal manifesto della versione; senza manifesto una riga dice perché.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, caption: string, columns: list<string>, rows: list<array{label: string, value: string}>, absent: ?string, statusLabel: string, statusPath: string, metricsLabel: string, metricsPath: string} $data
 */
$columns = $data['columns'];

$out = (static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
?>
<?php require __DIR__ . '/partials/document.php'; ?>
<body class="wf-body">
<div class="wf-shell k-fondo k-guscio" data-direzione="lastra">
<?php require __DIR__ . '/partials/menu.php'; ?>
<main class="wf-page k-contenuto" id="content">
    <div class="k-ge-pagina">
    <header class="k-ge-testata">
        <h1 class="wf-page__title k-display"><?= $out($data['title']) ?></h1>
        <p><?= $out($data['intro']) ?></p>
    </header>
    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo" id="version-title"><?= $out($data['caption']) ?></h2></div></div>
<?php if ($data['absent'] !== null): ?>
        <p><?= $out($data['absent']) ?></p>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($data['caption']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($columns as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($data['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($columns[0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($columns[1]) ?>"><code><?= $out($row['value']) ?></code></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>
    <div class="k-ge-azioni">
        <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['statusPath'])) ?>"><?= $out($data['statusLabel']) ?></a>
        <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['metricsPath'])) ?>"><?= $out($data['metricsLabel']) ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
