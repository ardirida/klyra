<?php
declare(strict_types=1);

namespace Wf\Http;

use Throwable;
use Wf\Core\ForbiddenError;
use Wf\Core\NotFoundError;
use Wf\Core\Logger;
use Wf\Core\Release;
use Wf\Core\Response;
use Wf\Core\Router;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\Metrics as MetricStore;
use Wf\Domain\CalendarDate;
use Wf\Domain\Metric;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * Le misure di prestazione del prodotto.
 *
 * Il confronto è fra due revisioni sulla stessa finestra mobile. Nessun contatore nomina una persona.
 */
final class Metrics
{
    /** Il nome con cui il rilievo del browser dice se è stato contato. */
    public const RECORDED = 'recorded';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Conta una richiesta appena servita; un contatore che fallisce lascia una riga nel registro tecnico. */
    public static function record(Context $context, string $route, int $status, int $millis, int $statements = 0): void
    {
        try {
            $store = new MetricStore($context->database(), $context->logger());
            $release = $context->release();

            $store->add(
                [
                    'day' => CalendarDate::today($context->now()),
                    'measure' => Metric::REQUEST,
                    'route' => $route,
                    'revision' => $release instanceof Release ? $release->revision : '',
                    'outcome' => Metric::outcomeOf($status),
                    'device' => Metric::UNKNOWN,
                ],
                $millis,
                1,
                $statements,
            );
        } catch (Throwable $failure) {
            $context->logger()->write(
                Logger::ERROR,
                'metrics.count',
                'failure',
                'Richiesta non contata: ' . $failure->getMessage(),
            );
        }
    }

    /** La pagina delle misure. */
    public function show(): Response
    {
        if (!$this->context->operator()) {
            throw new NotFoundError('Pagina delle misure chiesta da chi non tiene su l\'installazione.');
        }
        $this->context->streamHead();

        $to = CalendarDate::today($this->context->now());
        $from = CalendarDate::today(
            $this->context->now() - (MetricStore::DEFAULT_WINDOW_DAYS - 1) * Metric::DAY_SECONDS,
        );

        $store = new MetricStore($this->context->database(), $this->context->logger());
        $requests = $store->window(Metric::REQUEST, $from, $to);
        $revisions = $store->revisions($from, $to);
        $sides = $this->sides($revisions);

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/metrics.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('metrics.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('metrics.intro'),
            'window' => $this->context->text('metrics.window', [
                'from' => Formatter::date($from) ?? $from,
                'to' => Formatter::date($to) ?? $to,
                'days' => (string) MetricStore::DEFAULT_WINDOW_DAYS,
            ]),
            'summary' => $this->summaryBlock($requests, $store->observedDays(Metric::REQUEST, $from, $to)),
            'routes' => $this->routesBlock($requests),
            'paints' => $this->paintsBlock($store->paints($from, $to)),
            'degradations' => $this->degradationsBlock($store->degradations($from, $to)),
            'comparison' => $this->comparisonBlock($store, $from, $to, $revisions, $sides),
            'backLabel' => $this->context->text('metrics.back'),
            'backPath' => Routes::DIAGNOSTICS,
        ]));
    }

    /** Il rilievo del browser, con il percorso risolto sulla tabella delle rotte. */
    public function report(): Response
    {
        if ($this->context->identity() === null) {
            throw new ForbiddenError('Rilievo consegnato senza identità.');
        }

        $asked = $this->context->form(Routes::MEASURED_PATH);
        $millis = $this->number(Routes::MEASURED_MILLIS);
        $blocked = $this->number(Routes::BLOCKED_MILLIS);
        $degradations = Metric::degradations($this->number(Routes::DEGRADATIONS));
        $route = $asked === null || $asked === ''
            ? null
            : Router::resolve($this->context->routes(), 'GET', Router::path($asked));

        if ($route === null || ($millis === null && $degradations === 0)) {
            return Response::json(Response::STATUS_OK, [self::RECORDED => false]);
        }

        $store = new MetricStore($this->context->database(), $this->context->logger());
        $served = [
            'day' => CalendarDate::today($this->context->now()),
            'route' => (string) $route['path'],
            'revision' => $this->revision(),
            'outcome' => Metric::SERVED,
            'device' => Metric::deviceOf($this->number(Routes::SCREEN_WIDTH)),
        ];

        if ($millis !== null) {
            $store->add(['measure' => Metric::PAINT] + $served, $millis);

            if ($blocked !== null) {
                $store->add(['measure' => Metric::LONG_TASK] + $served, $blocked);
            }
        }

        if ($degradations > 0) {
            $store->add(['measure' => Metric::DEGRADE] + $served, 0, $degradations);
        }

        return Response::json(Response::STATUS_OK, [self::RECORDED => true]);
    }

    /**
     * Conta le risposte della catena di cache, una riga per livello. Se la catena non è stata usata non scrive niente.
     *
     * @param array<string, int> $answers nome del livello, oppure `computed`, verso quante risposte ha dato
     */
    public static function cache(Context $context, string $route, array $answers): void
    {
        if ($answers === []) {
            return;
        }

        try {
            $store = new MetricStore($context->database(), $context->logger());
            $release = $context->release();
            $day = CalendarDate::today($context->now());
            $revision = $release instanceof Release ? $release->revision : '';

            foreach ($answers as $level => $hits) {
                $store->add([
                    'day' => $day,
                    'measure' => Metric::CACHE,
                    'route' => $route,
                    'revision' => $revision,
                    'outcome' => $level,
                    'device' => Metric::UNKNOWN,
                ], 0, $hits);
            }
        } catch (Throwable $failure) {
            $context->logger()->write(
                Logger::ERROR,
                'metrics.cache',
                'failure',
                'Risposte della cache non contate: ' . $failure->getMessage(),
            );
        }
    }

    /**
     * Le quattro grandezze sull'intera finestra. La saturazione divide per i giorni misurati.
     *
     * @param list<array{route: string, outcome: string, band: int, hits: int, total_millis: int}> $rows
     * @return array<string, mixed>
     */
    private function summaryBlock(array $rows, int $days): array
    {
        $totals = $this->totals($rows);
        $absent = $this->context->text('metrics.none');
        $occupancy = Metric::occupancyPerMille(
            $totals['millis'],
            $this->context->config()->number(ConfigSchema::APP_WORKERS),
            $days * Metric::DAY_SECONDS,
        );

        return [
            'title' => $this->context->text('metrics.summary.title'),
            'lead' => $this->context->text('metrics.summary.lead'),
            'table' => Component::render(Component::TABLE, [
                'caption' => $this->context->text('metrics.summary.caption'),
                'captionHidden' => false,
                'numeric' => true,
                'columns' => [
                    ['label' => $this->context->text('metrics.column.fact'), 'numeric' => false],
                    ['label' => $this->context->text('metrics.column.value'), 'numeric' => true],
                ],
                'rows' => array_merge(
                    [
                        $this->factRow('volume', Formatter::number($totals['hits'])),
                        $this->factRow('refusals', $this->share($totals['refused'], $totals['hits'], $absent)),
                        $this->factRow('failures', $this->share($totals['failed'], $totals['hits'], $absent)),
                    ],
                    $this->percentileRows((array) $totals['bands'], $absent),
                    [
                        $this->factRow('occupancy', $occupancy === null
                            ? $absent
                            : $this->context->text('metrics.percent', [
                                'value' => Formatter::number($occupancy, 1),
                            ])),
                    ],
                ),
            ]),
        ];
    }

    /**
     * Una riga per percentile dichiarato, dagli stessi conteggi per fascia.
     *
     * @param array<int, int> $bands estremo inferiore della fascia verso quante misure ci sono cadute
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function percentileRows(array $bands, string $absent): array
    {
        $rows = [];

        foreach (Metric::SUMMARY_PERCENTILES as $percentile) {
            $rows[] = ['cells' => [
                $this->context->text('metrics.fact.percentile', [
                    'percentile' => (string) $percentile,
                ]),
                $this->bandText(Metric::percentileBand($bands, $percentile), $absent),
            ], 'current' => false];
        }

        return $rows;
    }

    /**
     * Una riga per rotta, dal volume più alto.
     *
     * @param list<array{route: string, outcome: string, band: int, hits: int, total_millis: int}> $rows
     * @return array<string, mixed>
     */
    private function routesBlock(array $rows): array
    {
        $absent = $this->context->text('metrics.none');
        $byRoute = [];

        foreach ($rows as $row) {
            $byRoute[$row['route']] ??= ['hits' => 0, 'refused' => 0, 'failed' => 0, 'bands' => []];
            $byRoute[$row['route']] = $this->fold($byRoute[$row['route']], $row);
        }

        uasort($byRoute, static fn (array $first, array $second): int => $second['hits'] <=> $first['hits']);

        $table = [];

        foreach ($byRoute as $path => $totals) {
            $table[] = ['cells' => [
                $path,
                Formatter::number($totals['hits']),
                $this->share($totals['refused'], $totals['hits'], $absent),
                $this->share($totals['failed'], $totals['hits'], $absent),
                $this->bandText(Metric::percentileBand($totals['bands'], Metric::TAIL_PERCENTILE), $absent),
            ], 'current' => false];
        }

        return [
            'title' => $this->context->text('metrics.routes.title'),
            'lead' => $this->context->text('metrics.routes.lead'),
            'table' => $table === [] ? null : Component::render(Component::TABLE, [
                'caption' => $this->context->text('metrics.routes.caption'),
                'captionHidden' => false,
                'numeric' => true,
                'columns' => $this->routeColumns(),
                'rows' => $table,
            ]),
            'empty' => $table === [] ? $this->context->text('metrics.routes.empty') : null,
        ];
    }

    /**
     * Il tempo al primo contenuto, per fascia di dispositivo.
     *
     * @param list<array{device: string, band: int, hits: int}> $rows
     * @return array<string, mixed>
     */
    private function paintsBlock(array $rows): array
    {
        $absent = $this->context->text('metrics.none');
        $byDevice = [];

        foreach ($rows as $row) {
            $byDevice[$row['device']] ??= ['hits' => 0, 'bands' => []];
            $byDevice[$row['device']]['hits'] += $row['hits'];
            $byDevice[$row['device']]['bands'][$row['band']]
                = ($byDevice[$row['device']]['bands'][$row['band']] ?? 0) + $row['hits'];
        }

        $table = [];

        foreach (Metric::DEVICES as $device) {
            if (!isset($byDevice[$device])) {
                continue;
            }

            $table[] = ['cells' => [
                $this->context->text('metrics.device.' . $device),
                Formatter::number($byDevice[$device]['hits']),
                $this->bandText(
                    Metric::percentileBand($byDevice[$device]['bands'], Metric::TAIL_PERCENTILE),
                    $absent,
                ),
            ], 'current' => false];
        }

        return [
            'title' => $this->context->text('metrics.paints.title'),
            'lead' => $this->context->text('metrics.paints.lead'),
            'table' => $table === [] ? null : Component::render(Component::TABLE, [
                'caption' => $this->context->text('metrics.paints.caption'),
                'captionHidden' => false,
                'numeric' => true,
                'columns' => [
                    ['label' => $this->context->text('metrics.column.device'), 'numeric' => false],
                    ['label' => $this->context->text('metrics.column.measures'), 'numeric' => true],
                    ['label' => $this->context->text('metrics.column.tail'), 'numeric' => true],
                ],
                'rows' => $table,
            ]),
            'empty' => $table === [] ? $this->context->text('metrics.paints.empty') : null,
        ];
    }

    /**
     * Quante volte i browser hanno spento gli effetti, per fascia di dispositivo. Lo zero si scrive.
     *
     * @param list<array{device: string, hits: int}> $rows
     * @return array<string, mixed>
     */
    private function degradationsBlock(array $rows): array
    {
        $byDevice = [];

        foreach ($rows as $row) {
            $byDevice[$row['device']] = ($byDevice[$row['device']] ?? 0) + $row['hits'];
        }

        $table = [];

        foreach (Metric::DEVICES as $device) {
            if (!isset($byDevice[$device])) {
                continue;
            }

            $table[] = ['cells' => [
                $this->context->text('metrics.device.' . $device),
                Formatter::number($byDevice[$device]),
            ], 'current' => false];
        }

        return [
            'title' => $this->context->text('metrics.degradations.title'),
            'lead' => $this->context->text('metrics.degradations.lead'),
            'table' => $table === [] ? null : Component::render(Component::TABLE, [
                'caption' => $this->context->text('metrics.degradations.caption'),
                'captionHidden' => false,
                'numeric' => true,
                'columns' => [
                    ['label' => $this->context->text('metrics.column.device'), 'numeric' => false],
                    ['label' => $this->context->text('metrics.column.degradations'), 'numeric' => true],
                ],
                'rows' => $table,
            ]),
            'empty' => $table === [] ? $this->context->text('metrics.degradations.empty') : null,
        ];
    }

    /**
     * Il confronto fra due revisioni sulla stessa finestra, con le rotte di almeno una delle due.
     *
     * @param list<array{revision: string, last_day: string, hits: int}> $revisions
     * @param array{baseline: ?string, candidate: ?string} $sides
     * @return array<string, mixed>
     */
    private function comparisonBlock(
        MetricStore $store,
        string $from,
        string $to,
        array $revisions,
        array $sides,
    ): array {
        $block = [
            'title' => $this->context->text('metrics.compare.title'),
            'lead' => $this->context->text('metrics.compare.lead'),
            'action' => Routes::METRICS,
            'legend' => $this->context->text('metrics.compare.legend'),
            'submit' => $this->context->text('metrics.compare.submit'),
            'fields' => $this->comparisonFields($revisions, $sides),
            'table' => null,
            'empty' => $this->context->text(
                $revisions === [] ? 'metrics.compare.none' : 'metrics.compare.waiting',
            ),
        ];

        if ($sides['baseline'] === null || $sides['candidate'] === null) {
            return $block;
        }

        $rows = $this->comparisonRows($store, $from, $to, $sides);

        $block['empty'] = $rows === [] ? $this->context->text('metrics.compare.empty') : null;
        $block['table'] = $rows === [] ? null : Component::render(Component::TABLE, [
            'caption' => $this->context->text('metrics.compare.caption', [
                'baseline' => $sides['baseline'],
                'candidate' => $sides['candidate'],
            ]),
            'captionHidden' => false,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('metrics.column.route'), 'numeric' => false],
                ['label' => $sides['baseline'], 'numeric' => true],
                ['label' => $sides['candidate'], 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $block;
    }

    /**
     * Le righe del confronto, una per rotta.
     *
     * @param array{baseline: string, candidate: string} $sides
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function comparisonRows(MetricStore $store, string $from, string $to, array $sides): array
    {
        $left = $this->foldRoutes($store->window(Metric::REQUEST, $from, $to, $sides['baseline']));
        $right = $this->foldRoutes($store->window(Metric::REQUEST, $from, $to, $sides['candidate']));
        $absent = $this->context->text('metrics.none');
        $rows = [];

        foreach ($this->sortedPaths($left, $right) as $path) {
            $rows[] = ['cells' => [
                $path,
                $this->sideText($left[$path] ?? null, $absent),
                $this->sideText($right[$path] ?? null, $absent),
            ], 'current' => false];
        }

        return $rows;
    }

    /**
     * I due selettori del confronto.
     *
     * @param list<array{revision: string, last_day: string, hits: int}> $revisions
     * @param array{baseline: ?string, candidate: ?string} $sides
     */
    private function comparisonFields(array $revisions, array $sides): string
    {
        $choices = [['value' => '', 'label' => $this->context->text('metrics.compare.unset')]];

        foreach ($revisions as $revision) {
            $choices[] = [
                'value' => $revision['revision'],
                'label' => $this->context->text('metrics.compare.option', [
                    'revision' => $revision['revision'],
                    'day' => Formatter::date($revision['last_day']) ?? $revision['last_day'],
                ]),
            ];
        }

        return Component::fields([
            [Component::FIELD, $this->side('baseline', Routes::BASELINE, $sides['baseline'], $choices)],
            [Component::FIELD, $this->side('candidate', Routes::CANDIDATE, $sides['candidate'], $choices)],
        ], $this->context->text('field.optional'));
    }

    /**
     * Uno dei due selettori.
     *
     * @param list<array{value: string, label: string}> $choices
     * @return array<string, mixed>
     */
    private function side(string $name, string $field, ?string $value, array $choices): array
    {
        return [
            'id' => 'metrics-' . $name,
            'name' => $field,
            'label' => $this->context->text('metrics.compare.' . $name),
            'type' => 'select',
            'value' => $value ?? '',
            'hint' => null,
            'error' => null,
            'required' => false,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => $choices,
        ];
    }

    /**
     * Le due revisioni chieste, tenute solo se hanno misurato qualcosa.
     *
     * @param list<array{revision: string, last_day: string, hits: int}> $revisions
     * @return array{baseline: ?string, candidate: ?string}
     */
    private function sides(array $revisions): array
    {
        $known = array_column($revisions, 'revision');

        $pick = function (string $field) use ($known): ?string {
            $asked = $this->context->query($field);

            return $asked !== null && in_array($asked, $known, true) ? $asked : null;
        };

        return ['baseline' => $pick(Routes::BASELINE), 'candidate' => $pick(Routes::CANDIDATE)];
    }

    /**
     * I totali di un insieme di righe.
     *
     * @param list<array{route: string, outcome: string, band: int, hits: int, total_millis: int}> $rows
     * @return array{hits: int, refused: int, failed: int, millis: int, bands: array<int, int>}
     */
    private function totals(array $rows): array
    {
        $totals = ['hits' => 0, 'refused' => 0, 'failed' => 0, 'millis' => 0, 'bands' => []];

        foreach ($rows as $row) {
            $totals = $this->fold($totals, $row);
            $totals['millis'] += $row['total_millis'];
        }

        return $totals;
    }

    /**
     * Aggiunge una riga a un totale parziale.
     *
     * @param array<string, mixed> $totals
     * @param array{route: string, outcome: string, band: int, hits: int, total_millis: int} $row
     * @return array<string, mixed>
     */
    private function fold(array $totals, array $row): array
    {
        $totals['hits'] = (int) $totals['hits'] + $row['hits'];
        $bands = (array) $totals['bands'];
        $bands[$row['band']] = ($bands[$row['band']] ?? 0) + $row['hits'];
        $totals['bands'] = $bands;

        if ($row['outcome'] === Metric::REFUSED) {
            $totals['refused'] = (int) $totals['refused'] + $row['hits'];
        }

        if ($row['outcome'] === Metric::FAILED) {
            $totals['failed'] = (int) $totals['failed'] + $row['hits'];
        }

        return $totals;
    }

    /**
     * Le righe di una revisione, per rotta.
     *
     * @param list<array{route: string, outcome: string, band: int, hits: int, total_millis: int}> $rows
     * @return array<string, array<string, mixed>>
     */
    private function foldRoutes(array $rows): array
    {
        $byRoute = [];

        foreach ($rows as $row) {
            $byRoute[$row['route']] ??= ['hits' => 0, 'refused' => 0, 'failed' => 0, 'bands' => []];
            $byRoute[$row['route']] = $this->fold($byRoute[$row['route']], $row);
        }

        return $byRoute;
    }

    /**
     * Le rotte dei due lati, dal volume più alto.
     *
     * @param array<string, array<string, mixed>> $left
     * @param array<string, array<string, mixed>> $right
     * @return list<string>
     */
    private function sortedPaths(array $left, array $right): array
    {
        $weights = [];

        foreach (array_keys($left + $right) as $path) {
            $weights[$path] = (int) ($left[$path]['hits'] ?? 0) + (int) ($right[$path]['hits'] ?? 0);
        }

        arsort($weights);

        return array_map(strval(...), array_keys($weights));
    }

    /**
     * Una rotta su un lato del confronto; se il lato non la conosce lo dice.
     *
     * @param array<string, mixed>|null $side
     */
    private function sideText(?array $side, string $absent): string
    {
        if ($side === null) {
            return $absent;
        }

        $band = Metric::percentileBand((array) $side['bands'], Metric::TAIL_PERCENTILE);

        return $this->context->plural('metrics.compare.cell', (int) $side['hits'], [
            'hits' => Formatter::number((int) $side['hits']),
            'tail' => $this->bandText($band, $absent),
        ]);
    }

    /** Una fascia scritta per una persona. */
    private function bandText(?int $band, string $absent): string
    {
        if ($band === null) {
            return $absent;
        }

        $upper = Metric::upperBound($band);

        if ($upper === null) {
            return $this->context->text('metrics.band.over', ['lower' => Formatter::number($band)]);
        }

        return $this->context->text('metrics.band.range', [
            'lower' => Formatter::number($band),
            'upper' => Formatter::number($upper),
        ]);
    }

    /** Una parte del totale, in percentuale con un decimale. */
    private function share(int $part, int $whole, string $absent): string
    {
        $perMille = Metric::perMille($part, $whole);

        return $perMille === null
            ? $absent
            : $this->context->text('metrics.percent', ['value' => Formatter::number($perMille, 1)]);
    }

    /**
     * Una riga della tabella di insieme.
     *
     * @return array{cells: list<string>, current: bool}
     */
    private function factRow(string $key, string $value): array
    {
        return ['cells' => [$this->context->text('metrics.fact.' . $key), $value], 'current' => false];
    }

    /**
     * Le colonne dell'elenco per rotta.
     *
     * @return list<array{label: string, numeric: bool}>
     */
    private function routeColumns(): array
    {
        return [
            ['label' => $this->context->text('metrics.column.route'), 'numeric' => false],
            ['label' => $this->context->text('metrics.column.volume'), 'numeric' => true, 'sort' => ['path' => null, 'descending' => true]],
            ['label' => $this->context->text('metrics.column.refusals'), 'numeric' => true],
            ['label' => $this->context->text('metrics.column.failures'), 'numeric' => true],
            ['label' => $this->context->text('metrics.column.tail'), 'numeric' => true],
        ];
    }

    /** La revisione in servizio, vuota senza manifesto. */
    private function revision(): string
    {
        $release = $this->context->release();

        return $release instanceof Release ? $release->revision : '';
    }

    /** Un campo del modulo come intero, null se manca o non è fatto di sole cifre. */
    private function number(string $field): ?int
    {
        $value = $this->context->form($field);

        return is_string($value) && $value !== '' && ctype_digit($value) ? (int) $value : null;
    }
}
