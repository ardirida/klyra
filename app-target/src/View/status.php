<?php
declare(strict_types=1);

/**
 * Come sta questa installazione: sei tabelle e un blocco tecnico, nell'ordine in cui si guardano davanti a
 * un guasto. Una tabella delle violazioni senza righe diventa una frase.
 *
 * @var array{view: string, title: string, name: string, share: ?array, navigation: array{label: string, skip: string, toggle: string, brand: string, entries: list<array{path: string, label: string, current: ?string}>}, intro: string, tasks: array{title: string, lead: string, columns: list<string>, rows: list<array<string, string>>}, queue: array{title: string, lead: string, columns: list<string>, rows: list<array{label: string, value: string}>}, checks: array{title: string, lead: string, columns: list<string>, rows: list<array<string, string>>}, violations: array{title: string, lead: string, columns: list<string>, rows: list<array<string, string>>, empty: string}, limits: array{title: string, lead: string, columns: list<string>, rows: list<array<string, string>>}, features: array{title: string, lead: string, columns: list<string>, rows: list<array<string, string>>}, slowest: array{title: string, lead: string, empty: ?string, columns: list<string>, facts: list<array{label: string, value: string}>, phaseColumns: list<string>, phases: list<array{label: string, value: string}>}, technical: array{title: string, lead: string, block: string}, metricsLabel: string, metricsPath: string, backLabel: string, backPath: string} $data
 */
$tasks = $data['tasks'];
$queue = $data['queue'];
$checks = $data['checks'];
$violations = $data['violations'];
$limits = $data['limits'];
$features = $data['features'];
$slowest = $data['slowest'];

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
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($tasks['title']) ?></h2><p class="k-scheda-riga"><?= $out($tasks['lead']) ?></p></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($tasks['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($tasks['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($tasks['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($tasks['columns'][0]) ?>"><code><?= $out($row['task']) ?></code></th>
                        <td data-col="<?= $out($tasks['columns'][1]) ?>"><?= $out($row['interval']) ?></td>
                        <td data-col="<?= $out($tasks['columns'][2]) ?>"><?= $out($row['last']) ?></td>
                        <td data-col="<?= $out($tasks['columns'][3]) ?>"><?= $out($row['age']) ?></td>
                        <td data-col="<?= $out($tasks['columns'][4]) ?>"><?= $out($row['outcome']) ?></td>
                        <td data-col="<?= $out($tasks['columns'][5]) ?>"><?= $out($row['volume']) ?></td>
                        <td data-col="<?= $out($tasks['columns'][6]) ?>"><?= $out($row['late']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($queue['title']) ?></h2><p class="k-scheda-riga"><?= $out($queue['lead']) ?></p></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($queue['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($queue['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($queue['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($queue['columns'][0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($queue['columns'][1]) ?>"><?= $out($row['value']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($checks['title']) ?></h2><p class="k-scheda-riga"><?= $out($checks['lead']) ?></p></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($checks['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($checks['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($checks['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($checks['columns'][0]) ?>"><code><?= $out($row['check']) ?></code></th>
                        <td data-col="<?= $out($checks['columns'][1]) ?>"><?= $out($row['divergences']) ?></td>
                        <td data-col="<?= $out($checks['columns'][2]) ?>"><?= $out($row['owners']) ?></td>
                        <td data-col="<?= $out($checks['columns'][3]) ?>"><?= $out($row['checked']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($violations['title']) ?></h2><p class="k-scheda-riga"><?= $out($violations['lead']) ?></p></div></div>
<?php if ($violations['rows'] === []): ?>
        <p><?= $out($violations['empty']) ?></p>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($violations['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($violations['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($violations['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($violations['columns'][0]) ?>"><?= $out($row['directive']) ?></th>
                        <td data-col="<?= $out($violations['columns'][1]) ?>"><?= $out($row['source']) ?></td>
                        <td data-col="<?= $out($violations['columns'][2]) ?>"><?= $out($row['hits']) ?></td>
                        <td data-col="<?= $out($violations['columns'][3]) ?>"><?= $out($row['days']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($limits['title']) ?></h2><p class="k-scheda-riga"><?= $out($limits['lead']) ?></p></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($limits['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($limits['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($limits['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($limits['columns'][0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($limits['columns'][1]) ?>"><?= $out($row['used']) ?></td>
                        <td data-col="<?= $out($limits['columns'][2]) ?>"><?= $out($row['limit']) ?></td>
                        <td data-col="<?= $out($limits['columns'][3]) ?>"><?= $out($row['left']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($features['title']) ?></h2><p class="k-scheda-riga"><?= $out($features['lead']) ?></p></div></div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($features['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($features['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($features['rows'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($features['columns'][0]) ?>"><code><?= $out($row['marker']) ?></code></th>
                        <td data-col="<?= $out($features['columns'][1]) ?>"><?= $out($row['opens']) ?></td>
                        <td data-col="<?= $out($features['columns'][2]) ?>"><?= $out($row['state']) ?></td>
                        <td data-col="<?= $out($features['columns'][3]) ?>"><?= $out($row['safe']) ?></td>
                        <td data-col="<?= $out($features['columns'][4]) ?>"><?= $out($row['expires']) ?></td>
                        <td data-col="<?= $out($features['columns'][5]) ?>"><?= $out($row['expired']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($slowest['title']) ?></h2><p class="k-scheda-riga"><?= $out($slowest['lead']) ?></p></div></div>
<?php if ($slowest['empty'] !== null): ?>
        <p><?= $out($slowest['empty']) ?></p>
<?php else: ?>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption class="sr-only"><?= $out($slowest['title']) ?></caption>
                <thead>
                    <tr>
<?php foreach ($slowest['columns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($slowest['facts'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($slowest['columns'][0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($slowest['columns'][1]) ?>"><?= $out($row['value']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="wf-table">
            <table class="wf-table__grid k-tab k-tab-carte k-ge-tabella">
                <caption><?= $out($slowest['title'] . ': ' . $slowest['phaseColumns'][0] . ', ' . $slowest['phaseColumns'][1]) ?></caption>
                <thead>
                    <tr>
<?php foreach ($slowest['phaseColumns'] as $column): ?>
                        <th scope="col"><?= $out($column) ?></th>
<?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($slowest['phases'] as $row): ?>
                    <tr>
                        <th scope="row" data-col="<?= $out($slowest['phaseColumns'][0]) ?>"><?= $out($row['label']) ?></th>
                        <td data-col="<?= $out($slowest['phaseColumns'][1]) ?>"><?= $out($row['value']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php endif; ?>
    </section>

    <section class="k-scheda k-ge-scheda">
        <div class="k-scheda-testa"><div><h2 class="k-scheda-titolo"><?= $out($data['technical']['title']) ?></h2><p class="k-scheda-riga"><?= $out($data['technical']['lead']) ?></p></div></div>
        <pre class="k-ip-blocco"><code><?= $out($data['technical']['block']) ?></code></pre>
    </section>

    <div class="k-ge-azioni">
        <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['metricsPath'])) ?>"><?= $out($data['metricsLabel']) ?></a>
        <a class="k-collegamento" href="<?= $out(\Wf\Core\Url::to($data['backPath'])) ?>"><?= $out($data['backLabel']) ?></a>
    </div>
    </div>
</main>
<?php require __DIR__ . '/partials/coda.php'; ?>
</div>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
