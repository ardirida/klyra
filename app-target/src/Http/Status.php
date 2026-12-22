<?php
declare(strict_types=1);

namespace Wf\Http;

use Throwable;
use Wf\Core\Features;
use Wf\Core\NotFoundError;
use Wf\Core\Logger;
use Wf\Core\Queue;
use Wf\Core\Reconciliation;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\Scheduled;
use Wf\Core\ConfigSchema;
use Wf\Data\Accounts;
use Wf\Data\Goals;
use Wf\Data\Health;
use Wf\Data\Loans;
use Wf\Data\Recurring;
use Wf\Data\Scenarios;
use Wf\Data\Schema;
use Wf\Data\ScheduledRuns;
use Wf\Data\Violations as ViolationStore;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Security\Membership;
use Wf\View\Formatter;

/**
 * Lo stato dell'installazione: le due sonde esterne e la pagina di diagnostica.
 * Le sonde non chiedono identità e danno un esito per dipendenza, senza numeri.
 */
final class Status
{
    /** I secondi in un minuto. */
    private const MINUTE_SECONDS = 60;

    /** I decimi di millisecondo in un millisecondo, per mostrare un decimale. */
    private const TENTHS = 10;

    /** La risposta della sonda di vita. */
    public const ALIVE = 'ok';

    /** Le cinque condizioni della prontezza. */
    public const DATABASE = 'database';
    public const SCHEMA = 'schema';
    public const CACHE = 'cache';
    public const STORAGE = 'storage';
    public const TASKS = 'tasks';

    /** Le cartelle di lavoro in cui la sonda prova a scrivere. */
    private const STORAGE_FOLDERS = ['cache', 'log', 'run'];

    /** I due esiti di una dipendenza indispensabile. */
    public const UP = ProbeOutcome::Up->value;
    public const DOWN = ProbeOutcome::Down->value;

    /** Una condizione degradata che non impedisce di servire, come un'attività periodica ferma. */
    public const LATE = ProbeOutcome::Late->value;

    /** Il codice di chi non è pronto a servire. */
    public const NOT_READY = 503;

    /** L'evento delle sonde nel registro. */
    public const EVENT = 'status.probe';

    /** Il prefisso dei testi degli esiti. */
    private const OUTCOME_TEXT = 'status.outcome.';

    /** Il prefisso dei testi dei limiti. */
    private const LIMIT_TEXT = 'status.limit.';

    /** Il prefisso dei testi della natura di una risorsa rifiutata. */
    private const SOURCE_TEXT = 'status.violations.source.';

    /** Il prefisso dei testi su che cosa apre ogni marcatore. */
    private const FEATURE_TEXT = 'status.features.opens.';

    /** Il prefisso dei testi sullo stato di un marcatore. */
    private const FEATURE_STATE_TEXT = 'status.features.state.';

    /** Riceve il contesto della richiesta: da lì vengono configurazione, registro e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Se il processo è vivo: una risposta costante, senza file né connessioni. */
    public function alive(): Response
    {
        return Response::text(Response::STATUS_OK, self::ALIVE);
    }

    /** Se l'installazione può servire: il codice di stato porta l'esito come il corpo. */
    public function ready(): Response
    {
        $database = $this->databaseUp();
        $checks = [
            self::DATABASE => $database ? self::UP : self::DOWN,
            self::SCHEMA => $database && $this->schemaUp() ? self::UP : self::DOWN,
            self::CACHE => $this->cacheUp() ? self::UP : self::DOWN,
            self::STORAGE => $this->storageUp() ? self::UP : self::DOWN,
            self::TASKS => $database && $this->tasksOnTime() ? self::UP : self::LATE,
        ];
        $ready = !in_array(self::DOWN, $checks, true);

        return Response::json($ready ? Response::STATUS_OK : self::NOT_READY, [
            'ready' => $ready,
            'checks' => $checks,
        ]);
    }

    /** Se il deposito condiviso risponde; senza deposito configurato vale come sano. */
    private function cacheUp(): bool
    {
        if ($this->context->config()->text(ConfigSchema::CACHE_SHARED_HOST) === '') {
            return true;
        }

        if ($this->context->shared()->open() !== null) {
            return true;
        }

        $this->context->logger()->write(
            Logger::ERROR,
            self::EVENT,
            'failure',
            'Prontezza negata, il deposito condiviso non risponde.',
        );

        return false;
    }

    /** Se le cartelle di lavoro accettano davvero una scrittura. */
    private function storageUp(): bool
    {
        foreach (self::STORAGE_FOLDERS as $folder) {
            $file = __DIR__ . '/../../var/' . $folder . '/readiness.' . bin2hex(random_bytes(4));

            try {
                if (file_put_contents($file, self::ALIVE) === false || !unlink($file)) {
                    throw new \RuntimeException('Scrittura di prova non riuscita in var/' . $folder . '.');
                }
            } catch (Throwable $failure) {
                $this->context->logger()->write(
                    Logger::ERROR,
                    self::EVENT,
                    'failure',
                    'Prontezza negata, cartella di lavoro non scrivibile: ' . $failure->getMessage(),
                );

                return false;
            }
        }

        return true;
    }
    /**
     * Se ogni attività periodica è passata entro il doppio del suo intervallo; un errore di lettura vale come ritardo.
     */
    private function tasksOnTime(): bool
    {
        try {
            $book = new ScheduledRuns($this->context->database());
            $late = Scheduled::late($book->succeeded(), $this->context->now());

            if ($late === []) {
                return true;
            }

            $this->context->logger()->write(
                Logger::WARNING,
                self::EVENT,
                'late',
                'Prontezza degradata, attività periodiche in ritardo: ' . implode(', ', $late) . '.',
            );

            return false;
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Prontezza degradata, le esecuzioni periodiche non si leggono: ' . $failure->getMessage(),
            );

            return false;
        }
    }

    /** La pagina di diagnostica: attività, coda, disaccordi, limiti, marcatori e la richiesta più lenta di oggi. */
    public function show(): Response
    {
        $membership = $this->context->membership();

        if ($membership === null || !$this->context->operator()) {
            throw new NotFoundError('Pagina di stato chiesta da chi non tiene su l\'installazione.');
        }
        $this->context->streamHead();

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/status.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('status.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('status.intro'),
        ] + $this->runTables() + $this->ruleTables($membership) + [
            'slowest' => $this->slowestBlock(),
            'technical' => [
                'title' => $this->context->text('status.technical.title'),
                'lead' => $this->context->text('status.technical.lead'),
                'block' => $this->technicalBlock(),
            ],
            'metricsLabel' => $this->context->text('status.metrics'),
            'metricsPath' => Routes::METRICS,
            'backLabel' => $this->context->text('status.back'),
            'backPath' => Routes::VERSION,
        ]));
    }

    /**
     * Le tabelle di quello che gira da sé: attività periodiche, coda e disaccordi.
     *
     * @return array<string, array<string, mixed>>
     */
    private function runTables(): array
    {
        return [
            'tasks' => [
                'title' => $this->context->text('status.tasks.title'),
                'lead' => $this->context->text('status.tasks.lead'),
                'columns' => [
                    $this->context->text('status.tasks.column.task'),
                    $this->context->text('status.tasks.column.interval'),
                    $this->context->text('status.tasks.column.last'),
                    $this->context->text('status.tasks.column.age'),
                    $this->context->text('status.tasks.column.outcome'),
                    $this->context->text('status.tasks.column.volume'),
                    $this->context->text('status.tasks.column.late'),
                ],
                'rows' => $this->taskRows(),
            ],
            'queue' => [
                'title' => $this->context->text('status.queue.title'),
                'lead' => $this->context->text('status.queue.lead'),
                'columns' => [
                    $this->context->text('status.column.fact'),
                    $this->context->text('status.column.value'),
                ],
                'rows' => $this->queueRows(),
            ],
            'checks' => [
                'title' => $this->context->text('status.checks.title'),
                'lead' => $this->context->text('status.checks.lead'),
                'columns' => [
                    $this->context->text('status.checks.column.check'),
                    $this->context->text('status.checks.column.divergences'),
                    $this->context->text('status.checks.column.owners'),
                    $this->context->text('status.checks.column.checked'),
                ],
                'rows' => $this->checkRows(),
            ],
        ];
    }

    /**
     * Le tabelle delle regole: direttive violate, limiti e marcatori.
     *
     * @return array<string, array<string, mixed>>
     */
    private function ruleTables(Membership $membership): array
    {
        return [
            'violations' => [
                'title' => $this->context->text('status.violations.title'),
                'lead' => $this->context->text('status.violations.lead', [
                    'days' => (string) ViolationStore::WINDOW_DAYS,
                ]),
                'columns' => [
                    $this->context->text('status.violations.column.directive'),
                    $this->context->text('status.violations.column.source'),
                    $this->context->text('status.violations.column.hits'),
                    $this->context->text('status.violations.column.days'),
                ],
                'rows' => $this->violationRows(),
                'empty' => $this->context->text('status.violations.empty'),
            ],
            'limits' => [
                'title' => $this->context->text('status.limits.title'),
                'lead' => $this->context->text('status.limits.lead'),
                'columns' => [
                    $this->context->text('status.limits.column.collection'),
                    $this->context->text('status.limits.column.used'),
                    $this->context->text('status.limits.column.limit'),
                    $this->context->text('status.limits.column.left'),
                ],
                'rows' => $this->limitRows($membership),
            ],
            'features' => [
                'title' => $this->context->text('status.features.title'),
                'lead' => $this->context->text('status.features.lead'),
                'columns' => [
                    $this->context->text('status.features.column.marker'),
                    $this->context->text('status.features.column.opens'),
                    $this->context->text('status.features.column.state'),
                    $this->context->text('status.features.column.safe'),
                    $this->context->text('status.features.column.expires'),
                    $this->context->text('status.features.column.expired'),
                ],
                'rows' => $this->featureRows(),
            ],
        ];
    }

    /** Se il database risponde, con un'interrogazione che non nomina tabelle. */
    private function databaseUp(): bool
    {
        try {
            (new Health($this->context->database()))->ping();

            return true;
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Prontezza negata, il database non risponde: ' . $failure->getMessage(),
            );

            return false;
        }
    }

    /** Se il database ha lo schema che il codice si aspetta. */
    private function schemaUp(): bool
    {
        try {
            $pending = Schema::pending($this->context->database(), __DIR__ . '/../../migrations');

            if ($pending === []) {
                return true;
            }

            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Prontezza negata, migrazioni non applicate: ' . implode(', ', $pending) . '.',
            );

            return false;
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Prontezza negata, lo schema non si legge: ' . $failure->getMessage(),
            );

            return false;
        }
    }

    /**
     * Una riga per attività periodica; quella mai riuscita lo dice.
     *
     * @return list<array{task: string, interval: string, last: string, age: string, outcome: string, volume: string, late: string}>
     */
    private function taskRows(): array
    {
        $book = new ScheduledRuns($this->context->database());
        $runs = $book->all();
        $late = Scheduled::late($book->succeeded(), $this->context->now());
        $never = $this->context->text('status.tasks.never');
        $now = $this->context->now();
        $rows = [];

        foreach (Scheduled::TASKS as $task => $interval) {
            $run = $runs[$task] ?? null;
            $succeeded = $run === null ? null : $run['succeeded'];

            $rows[] = [
                'task' => $task,
                'interval' => (string) intdiv($interval, self::MINUTE_SECONDS),
                'last' => $succeeded === null ? $never : $this->context->text('when.instant', [
                    'date' => Formatter::date(\Wf\Security\Session::stamp($succeeded)) ?? '',
                    'clock' => \Wf\Domain\Activity::clock(\Wf\Security\Session::stamp($succeeded)) ?? '',
                ]),
                'age' => $succeeded === null ? $never : (string) intdiv(max(0, $now - $succeeded), self::MINUTE_SECONDS),
                'outcome' => $run === null || $run['outcome'] === null ? $never : $run['outcome'],
                'volume' => $run === null || $run['volume'] === null ? $never : (string) $run['volume'],
                'late' => $this->context->text(
                    self::OUTCOME_TEXT . (in_array($task, $late, true) ? 'yes' : 'no'),
                ),
            ];
        }

        return $rows;
    }

    /**
     * La coda dei messaggi in numeri; l'età del più vecchio misura il silenzio.
     *
     * @return list<array{label: string, value: string}>
     */
    private function queueRows(): array
    {
        $queue = $this->context->mailQueue();
        $oldest = $queue->oldestWait($this->context->now());

        return [
            [
                'label' => $this->context->text('status.queue.pending'),
                'value' => (string) $queue->waiting(),
            ],
            [
                'label' => $this->context->text('status.queue.capacity'),
                'value' => (string) Queue::CAPACITY,
            ],
            [
                'label' => $this->context->text('status.queue.suspended'),
                'value' => (string) $queue->held(),
            ],
            [
                'label' => $this->context->text('status.queue.oldest'),
                'value' => $oldest === null
                    ? $this->context->text('status.queue.empty')
                    : (string) intdiv($oldest, self::MINUTE_SECONDS),
            ],
            [
                'label' => $this->context->text('status.queue.stalled'),
                'value' => $this->context->text(
                    self::OUTCOME_TEXT . (Queue::stalled($oldest) ? 'yes' : 'no'),
                ),
            ],
        ];
    }

    /**
     * Una riga per controllo interno, anche se mai eseguito.
     *
     * @return list<array{check: string, divergences: string, owners: string, checked: string}>
     */
    private function checkRows(): array
    {
        $report = $this->context->divergences()->report();
        $never = $this->context->text('status.checks.never');
        $rows = [];

        foreach (Reconciliation::CHECKS as $check) {
            $counted = $report[$check] ?? null;

            $rows[] = [
                'check' => $check,
                'divergences' => $counted === null ? $never : (string) $counted['divergences'],
                'owners' => match (true) {
                    $counted === null => $never,
                    $counted['owners'] === null => $this->context->text('status.checks.unattributable'),
                    default => (string) $counted['owners'],
                },
                'checked' => $counted === null ? $never : $this->context->text('when.instant', [
                    'date' => Formatter::date(\Wf\Security\Session::stamp($counted['checked'])) ?? '',
                    'clock' => \Wf\Domain\Activity::clock(\Wf\Security\Session::stamp($counted['checked'])) ?? '',
                ]),
            ];
        }

        return $rows;
    }

    /**
     * Una riga per direttiva e provenienza, dalla più frequente.
     *
     * @return list<array{directive: string, source: string, hits: string, days: string}>
     */
    private function violationRows(): array
    {
        $store = new ViolationStore($this->context->database(), $this->context->logger());
        $rows = [];

        foreach ($store->window(ViolationStore::WINDOW_DAYS) as $row) {
            $rows[] = [
                'directive' => $row['directive'],
                'source' => $this->context->text(self::SOURCE_TEXT . $row['source']),
                'hits' => (string) $row['hits'],
                'days' => (string) $row['days'],
            ];
        }

        return $rows;
    }

    /**
     * Il consumo di ogni limite, con le stesse letture che rifiutano una creazione.
     *
     * @return list<array{label: string, used: string, limit: string, left: string}>
     */
    private function limitRows(Membership $membership): array
    {
        $pdo = $this->context->database();
        $accounts = new Accounts($pdo, $membership);
        $movements = new Recurring($pdo, $membership);
        $goals = new Goals($pdo, $membership);
        $scenarios = new Scenarios($pdo, $membership);
        $loans = new Loans($pdo, $membership);

        $counted = 0;

        foreach ($accounts->groups() as $group) {
            $counted += $group['accounts'];
        }

        $states = [
            'accounts' => Quota::state($counted, Quota::ACCOUNTS),
            'movements' => Quota::state(Movement::total($movements->monthlyGroups(\Wf\Domain\CalendarDate::today($this->context->now()))), Quota::RECURRING),
            'goals' => Quota::state(array_sum($goals->counts()), Quota::GOALS),
            'scenarios' => Quota::state($scenarios->count(), Quota::SCENARIOS),
            'loans' => Quota::state($loans->count(), Quota::LOANS),
        ];

        $rows = [];

        foreach ($states as $collection => $state) {
            $rows[] = [
                'label' => $this->context->text(self::LIMIT_TEXT . $collection),
                'used' => (string) $state['used'],
                'limit' => (string) $state['limit'],
                'left' => (string) $state['left'],
            ];
        }

        return $rows;
    }

    /**
     * Una riga per marcatore di funzionalità, nell'ordine dichiarato.
     *
     * @return list<array{marker: string, opens: string, state: string, safe: string, expires: string, expired: string}>
     */
    private function featureRows(): array
    {
        $config = $this->context->config();
        $expired = Features::expired($this->context->now());
        $rows = [];

        foreach (Features::MARKERS as $marker => $declaration) {
            $on = $config->flag($marker);

            $rows[] = [
                'marker' => $marker,
                'opens' => $this->context->text(self::FEATURE_TEXT . $declaration['name']),
                'state' => $this->context->text(self::FEATURE_STATE_TEXT . ($on ? 'on' : 'off')),
                'safe' => $this->context->text(
                    self::OUTCOME_TEXT . ($on === $declaration['safe'] ? 'yes' : 'no'),
                ),
                'expires' => $declaration['expires'],
                'expired' => $this->context->text(
                    self::OUTCOME_TEXT . (in_array($marker, $expired, true) ? 'yes' : 'no'),
                ),
            ];
        }

        return $rows;
    }

    /** Il blocco tecnico da copiare: codice, linguaggio, database, richiesta e configurazione. */
    private function technicalBlock(): string
    {
        $release = $this->context->release();

        $unknown = $this->context->text('status.technical.unknown');

        $lines = [
            'revision: ' . ($release === null ? $unknown : $release->revision),
            'php: ' . PHP_VERSION,
            'database: ' . ($this->databaseVersion() ?? $unknown),
            'secrets: ' . $this->context->secrets()->source,
            'correlation: ' . $this->context->logger()->correlation(),
        ];

        return implode("\n", $lines);
    }

    /**
     * Le fasi della richiesta più lenta di oggi, senza dire chi l'ha fatta.
     *
     * @return array{title: string, lead: string, empty: ?string, columns: list<string>, facts: list<array{label: string, value: string}>, phaseColumns: list<string>, phases: list<array{label: string, value: string}>}
     */
    private function slowestBlock(): array
    {
        $block = [
            'title' => $this->context->text('status.slowest.title'),
            'lead' => $this->context->text('status.slowest.lead'),
            'empty' => null,
            'columns' => [
                $this->context->text('status.column.fact'),
                $this->context->text('status.column.value'),
            ],
            'facts' => [],
            'phaseColumns' => [
                $this->context->text('status.slowest.column.phase'),
                $this->context->text('status.slowest.column.millis'),
            ],
            'phases' => [],
        ];

        $slowest = $this->context->slowest()->read();

        if ($slowest === null) {
            $block['empty'] = $this->context->text('status.slowest.empty');

            return $block;
        }

        $millis = $this->millisText(...);
        $budget = $slowest['budget_millis'] ?? null;

        $block['facts'] = [
            ['label' => $this->context->text('status.slowest.fact.route'), 'value' => (string) $slowest['method'] . ' ' . (string) $slowest['route']],
            ['label' => $this->context->text('status.slowest.fact.time'), 'value' => $this->context->text('status.slowest.clock', ['time' => (string) $slowest['time']])],
            ['label' => $this->context->text('status.slowest.fact.status'), 'value' => (string) $slowest['status']],
            ['label' => $this->context->text('status.slowest.fact.total'), 'value' => $millis((float) $slowest['total_millis'])],
            ['label' => $this->context->text('status.slowest.fact.budget'), 'value' => is_int($budget) ? $millis((float) $budget) : $this->context->text('status.slowest.no_budget')],
            ['label' => $this->context->text('status.slowest.fact.database'), 'value' => $this->context->plural('status.slowest.database', (int) $slowest['statements'], [
                'millis' => Formatter::number((int) round((float) $slowest['query_millis'] * self::TENTHS), 1),
                'count' => Formatter::number((int) $slowest['statements']),
            ])],
            ['label' => $this->context->text('status.slowest.fact.correlation'), 'value' => (string) $slowest['correlation']],
        ];

        foreach ((array) $slowest['phases'] as $phase => $value) {
            $block['phases'][] = ['label' => (string) $phase, 'value' => $millis((float) $value)];
        }

        return $block;
    }

    /** Un tempo in millisecondi con un decimale. */
    private function millisText(float $value): string
    {
        return $this->context->text('status.slowest.millis', [
            'value' => Formatter::number((int) round($value * self::TENTHS), 1),
        ]);
    }

    /** La versione del database, letta dalla connessione. */
    private function databaseVersion(): ?string
    {
        return (new Health($this->context->database()))->serverVersion();
    }
}
