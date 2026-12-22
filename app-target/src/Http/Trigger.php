<?php
declare(strict_types=1);

namespace Wf\Http;

use stdClass;
use Throwable;
use Wf\Core\FileCache;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Queue;
use Wf\Core\Reconciliation;
use Wf\Core\Response;
use Wf\Core\Scheduled;
use Wf\Core\Trace;
use Wf\Core\ConfigSchema;
use Wf\Data\Closure;
use Wf\Data\EventLog;
use Wf\Data\Memberships;
use Wf\Data\Metrics as MetricStore;
use Wf\Data\Repository;
use Wf\Data\Rotation;
use Wf\Data\ScheduledRuns;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Data\Trash as TrashStore;
use Wf\Data\ReclaimPoints;
use Wf\Data\Violations as ViolationStore;
use Wf\Data\WealthHistory;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Settings as SettingsStore;
use Wf\Domain\Anomalies;
use Wf\Domain\CalendarDate;
use Wf\Domain\Metric;
use Wf\Domain\Budget;
use Wf\Domain\Liquidity;
use Wf\Domain\Movement;
use Wf\Domain\Variation;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\Authentication;
use Wf\Security\Token;

/**
 * L'innesco: la richiesta che sveglia le attività periodiche.
 * Il segreto è già verificato nel front controller, e chiamare più volte è innocuo grazie al lucchetto.
 */
final class Trigger
{
    /** L'evento nel registro. */
    public const EVENT = 'schedule.trigger';

    /** I millisecondi in un secondo. */
    private const MILLISECONDS_PER_SECOND = 1000;

    /** I secondi che un giro svegliato da una richiesta si concede, sotto il tetto di trenta di nginx e PHP. */
    public const WEB_BUDGET_SECONDS = 20;

    /** Riceve il contesto della richiesta: da lì vengono configurazione e attività periodiche. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Esegue le attività scadute entro il tempo concesso; il lucchetto già preso non è un errore. */
    public function run(): Response
    {
        $mail = new Email($this->context);
        $started = hrtime(true);
        $done = $this->execute(
            static fn (): bool => (hrtime(true) - $started) / 1e9 > self::WEB_BUDGET_SECONDS,
        );

        return Response::json(Response::STATUS_OK, [
            'locked' => $done['locked'],
            'stopped' => $done['stopped'],
            'enforced' => $done['enforced'],
            'tasks' => $done['tasks'] === [] ? new stdClass() : $done['tasks'],
            'queue' => $mail->state(),
        ]);
    }

    /**
     * Esegue le attività scadute, una alla volta, e dice che cosa ha fatto. Lo usano sia la richiesta sia il comando.
     *
     * @param ?callable(): bool $stopping se qualcuno ha chiesto a questo processo di finire
     * @return array{locked: bool, stopped: bool, enforced: ?bool, tasks: array<string, array{outcome: string, volume: int, duration_ms: int}>}
     */
    public function execute(?callable $stopping = null): array
    {
        $now = $this->context->now();
        $scheduled = $this->context->scheduled();
        $lock = $scheduled->acquire($now);

        if ($lock === null) {
            return ['locked' => true, 'stopped' => false, 'enforced' => null, 'tasks' => []];
        }

        try {
            $this->requeue(new Email($this->context));
            $swept = $this->sweep($now, $stopping);
        } finally {
            $scheduled->release($lock);
        }

        $this->watchQueue($now);

        return [
            'locked' => false,
            'stopped' => $swept['stopped'],
            'enforced' => $this->enforced(),
            'tasks' => $swept['tasks'],
        ];
    }

    /** Scrive nel registro l'arretrato della coda oltre la soglia; un errore di lettura non ferma il giro. */
    private function watchQueue(int $now): void
    {
        try {
            $queue = $this->context->mailQueue();
            $oldest = $queue->oldestWait($now);

            if (!Queue::stalled($oldest)) {
                return;
            }

            $this->context->logger()->write(
                Logger::WARNING,
                Queue::BACKLOG_EVENT,
                EventLog::FAILURE,
                sprintf(
                    'Coda ferma: %d messaggi in attesa, il più vecchio da %d minuti, oltre la soglia di %d minuti.',
                    $queue->waiting(),
                    intdiv((int) $oldest, 60),
                    intdiv(Queue::AGE_LIMIT_SECONDS, 60),
                ),
            );
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::ERROR,
                Queue::BACKLOG_EVENT,
                EventLog::FAILURE,
                'Arretrato della coda non misurato: ' . $failure->getMessage(),
            );
        }
    }

    /** Rimette in coda il messaggio sospeso indicato dalla richiesta, prima del giro. */
    private function requeue(Email $mail): void
    {
        $chosen = $this->context->form(Email::MESSAGE_FIELD);

        if ($chosen !== null && preg_match(Repository::IDENTIFIER_SHAPE, $chosen) === 1) {
            $mail->reprocess((int) $chosen);
        }
    }

    /**
     * Esegue le attività scadute: il fallimento di una non ferma le altre, e ci si ferma solo fra un'attività e l'altra.
     *
     * @param ?callable(): bool $stopping
     * @return array{stopped: bool, tasks: array<string, array{outcome: string, volume: int, duration_ms: int}>}
     */
    private function sweep(int $now, ?callable $stopping): array
    {
        $book = new ScheduledRuns($this->context->database());
        $enforced = $this->enforced();
        $report = [];
        $stopped = false;

        $spent = 0;

        foreach (Scheduled::due($book->succeeded(), $now) as $task) {
            if ($stopping !== null && $stopping()) {
                $stopped = true;

                break;
            }

            $book->began($task, $now + intdiv($spent, self::MILLISECONDS_PER_SECOND));
            $started = hrtime(true);

            [$volume, $outcome] = $this->attempt($task, $enforced, $now);

            $elapsed = (int) round((hrtime(true) - $started) / Trace::NANOSECONDS_PER_MILLISECOND);
            $spent += $elapsed;
            $succeeded = $outcome !== Scheduled::FAILURE;

            $book->ended($task, $now + intdiv($spent, self::MILLISECONDS_PER_SECOND), [
                'durationMs' => $elapsed,
                'volume' => $volume,
                'outcome' => $outcome,
                'succeeded' => $succeeded,
            ]);
            $this->context->events()->record(
                $task,
                $succeeded ? EventLog::SUCCESS : EventLog::FAILURE,
            );

            $report[$task] = ['outcome' => $outcome, 'volume' => $volume, 'duration_ms' => $elapsed];
        }

        return ['stopped' => $stopped, 'tasks' => $report];
    }

    /**
     * Esegue un'attività e ne restituisce volume ed esito; un fallimento va nel registro e non ferma il giro.
     *
     * @return array{0: int, 1: string}
     */
    private function attempt(string $task, bool $enforced, int $now): array
    {
        try {
            $volume = $this->work($task, $enforced, $now);

            $outcome = $enforced || !in_array($task, Scheduled::REMOVING, true)
                ? Scheduled::SUCCESS
                : Scheduled::COUNTED;
        } catch (Throwable $failure) {
            $volume = 0;
            $outcome = Scheduled::FAILURE;
            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Attività periodica non riuscita, ' . $task . ': ' . $failure->getMessage(),
            );
        }

        return [$volume, $outcome];
    }

    /** Il deposito delle misure, creato solo quando serve. */
    private function metrics(): MetricStore
    {
        return new MetricStore($this->context->database(), $this->context->logger());
    }

    /** Il deposito dei rilievi della politica dei contenuti, creato solo quando serve. */
    private function violations(): ViolationStore
    {
        return new ViolationStore($this->context->database(), $this->context->logger());
    }

    /**
     * Il lavoro di un'attività. Con le cancellazioni spente, chi cancella si limita a contare.
     *
     * @return int quante righe, quanti file o quanti messaggi
     */
    private function work(string $task, bool $enforced, int $now): int
    {
        return match (true) {
            in_array($task, Scheduled::DELIVERING, true) => $this->delivering($task, $now),
            in_array($task, Scheduled::WATCHING, true) => $this->watching($task, $now),
            default => $this->purging($task, $enforced, $now),
        };
    }

    /**
     * Le attività che tolgono righe o file scaduti, oppure li contano se le cancellazioni sono spente.
     *
     * @return int quante righe o quanti file
     */
    private function purging(string $task, bool $enforced, int $now): int
    {
        $database = $this->context->database();
        $expiry = $now - FileCache::RETENTION_SECONDS;

        return match ($task) {
            Scheduled::SESSIONS => $enforced
                ? $this->context->sessions()->purge($now)
                : $this->context->sessions()->pending($now),
            Scheduled::TOKENS => $enforced
                ? (new Tokens($database))->purge($now) + \Wf\Data\Invitations::purgeExpired($database, $now)
                    + ReclaimPoints::purgeExpired($database, $now) + \Wf\Data\Operations::purgeExpired($database, $now)
                : (new Tokens($database))->pending($now) + \Wf\Data\Invitations::pendingExpired($database, $now)
                    + ReclaimPoints::pendingExpired($database, $now) + \Wf\Data\Operations::pendingExpired($database, $now),
            Scheduled::ATTEMPTS => $enforced
                ? $this->context->rateLimit()->purge($now)
                : $this->context->rateLimit()->pending($now),
            Scheduled::EVENTS => $enforced
                ? $this->context->events()->purge(EventLog::RETENTION_MONTHS)
                    + \Wf\Data\Contexts::forgetUnseen($database, $now, \Wf\Data\Contexts::RETENTION_MONTHS)
                : $this->context->events()->pending(EventLog::RETENTION_MONTHS)
                    + \Wf\Data\Contexts::unseen($database, $now, \Wf\Data\Contexts::RETENTION_MONTHS),
            Scheduled::CACHE => $enforced
                ? $this->context->cache()->prune($expiry)
                : $this->context->cache()->stale($expiry),
            Scheduled::CLOSURES => $enforced
                ? Closure::purgeDue($database, $now)
                : Closure::pendingDue($database, $now),
            Scheduled::SIGNUPS => $enforced
                ? Signup::purgeUnconfirmed($database, Token::EMAIL_VERIFY, Registration::CONSENT_PURPOSE, $now)
                : Signup::pendingUnconfirmed($database, Token::EMAIL_VERIFY, Registration::CONSENT_PURPOSE, $now),
            Scheduled::MAIL_PURGE => $enforced
                ? $this->context->mailQueue()->purge($now - Queue::RETENTION_SECONDS)
                : $this->context->mailQueue()->expiring($now - Queue::RETENTION_SECONDS),
            Scheduled::TRASH => $enforced
                ? TrashStore::purgeDue($database, $now)
                : TrashStore::pendingDue($database, $now),
            Scheduled::METRICS => $enforced
                ? $this->metrics()->purge(MetricStore::RETENTION_MONTHS)
                : $this->metrics()->pending(MetricStore::RETENTION_MONTHS),
            Scheduled::VIOLATIONS => $this->sweepViolations($enforced),
            default => throw new \LogicException('Attività che non toglie niente: ' . $task . '.'),
        };
    }

    /**
     * Le attività che consegnano la posta o riscrivono i valori cifrati.
     *
     * @return int quanti messaggi o quanti valori
     */
    private function delivering(string $task, int $now): int
    {
        return match ($task) {
            Scheduled::MAIL => $this->context->config()->flag(\Wf\Core\Features::MAIL)
                ? (new Email($this->context))->dispatch($now)
                : 0,

            Scheduled::ROTATION => $this->rotate(),

            Scheduled::CLOSURE_REMINDERS => $this->remindClosures($now),
            default => throw new \LogicException('Attività che non consegna né riscrive: ' . $task . '.'),
        };
    }

    /**
     * Il promemoria a chi ha chiuso il conto, sette giorni prima che i dati spariscano, una volta sola.
     * Segno e messaggio stanno nella stessa transazione.
     *
     * @return int quanti promemoria sono partiti
     */
    private function remindClosures(int $now): int
    {
        $database = $this->context->database();
        $sent = 0;

        foreach (Closure::remindersDue($database, $now, Scheduled::PURGE_BATCH) as $due) {
            $reminded = $this->context->atomically(function () use ($database, $due, $now): bool {
                if (!Closure::markReminded($database, $due['id'], $due['closedAt'], $now)) {
                    return false;
                }

                if ($due['email'] !== '') {
                    $this->context->queueMail(
                        $due['email'],
                        $this->context->text('email.account_reminder.subject'),
                        $this->context->text('email.account_reminder.body', [
                            'name' => $due['name'],
                            'product' => $this->context->text('app.name'),
                            'day' => CalendarDate::today(Closure::removalAt($due['closedAt'])),
                        ]),
                        MailKind::Notice,
                    );
                }

                $this->context->events()->record(Closure::REMINDER_EVENT, EventLog::SUCCESS, $due['id']);

                return true;
            });

            $sent += $reminded ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Le attività che controllano e contano senza togliere niente.
     *
     * @return int quante righe di verbale o quanti calcoli
     */
    private function watching(string $task, int $now): int
    {
        return match ($task) {
            Scheduled::RECONCILE => $this->reconcile($now),

            Scheduled::DEVIATIONS => $this->deviations($now),

            Scheduled::SEAL => $this->context->events()->seal()['rows'],

            Scheduled::SIGNALS => $this->signals(),

            Scheduled::PROJECTIONS => $this->project(),

            Scheduled::WEALTH => $this->recordWealth($now),
            default => throw new \LogicException('Attività che non guarda né conta: ' . $task . '.'),
        };
    }

    /**
     * Fotografa il patrimonio degli spazi che non hanno ancora quella di oggi, un lotto per giro.
     * Uno spazio che fallisce non ferma gli altri e riprova al giro dopo.
     */
    private function recordWealth(int $now): int
    {
        $database = $this->context->database();
        $today = CalendarDate::today($now);
        $done = 0;

        foreach (WealthHistory::missing($database, $today, Scheduled::DEFERRED_BATCH) as $space) {
            try {
                $membership = new Membership($space['workspace'], $space['holder'], Permissions::OWNER);
                $settings = new SettingsStore($database, $membership);
                $currency = $settings->currency();
                $plan = $settings->plan();
                $wealth = Liquidity::wealth((new AccountStore($database, $membership))->groups(), $currency);
                $movements = new RecurringStore($database, $membership);
                $monthly = Movement::monthly($movements->monthlyGroups($today));
                $needs = (int) Budget::buckets($movements->bucketGroups($today))['totals'][Budget::NEEDS];
                $snapshot = Variation::snapshot($wealth, $monthly, Budget::monthlyIncome($plan['income'], $plan['payments']), $needs);

                (new WealthHistory($database, $membership))->record($today, $currency, $snapshot);
                $done++;
            } catch (Throwable $failure) {
                $this->context->logger()->write(
                    Logger::WARNING,
                    Scheduled::WEALTH,
                    'failure',
                    'Fotografia del patrimonio non riuscita per uno spazio: ' . $failure->getMessage(),
                );
            }
        }

        return $done;
    }

    /**
     * Calcola le fasce messe in attesa dalle pagine, un lotto per giro, e le lascia in cache.
     * Un calcolo fallito esce dalla coda: la prossima apertura lo rimette.
     */
    private function project(): int
    {
        $scheduled = $this->context->scheduled();
        $done = 0;

        foreach ($scheduled->deferred(Scheduled::DEFERRED_BATCH) as $entry) {
            $job = $entry['job'];

            try {
                $this->context->cache()->remember(
                    $entry['key'],
                    static fn (): array => self::simulationOf($job),
                    Dashboard::PROJECTION_TTL_SECONDS,
                );
                $done++;
            } catch (Throwable $failure) {
                $this->context->logger()->write(
                    Logger::WARNING,
                    Scheduled::PROJECTIONS,
                    'failure',
                    'Calcolo della fascia in attesa non riuscito: ' . $failure->getMessage(),
                );
            }

            $scheduled->settle($entry['key']);
        }

        return $done;
    }

    /**
     * I parametri della simulazione di un calcolo in attesa, con gli stessi valori predefiniti.
     *
     * @param array<string, mixed> $job
     * @return array<string, mixed>
     */
    private static function simulationOf(array $job): array
    {
        return \Wf\Domain\MonteCarlo::simulate(
            ['availableCents' => (int) ($job['available'] ?? 0), 'investedCents' => (int) ($job['invested'] ?? 0)],
            [
                'salaryCents' => (int) ($job['salary'] ?? 0),
                'paymentsPerYear' => (int) ($job['payments'] ?? 0),
                'recurringIncomeCents' => (int) ($job['incoming'] ?? 0),
                'expenseCents' => (int) ($job['outgoing'] ?? 0),
                'keptCents' => (int) ($job['kept'] ?? 0),
                'contributionCents' => (int) ($job['contribution'] ?? 0),
                'changes' => self::changesOf($job['changes'] ?? []),
            ],
            [
                'annualReturnBp' => (int) ($job['return'] ?? 0),
                'deviationBp' => (int) ($job['deviation'] ?? \Wf\Domain\MonteCarlo::DEVIATION_BP),
                'spending' => array_values(array_map(intval(...), (array) ($job['spending'] ?? []))),
            ],
            [
                'months' => (int) ($job['months'] ?? Dashboard::PROJECTION_MONTHS),
                'paths' => (int) ($job['paths'] ?? Dashboard::PROJECTION_PATHS),
                'firstMonth' => (int) ($job['firstMonth'] ?? 1),
            ],
            \Wf\Domain\MonteCarlo::source(\Wf\Domain\MonteCarlo::seed((string) ($job['seed'] ?? ''))),
        );
    }

    /**
     * Le variazioni dei mesi futuri di un calcolo in attesa, rilette come interi; il resto si scarta.
     *
     * @return list<array{month: int, incomeCents: int, expenseCents: int, keptCents: int, contributionCents: int}>
     */
    private static function changesOf(mixed $written): array
    {
        $changes = [];

        foreach (is_array($written) ? $written : [] as $change) {
            if (!is_array($change) || !isset($change['month'])) {
                continue;
            }

            $changes[] = [
                'month' => (int) $change['month'],
                'incomeCents' => (int) ($change['incomeCents'] ?? 0),
                'expenseCents' => (int) ($change['expenseCents'] ?? 0),
                'keptCents' => (int) ($change['keptCents'] ?? 0),
                'contributionCents' => (int) ($change['contributionCents'] ?? 0),
            ];
        }

        return $changes;
    }

    /** Controlla i rilievi del giorno chiuso, avvisa sopra la soglia e pulisce il deposito. */
    private function sweepViolations(bool $enforced): int
    {
        $store = $this->violations();
        $store->watch();

        return $enforced
            ? $store->purge(ViolationStore::RETENTION_DAYS)
            : $store->pending(ViolationStore::RETENTION_DAYS);
    }

    /**
     * Scrive nel diario i contatori fuori dall'abitudine, senza toccarli.
     *
     * @return int quanti scostamenti in tutto, che è il volume del giro
     */
    private function deviations(int $now): int
    {
        $to = CalendarDate::today($now - CalendarDate::DAY_SECONDS);
        $from = CalendarDate::today($now - self::observedSeconds());
        $counts = [];

        foreach ($this->metrics()->daily(Metric::REQUEST, $from, $to) as $row) {
            $counts[$row['route'] . ' ' . $row['outcome']][$row['day']] = $row['hits'];
        }

        $found = [];

        foreach ($counts as $name => $days) {
            $scan = Anomalies::scan(Anomalies::series($days, $from, $to));

            foreach ($scan['signals'] as $signal) {
                $found[] = $name . ' ' . $signal['day'] . ' ' . $signal['direction']
                    . ' ' . $signal['value'] . ' invece di ' . $signal['usual'];
            }
        }

        if ($found !== []) {
            $this->context->logger()->write(
                Logger::WARNING,
                Scheduled::DEVIATIONS,
                'success',
                'Contatori fuori dall\'abitudine delle settimane precedenti: ' . implode('; ', $found) . '.',
            );
        }

        return count($found);
    }

    /** Quanti secondi indietro guarda la ricerca degli scostamenti. */
    private static function observedSeconds(): int
    {
        return (Anomalies::WINDOW_WEEKS * Anomalies::WEEK_DAYS + 1) * CalendarDate::DAY_SECONDS;
    }

    /**
     * I sei segnali di sicurezza dell'ultima ora, ciascuno con la sua soglia; sopra la soglia scatta l'allarme.
     *
     * @return int quanti segnali stanno sopra la propria soglia, che è il volume del giro
     */
    private function signals(): int
    {
        $events = $this->context->events();
        $window = 3600;

        $refused = $events->countedSince(Authentication::EVENT, EventLog::DENIED, $window);

        $counted = [
            'accessi rifiutati' => $refused,
            'azioni negate' => max(0, $events->deniedSince($window) - $refused),
            'cambi di ruolo' => $events->countedSince(Memberships::ROLE_EVENT, EventLog::SUCCESS, $window),
            'accessi da un contesto nuovo' => $events->countedSince(Login::NEW_CONTEXT_EVENT, EventLog::SUCCESS, $window)
                + $events->countedSince(Authentication::IMPOSSIBLE_EVENT, EventLog::SUCCESS, $window),
            'esportazioni' => $events->countedSince(Export::EVENT, EventLog::SUCCESS, $window)
                + $events->countedSince(Csv::EXPORT_EVENT, EventLog::SUCCESS, $window),
            'violazioni della politica dei contenuti' => $this->violationHits(),
        ];

        $thresholds = [
            'accessi rifiutati' => 100,
            'azioni negate' => 20,
            'cambi di ruolo' => 5,
            'accessi da un contesto nuovo' => 20,
            'esportazioni' => 20,
            'violazioni della politica dei contenuti' => 200,
        ];

        $over = [];

        foreach ($thresholds as $signal => $threshold) {
            if ($counted[$signal] > $threshold) {
                $over[] = $signal . ': ' . $counted[$signal] . ' oltre ' . $threshold;
            }
        }

        if ($over !== []) {
            $message = 'Segnali di sicurezza sopra soglia nell\'ultima ora: ' . implode('; ', $over) . '.';

            $this->context->logger()->write(Logger::ERROR, Scheduled::SIGNALS, 'success', $message);

            error_log('<1>klyra: ' . $message);
        }

        return count($over);
    }

    /** Le violazioni della politica dei contenuti segnalate oggi, sommate. */
    private function violationHits(): int
    {
        $total = 0;

        foreach ($this->violations()->window(1) as $row) {
            $total += $row['hits'];
        }

        return $total;
    }

    /**
     * Conta i disaccordi interni e li scrive nel verbale, senza correggerli.
     *
     * @return int quanti disaccordi in tutto, che è il volume del giro
     */
    private function reconcile(int $now): int
    {
        $book = $this->context->divergences();
        $found = [
            Reconciliation::FOREIGN_ACCOUNT => $book->foreignAccounts(),
            Reconciliation::AMOUNT_HISTORY => $book->amountHistory(),
            Reconciliation::EXPIRED_SESSION => $book->expiredSessions(Reconciliation::sweptBy($now)),
            Reconciliation::ORPHAN_CACHE => [
                'divergences' => $this->context->cache()->orphans(),
                'owners' => null,
            ],
        ];

        foreach ($found as $check => $counts) {
            $book->record($check, $counts['divergences'], $counts['owners'], $now);
        }

        $total = Reconciliation::total($found);

        if ($total > 0) {
            $this->context->logger()->write(
                Logger::ERROR,
                Scheduled::RECONCILE,
                'failure',
                'Disaccordi interni contati, nessuno corretto: ' . Reconciliation::detail($found) . '.',
            );
        }

        if ($found[Reconciliation::AMOUNT_HISTORY]['divergences'] > 0) {
            foreach ($book->amountHistoryRows() as $row) {
                $this->context->logger()->write(
                    Logger::ERROR,
                    Scheduled::RECONCILE,
                    'failure',
                    'Importo del movimento ' . $row['recurring'] . ' dello spazio ' . $row['workspace']
                    . ' diverso dall\'ultimo annotato nel suo storico.',
                );
            }
        }

        return $total;
    }

    /**
     * Riscrive un lotto di valori con la chiave in vigore; un valore che non si apre viene segnalato a ogni giro.
     *
     * @return int quanti valori sono passati alla chiave in vigore
     */
    private function rotate(): int
    {
        $done = Rotation::rewrite($this->context->database(), $this->context->encryption());

        if ($done['unreadable'] > 0) {
            $this->context->logger()->write(
                Logger::ERROR,
                self::EVENT,
                'failure',
                'Valori cifrati non apribili con nessuna chiave configurata: ' . $done['unreadable'] . '.',
            );
        }

        return $done['rewritten'];
    }

    /** Se le righe scadute si cancellano davvero. */
    private function enforced(): bool
    {
        return $this->context->config()->flag(ConfigSchema::APP_RETENTION_ENFORCED);
    }
}
