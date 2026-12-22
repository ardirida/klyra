<?php
declare(strict_types=1);

namespace Wf\Http;

use Throwable;
use Wf\Core\ConflictError;
use Wf\Core\FileCache;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\NotFoundError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\EventLog;
use Wf\Data\Freshness;
use Wf\Data\Goals as GoalStore;
use Wf\Data\Operations;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Repository;
use Wf\Data\Scenarios as ScenarioStore;
use Wf\Data\Settings as SettingsStore;
use Wf\Data\Trash as TrashStore;
use Wf\Data\Version;
use Wf\Domain\Budget;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Liquidity;
use Wf\Domain\Money;
use Wf\Domain\MonteCarlo;
use Wf\Domain\Movement;
use Wf\Domain\Projection;
use Wf\Domain\Quota;
use Wf\Domain\SafeText;
use Wf\Domain\Scenario;
use Wf\Domain\Schedule;
use Wf\Domain\Series;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\Session;
use Wf\View\Companion;
use Wf\View\Component;
use Wf\View\Conflict;
use Wf\View\Continuity;
use Wf\View\Formatter;

/**
 * Gli scenari: la domanda «e se invece», scritta una volta e riletta quando serve.
 * Uno scenario sposta i parametri e fa girare i modelli di sempre, così la differenza misura solo lo scostamento.
 */
final class Scenarios
{
    use ListScreen;
    use SavingsScreen;
    use ScreenCard;

    /** Il nome dello scenario. */
    public const NAME_FIELD = 'name';

    /** Il campo nascosto con lo scenario di cui parla l'invio. */
    public const IDENTIFIER_FIELD = 'scenario';

    /** La lunghezza massima del nome, come la colonna. */
    public const NAME_MAX = 120;

    /** Gli eventi nel registro delle azioni. */
    public const CREATE_EVENT = 'scenario.create';
    public const UPDATE_EVENT = 'scenario.update';
    public const DELETE_EVENT = 'scenario.delete';

    /** L'identificativo del messaggio di esito. */
    private const NOTICE_ID = 'scenarios-notice';

    /** Gli identificativi dei moduli, prefisso dei loro campi. */
    private const CREATE_FORM = 'scenario-new';
    private const EDIT_FORM = 'scenario-edit';
    private const DELETE_FORM = 'scenario-delete';
    private const PICK_FORM = 'scenario-pick';

    /** Mesi non contati: non c'è nessun obiettivo. */
    private const NO_GOAL = ScreenReason::Nogoal->value;

    /** Mesi non contati: il conto dell'obiettivo è in un'altra valuta. */
    private const OTHER_CURRENCY = ScreenReason::Othercurrency->value;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La scheda di uno scenario. */
    public function show(): Response
    {
        $this->identity();
        $row = $this->found($this->identifierIn($this->context->segment()));

        return Response::html(Response::STATUS_OK, $this->scenarioPage(
            $row,
            $this->valuesOf($row),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /** Due scenari affiancati con la loro differenza. È una navigazione: i valori stanno nella stringa di ricerca. */
    public function compare(): Response
    {
        $this->identity();

        return Response::html(Response::STATUS_OK, $this->comparisonPage());
    }

    /** L'inserimento di uno scenario nuovo. */
    public function create(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $quota = Quota::state($store->count(), Quota::SCENARIOS);

        if ($quota['full']) {
            $this->deny(self::CREATE_EVENT, 'Inserimento di uno scenario oltre il limite dichiarato.');

            return $this->backToList(Routes::FULL);
        }

        $submitted = $this->submitted();
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::CREATE_EVENT, 'Campi non validi nell\'inserimento di uno scenario.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->listPage($submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::CREATE_EVENT,
                fn (): array => ['scenario' => $store->create(
                    $submitted[self::NAME_FIELD],
                    $this->shiftsIn($submitted),
                )],
            );
        } catch (ConflictError) {
            return $this->takenName($submitted, null);
        }

        $written = (int) $done['result']['scenario'];

        $this->done($done, self::CREATE_EVENT, $identity, $written, 'Scenario inserito.');

        return $this->backToScenario($written, Routes::CREATED);
    }

    /** La riscrittura di uno scenario esistente. */
    public function save(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $row = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $row['id'];

        $submitted = Conflict::resolve(
            $this->submitted(),
            $this->valuesOf($row),
            Conflict::taken(array_keys($this->blank()), $this->context->form(...)),
        );
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Campi non validi nella riscrittura di uno scenario.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->scenarioPage($row, $submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->rewrite($store, $id, $revision, $submitted);
        } catch (ConflictError $clash) {
            if ($store->nameTaken($submitted[self::NAME_FIELD], $id)) {
                return $this->takenName($submitted, $row);
            }

            return $this->clashed($clash, $id, $revision, $submitted);
        }

        $this->done($done, self::UPDATE_EVENT, $identity, $id, 'Scenario riscritto.');

        return $this->backToScenario($id, Routes::SAVED);
    }

    /**
     * Riscrive lo scenario dentro l'operazione con la sua chiave, così un invio ripetuto non scrive due volte.
     *
     * @param array<string, string> $submitted
     * @return array{result: array<string, mixed>, replayed: bool}
     */
    private function rewrite(ScenarioStore $store, int $id, int $revision, array $submitted): array
    {
        return $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::UPDATE_EVENT,
            function () use ($store, $id, $revision, $submitted): array {
                $store->update(
                    $id,
                    $revision,
                    $submitted[self::NAME_FIELD],
                    $this->shiftsIn($submitted),
                );

                return ['scenario' => $id];
            },
        );
    }

    /** Un gesto su una revisione vecchia: si mostra la scheda aggiornata, oppure resta il rifiuto. */
    private function elsewhere(ConflictError $clash, string $event, int $id, int $revision): Response
    {
        if ((int) $this->found($id)['version'] === $revision) {
            throw $clash;
        }

        $this->deny($event, 'Gesto sullo stato costruito su una revisione vecchia.');

        return $this->backToScenario($id, Routes::ELSEWHERE);
    }

    /** Toglie uno scenario. */
    public function remove(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $row = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $row['id'];

        $now = $this->context->now();

        try {
            $done = $this->operations()->once(
                $now,
                $this->operationKey(),
                self::DELETE_EVENT,
                function () use ($store, $id, $revision, $now): array {
                    $store->delete($id, $revision, Session::stamp($now));

                    return ['scenario' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::DELETE_EVENT, $id, $revision);
        }

        $this->done($done, self::DELETE_EVENT, $identity, $id, 'Scenario cancellato.');

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SCENARIOS . '?' . Routes::OUTCOME . '=' . Routes::DELETED
                . '&' . Routes::UNDO . '=' . rawurlencode((string) $row['public_id']),
        );
    }

    /**
     * Il conflitto di scrittura: la stessa scheda con i valori scritti e il confronto campo per campo.
     *
     * @param array<string, string> $submitted
     */
    private function clashed(ConflictError $clash, int $id, int $revision, array $submitted): Response
    {
        $current = $this->found($id);

        if ((int) $current['version'] === $revision) {
            throw $clash;
        }

        $this->deny(self::UPDATE_EVENT, 'Riscrittura di uno scenario costruita su una revisione vecchia.');

        $block = Conflict::composed(
            self::EDIT_FORM . '-conflict',
            $this->fieldsFor(self::EDIT_FORM, $submitted, []),
            ['submitted' => $submitted, 'current' => $this->valuesOf($current), 'veiled' => $this->context->concealed()],
            $this->context->text(...),
            $this->scenarioPath($id),
        );

        return Response::html(Response::STATUS_CONFLICT, $this->scenarioPage($current, $submitted, [], $this->toast(
            self::NOTICE_ID,
            Component::TONE_WARNING,
            'notice.attention',
            $this->context->text('scenarios.conflict'),
        ), $block));
    }

    /**
     * La risposta a un nome già usato, che è un campo da correggere.
     *
     * @param array<string, string>     $submitted
     * @param array<string, mixed>|null $row lo scenario aperto, oppure null se se ne stava creando uno
     */
    private function takenName(array $submitted, ?array $row): Response
    {
        $this->deny(
            $row === null ? self::CREATE_EVENT : self::UPDATE_EVENT,
            'Nome di scenario già presente.',
        );

        $errors = [self::NAME_FIELD => 'scenarios.field.name.taken'];

        return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $row === null
            ? $this->listPage($submitted, $errors, $this->refusal())
            : $this->scenarioPage($row, $submitted, $errors, $this->refusal()));
    }

    /**
     * La pagina dell'elenco, con il consumo del limite e il modulo per un nuovo scenario.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listPage(array $values, array $errors, ?string $notice): string
    {
        $this->context->streamHead();

        $store = $this->store();
        $base = $this->base();
        $page = $store->page($this->context->query(Routes::CURSOR), null);
        $quota = Quota::state($store->count(), Quota::SCENARIOS);

        $notices = [];

        if ($notice !== null) {
            $notices[] = $notice;
        }

        $limitNotice = $this->limitNotice($quota);

        if ($limitNotice !== null) {
            $notices[] = $limitNotice;
        }

        return Response::view(__DIR__ . '/../View/scenarios.php', $this->frame('scenarios.title') + [
            'intro' => $this->context->text('scenarios.intro'),
            'notices' => $notices,
            'baseText' => $this->baseText($base),
            'quotaText' => $this->limitText('scenarios.quota', $quota),
            'compareLabel' => $this->context->text('scenarios.compare.open'),
            'comparePath' => $this->comparePath(null, null, null),
            'list' => $this->listCard($page, $base),
            'more' => $page['next'] === null ? null : [
                'label' => $this->context->text('scenarios.more'),
                'path' => $this->listPath($page['next']),
            ],
            'form' => $quota['full']
                ? null
                : ($this->writes()
                    ? $this->createCard($values, $errors)
                    : $this->context->denied(Permissions::SCENARIOS_WRITE, 'scenarios.create.title')),
        ]);
    }

    /**
     * La pagina di uno scenario, con i moduli per riscriverlo o toglierlo.
     *
     * @param array<string, mixed>  $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function scenarioPage(array $row, array $values, array $errors, ?string $notice, ?string $conflict = null): string
    {
        $this->context->streamHead();

        $base = $this->base();
        $shifts = ScenarioStore::shiftsOf($row);
        $goal = $this->chosenGoal();
        $here = $this->outcome($base, $shifts, $goal);
        $origin = $this->outcome($base, Scenario::unchanged(), $goal);
        $id = (int) $row['id'];

        return Response::view(__DIR__ . '/../View/scenario.php', $this->frame('scenarios.one.title') + [
            'companion' => $this->companion($id),
            'heading' => (string) $row['name'],
            'continuity' => Continuity::name(Continuity::SCENARIO, $id),
            'notices' => $notice === null ? [] : [$notice],
            'shifts' => $this->shiftsCard($base, $shifts, $here),
            'outcome' => $this->outcomeCard($here, $origin, $goal, $base['currency']),
            'band' => $this->bandCard($base, $here),
            'form' => $this->writes()
                ? $this->editCard($row, $values, $errors, $conflict)
                : $this->context->denied(Permissions::SCENARIOS_WRITE, 'scenarios.edit.title'),
            'removal' => $this->writes() ? $this->removalCard($row, $id) : null,
            'compareLabel' => $this->context->text('scenarios.compare.this'),
            'comparePath' => $this->comparePath((string) $id, Routes::BASE_SIDE, $goal),
            'backLabel' => $this->context->text('scenarios.back'),
            'backPath' => Routes::SCENARIOS,
        ]);
    }

    /**
     * La pagina del confronto. Qui la simulazione non gira: la larghezza della fascia sarebbe uguale per i due lati.
     */
    private function comparisonPage(): string
    {
        $this->context->streamHead();

        $base = $this->base();
        $goal = $this->chosenGoal();
        $choices = $this->store()->choices();
        $first = $this->sideIn(Routes::FIRST_SIDE, $choices);
        $second = $this->sideIn(Routes::SECOND_SIDE, $choices);

        $left = $this->outcome($base, $first['shifts'], $goal);
        $right = $this->outcome($base, $second['shifts'], $goal);

        return Response::view(__DIR__ . '/../View/comparison.php', $this->frame('scenarios.compare.title') + [
            'heading' => $this->context->text('scenarios.compare.heading'),
            'intro' => $this->context->text('scenarios.compare.intro'),
            'picker' => [
                'action' => Routes::SCENARIOS_COMPARE,
                'legend' => $this->context->text('scenarios.compare.pick'),
                'fields' => $this->pickerFields($choices, $first, $second, $goal),
                'submit' => $this->context->text('scenarios.compare.submit'),
            ],
            'comparison' => $this->comparisonCard([$first, $second], [$left, $right], $goal, $base['currency']),
            'backLabel' => $this->context->text('scenarios.back'),
            'backPath' => Routes::SCENARIOS,
        ]);
    }

    /** L'elenco accanto alla scheda, con i soli nomi per non calcolare decine di proiezioni. */
    private function companion(int $current): string
    {
        $choices = $this->store()->choices();
        $rows = [];

        foreach (array_slice($choices, 0, Companion::ROWS_MAX) as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'value' => null,
                'path' => $this->scenarioPath((int) $row['id']),
            ];
        }

        return Companion::panel(
            [
                'id' => 'companion-scenarios',
                'title' => $this->context->text('scenarios.title'),
                'subject' => Continuity::SCENARIO,
            ],
            $rows,
            $current,
            count($choices) <= Companion::ROWS_MAX ? null : [
                'label' => $this->context->text('companion.rest'),
                'path' => Routes::SCENARIOS,
            ],
            $this->context->text('companion.empty'),
        );
    }

    /**
     * I parametri del caso base, letti una volta per richiesta, con entrate e uscite già mensili.
     *
     * @return array{available: int, invested: int, salary: int, payments: int, incoming: int, outgoing: int, kept: int, contribution: int, changes: list<array{month: int, incomeCents: int, expenseCents: int, keptCents: int, contributionCents: int}>, rate: int, firstMonth: int, currency: string}
     */
    private function base(): array
    {
        $membership = $this->membership();
        $settings = $this->context->settings();
        $plan = $settings === null
            ? ['income' => 0, 'payments' => 0, 'months' => 0]
            : $settings->plan();

        $accounts = new AccountStore($this->context->database(), $membership);
        $recurring = new RecurringStore($this->context->database(), $membership);
        $today = CalendarDate::today($this->context->now());

        $wealth = Liquidity::wealth($accounts->groups(), $this->currency());
        $monthly = Movement::monthly($recurring->monthlyGroups($today));
        $buckets = Budget::buckets($recurring->bucketGroups($today));

        return [
            'available' => (int) $wealth['available'],
            'invested' => (int) $wealth['locked'],
            'salary' => (int) $plan['income'],
            'payments' => (int) $plan['payments'],
            'incoming' => (int) $monthly['incomingShare'],
            'outgoing' => (int) $monthly['total'],
            'kept' => (int) $buckets['kept'],
            'contribution' => (int) $buckets['invested'],
            'changes' => Movement::changes($recurring->changing($today), $today, Dashboard::PROJECTION_MONTHS),
            'rate' => $settings === null ? SettingsStore::RETURN_BP : $settings->expectedReturn(),
            'firstMonth' => $this->nextSolarMonth(),
            'currency' => $this->currency(),
        ];
    }

    /**
     * Dove porta uno scenario: quanto resta ogni mese, il patrimonio e i mesi all'obiettivo, con i modelli di sempre.
     *
     * @param array<string, mixed>      $base
     * @param array<string, int>        $shifts
     * @param array<string, mixed>|null $goal l'obiettivo su cui contare i mesi, oppure null
     * @return array{incoming: int, outgoing: int, raised: int, rate: int, monthly: int, wealth: ?int, wealthReason: ?string, months: ?int, monthsReason: ?string, date: ?string}
     */
    private function outcome(array $base, array $shifts, ?array $goal): array
    {
        $setAside = (int) $base['kept'] + (int) $base['contribution'];
        $applied = Scenario::apply($base['incoming'], $base['outgoing'], $base['rate'], $shifts, $setAside);

        $monthly = Budget::monthlyFlow((int) $base['salary'], (int) $base['payments'], $applied['incoming'], $applied['outgoing'])['net'];

        $wealth = Projection::wealth(
            ['availableCents' => (int) $base['available'], 'investedCents' => (int) $base['invested']],
            [
                'salaryCents' => (int) $base['salary'],
                'paymentsPerYear' => (int) $base['payments'],
                'recurringIncomeCents' => $applied['incoming'],
                'expenseCents' => $applied['outgoing'],
                'keptCents' => (int) $base['kept'],
                'contributionCents' => (int) $base['contribution'],
                'changes' => $base['changes'],
            ],
            $applied['rate'],
            Dashboard::PROJECTION_MONTHS,
            (int) $base['firstMonth'],
        );

        [$months, $reason] = $this->monthsTo($goal, Budget::monthlySaving($monthly, $setAside), $applied['rate'], (string) $base['currency']);

        return [
            'incoming' => $applied['incoming'],
            'outgoing' => $applied['outgoing'],
            'raised' => $applied['raised'],
            'rate' => $applied['rate'],
            'monthly' => $monthly,
            'wealth' => $wealth['value'],
            'wealthReason' => $wealth['reason'],
            'months' => $months,
            'monthsReason' => $reason,
            'date' => $months === null ? null : Schedule::afterMonths($this->today(), $months),
        ];
    }

    /**
     * I mesi che mancano all'obiettivo, oppure il motivo per cui non si contano.
     *
     * @param array<string, mixed>|null $goal
     * @param int $saving quello che si mette da parte ogni mese, come lo conta Budget::monthlySaving()
     * @return array{0: ?int, 1: ?string}
     */
    private function monthsTo(?array $goal, int $saving, int $rateBp, string $currency): array
    {
        if ($goal === null) {
            return [null, self::NO_GOAL];
        }

        $saved = $this->savedOn($goal, $currency);

        if ($saved === null) {
            return [null, self::OTHER_CURRENCY];
        }

        $estimate = Projection::goal((int) $goal['amount_cents'], $saved, $saving, $rateBp);

        return [$estimate['value'], $estimate['reason']];
    }

    /**
     * La fascia sotto uno scenario, ripresa dalla cache oppure calcolata. Il seme dipende solo dai valori del calcolo.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $outcome
     * @return array<string, mixed>
     */
    private function band(array $base, array $outcome): array
    {
        $membership = $this->membership();
        $moment = (new Freshness($this->context->database(), $membership))->moment();

        $parameters = [
            'available' => (int) $base['available'],
            'invested' => (int) $base['invested'],
            'salary' => (int) $base['salary'],
            'payments' => (int) $base['payments'],
            'incoming' => (int) $outcome['incoming'],
            'outgoing' => (int) $outcome['outgoing'],
            'kept' => (int) $base['kept'],
            'contribution' => (int) $base['contribution'],
            'changes' => $base['changes'],
            'return' => (int) $outcome['rate'],
            'deviation' => MonteCarlo::DEVIATION_BP,
            'spending' => $this->spending(new RecurringStore($this->context->database(), $membership)),
            'months' => Dashboard::PROJECTION_MONTHS,
            'paths' => Dashboard::PROJECTION_PATHS,
            'firstMonth' => (int) $base['firstMonth'],
        ];

        $description = FileCache::print(
            Dashboard::PROJECTION_CALCULATION,
            $membership->workspaceId,
            $parameters,
            $moment ?? '',
        );
        $seed = FileCache::print(Dashboard::PROJECTION_CALCULATION, $membership->workspaceId, $parameters, '');

        $key = FileCache::keyOf($description);
        $band = $this->context->cache()->peek($key, Dashboard::PROJECTION_TTL_SECONDS);

        if ($band === null) {
            $this->context->scheduled()->defer($key, $parameters + ['seed' => $seed]);

            return ['value' => null, 'reason' => 'pending', 'monthsOfData' => 0];
        }

        return $band;
    }

    /**
     * La serie mensile delle spese passate. Uno storico incompleto non dà nessuna serie, per non stringere la fascia.
     *
     * @return list<int>
     */
    private function spending(RecurringStore $store): array
    {
        $history = $store->amountHistory();
        $last = Series::month($this->today());

        if ($last === null || !$history['complete']) {
            return [];
        }

        return Series::spending($history['rows'], $last)['values'];
    }

    /**
     * Il riquadro di che cosa lo scenario sposta, con il valore di partenza e quello di arrivo.
     *
     * @param array<string, mixed> $base
     * @param array<string, int>   $shifts
     * @param array<string, mixed> $outcome
     */
    private function shiftsCard(array $base, array $shifts, array $outcome): string
    {
        $currency = (string) $base['currency'];

        if (Scenario::still($shifts)) {
            return $this->card('scenarios.shifts.title', Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('scenarios.shifts.empty.title'),
                'text' => $this->context->text('scenarios.shifts.empty.text'),
                'action' => ['label' => $this->context->text('scenarios.shifts.empty.action'), 'path' => '#' . self::EDIT_FORM],
            ]), null);
        }

        $rows = $this->shiftRows($base, $shifts, $outcome, $currency);

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('scenarios.shifts.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('scenarios.column.lever'), 'numeric' => false],
                ['label' => $this->context->text('scenarios.column.shift'), 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.before'), 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.after'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $this->card('scenarios.shifts.title', $table, $this->context->text('scenarios.shifts.note'));
    }

    /**
     * Le quattro righe delle leve: scostamento, partenza e arrivo.
     *
     * @param array<string, mixed> $base
     * @param array<string, int>   $shifts
     * @param array<string, mixed> $outcome
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function shiftRows(array $base, array $shifts, array $outcome, string $currency): array
    {
        return [
            $this->shiftRow(
                'income',
                $this->signed((int) $shifts[Scenario::INCOME], $currency),
                $this->context->amount((int) $base['incoming'], $currency),
                $this->context->amount((int) $outcome['incoming'], $currency),
            ),

            $this->shiftRow(
                'expenseShare',
                $this->signedPercent((int) $shifts[Scenario::EXPENSE_SHARE]),
                $this->context->amount((int) $base['outgoing'], $currency),
                $this->context->amount((int) $outcome['raised'], $currency),
            ),
            $this->shiftRow(
                'expense',
                $this->signed((int) $shifts[Scenario::EXPENSE], $currency),
                $this->context->amount((int) $outcome['raised'], $currency),
                $this->context->amount((int) $outcome['outgoing'], $currency),
            ),
            $this->shiftRow(
                'returnRate',
                $this->signedPercent((int) $shifts[Scenario::RETURN_RATE]),
                $this->percent((int) $base['rate']),
                $this->percent((int) $outcome['rate']),
            ),
        ];
    }

    /**
     * Una riga degli scostamenti.
     *
     * @return array{cells: list<string>, current: bool}
     */
    private function shiftRow(string $lever, string $shift, string $before, string $after): array
    {
        return [
            'cells' => [
                $this->context->text('scenarios.field.' . $lever . '.label'),
                $shift,
                $before,
                $after,
            ],
            'current' => false,
        ];
    }

    /**
     * Il riquadro di dove porta lo scenario, accanto al caso base.
     *
     * @param array<string, mixed>      $here
     * @param array<string, mixed>      $origin
     * @param array<string, mixed>|null $goal
     */
    private function outcomeCard(array $here, array $origin, ?array $goal, string $currency): string
    {
        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('scenarios.outcome.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('scenarios.column.matter'), 'numeric' => false],
                ['label' => $this->context->text('scenarios.column.base'), 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.scenario'), 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.gap'), 'numeric' => true],
            ],
            'rows' => $this->outcomeRows($origin, $here, $goal, $currency),
        ]);

        return $this->card('scenarios.outcome.title', $table, $this->assumptionText($goal, $currency));
    }

    /**
     * Le voci di confronto fra due lati con la loro distanza, uguali nella scheda e nel confronto.
     *
     * @param array<string, mixed>      $left
     * @param array<string, mixed>      $right
     * @param array<string, mixed>|null $goal
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function outcomeRows(array $left, array $right, ?array $goal, string $currency): array
    {
        $monthly = Scenario::difference((int) $right['monthly'], (int) $left['monthly']);
        $wealth = Scenario::difference($right['wealth'], $left['wealth']);
        $months = Scenario::difference($right['months'], $left['months']);

        return [
            [
                'cells' => [
                    $this->context->text('scenarios.matter.monthly'),
                    $this->context->amount((int) $left['monthly'], $currency),
                    $this->context->amount((int) $right['monthly'], $currency),
                    $this->signed((int) $monthly, $currency),
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->context->text('scenarios.matter.rate'),
                    $this->percent((int) $left['rate']),
                    $this->percent((int) $right['rate']),
                    $this->signedPercent((int) $right['rate'] - (int) $left['rate']),
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->horizonText(),
                    $this->amountOrReason($left['wealth'], $left['wealthReason'], $currency),
                    $this->amountOrReason($right['wealth'], $right['wealthReason'], $currency),
                    $wealth === null
                        ? $this->context->text('scenarios.gap.unknown')
                        : $this->signed($wealth, $currency),
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->goalText($goal),
                    $this->monthsOrReason($left['months'], $left['monthsReason']),
                    $this->monthsOrReason($right['months'], $right['monthsReason']),
                    $months === null
                        ? $this->context->text('scenarios.gap.unknown')
                        : $this->signedMonths($months),
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->context->text('scenarios.matter.date'),
                    $this->dateText($left['date']),
                    $this->dateText($right['date']),
                    $this->context->text('scenarios.gap.none'),
                ],
                'current' => false,
            ],
        ];
    }

    /**
     * Il riquadro della fascia: tre numeri invece di un disegno. Un guasto del motore non porta via la schermata.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $outcome
     */
    private function bandCard(array $base, array $outcome): string
    {
        try {
            $band = $this->band($base, $outcome);
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::WARNING,
                'forecast.band',
                'failure',
                'Simulazione dello scenario non riuscita: ' . $failure->getMessage(),
                $this->context->identity(),
            );

            return $this->missingBand('unavailable', 0);
        }

        if ($band['value'] === null) {
            return $this->missingBand((string) $band['reason'], (int) $band['monthsOfData']);
        }

        $currency = (string) $base['currency'];
        $years = MonteCarlo::horizonYears((int) $band['monthsOfData'], Dashboard::PROJECTION_YEARS);
        $last = $years * Frequency::MONTHS - 1;
        $rows = [];

        foreach ([MonteCarlo::LOWER, MonteCarlo::MEDIAN, MonteCarlo::UPPER] as $level) {
            $rows[] = [
                'cells' => [
                    $this->context->text('scenarios.band.level.' . $level),
                    $this->context->amount((int) $band['bands'][$level][$last], $currency),
                ],
                'current' => false,
            ];
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('scenarios.band.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('scenarios.band.column.level'), 'numeric' => false],
                ['label' => $this->context->plural('scenarios.band.column.wealth', $years), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $this->card('scenarios.band.title', $table, $this->bandNote((int) $band['monthsOfData'], $years));
    }

    /** Il riquadro che dice perché la fascia manca. */
    private function missingBand(string $reason, int $months): string
    {
        return $this->card('scenarios.band.title', Component::render(Component::EMPTY_STATE, [
            'filtered' => false,
            'title' => $this->context->text('scenarios.band.empty.title'),
            'text' => $this->context->text('scenarios.band.reason.' . $reason, ['months' => (string) $months]),
            'action' => $reason === Projection::NO_INCOME
                ? ['label' => $this->context->text('scenarios.band.empty.action'), 'path' => Routes::SETTINGS]
                : ['label' => $this->context->text('scenarios.band.empty.edit'), 'path' => '#' . self::EDIT_FORM],
        ]), $this->context->text('scenarios.band.empty.note'));
    }

    /** La riga con storico, volatilità e anni su cui poggia la fascia. */
    private function bandNote(int $months, int $years): string
    {
        return $this->context->plural('scenarios.band.note', $months, [
            'horizon' => $this->context->plural('scenarios.band.span', $years),
            'swing' => $this->percent(MonteCarlo::DEVIATION_BP),
        ]);
    }

    /**
     * Il riquadro del confronto: le stesse voci per i due lati e la distanza, letta da sinistra a destra.
     *
     * @param array{0: array{label: string, shifts: array<string, int>, value: string}, 1: array{label: string, shifts: array<string, int>, value: string}} $choices
     * @param array{0: array<string, mixed>, 1: array<string, mixed>} $outcomes
     * @param array<string, mixed>|null $goal
     */
    private function comparisonCard(array $choices, array $outcomes, ?array $goal, string $currency): string
    {
        [$first, $second] = $choices;
        [$left, $right] = $outcomes;

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('scenarios.compare.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('scenarios.column.matter'), 'numeric' => false],
                ['label' => $first['label'], 'numeric' => true],
                ['label' => $second['label'], 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.difference'), 'numeric' => true],
            ],
            'rows' => $this->outcomeRows($left, $right, $goal, $currency),
        ]);

        return $this->card(
            'scenarios.compare.card',
            $table,
            $this->directionText($first, $second) . ' ' . $this->assumptionText($goal, $currency),
        );
    }

    /**
     * I tre comandi per scegliere che cosa confrontare.
     *
     * @param list<array{id: int, name: string}> $choices
     * @param array{label: string, shifts: array<string, int>, value: string} $first
     * @param array{label: string, shifts: array<string, int>, value: string} $second
     * @param array<string, mixed>|null $goal
     */
    private function pickerFields(array $choices, array $first, array $second, ?array $goal): string
    {
        $sides = array_merge(
            [['value' => Routes::BASE_SIDE, 'label' => $this->context->text('scenarios.side.base')]],
            array_map(
                static fn (array $choice): array => [
                    'value' => (string) $choice['id'],
                    'label' => $choice['name'],
                ],
                $choices,
            ),
        );

        $goals = array_merge(
            [['value' => '', 'label' => $this->context->text('scenarios.side.none')]],
            array_map(
                static fn (array $row): array => [
                    'value' => (string) (int) $row['id'],
                    'label' => (string) $row['name'],
                ],
                $this->activeGoals(),
            ),
        );

        return Component::fields([
            $this->choiceField(Routes::FIRST_SIDE, 'scenarios.compare.first', $first['value'], $sides),
            $this->choiceField(Routes::SECOND_SIDE, 'scenarios.compare.second', $second['value'], $sides),
            $this->choiceField(
                Routes::TARGET,
                'scenarios.compare.target',
                $goal === null ? '' : (string) (int) $goal['id'],
                $goals,
            ),
        ], $this->context->text('field.optional'));
    }

    /**
     * Una tendina del confronto.
     *
     * @param list<array{value: string, label: string}> $options
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function choiceField(string $name, string $key, string $value, array $options): array
    {
        return [Component::FIELD, [
            'id' => self::PICK_FORM . '-' . $name,
            'name' => $name,
            'label' => $this->context->text($key . '.label'),
            'type' => 'select',
            'value' => $value,
            'hint' => $this->context->text($key . '.hint'),
            'error' => null,
            'required' => false,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => $options,
        ]];
    }

    /**
     * L'elenco degli scenari, con la distanza dal caso base per capire quali aprire.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @param array<string, mixed> $base
     */
    private function listCard(array $page, array $base): string
    {
        if ($page['rows'] === []) {
            return Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('scenarios.empty.title'),
                'text' => $this->context->text('scenarios.empty.text'),
                'action' => ['label' => $this->context->text('scenarios.empty.action'), 'path' => '#' . self::CREATE_FORM],
            ]);
        }

        $currency = (string) $base['currency'];
        $origin = $this->outcome($base, Scenario::unchanged(), null);
        $rows = [];

        foreach ($page['rows'] as $row) {
            $here = $this->outcome($base, ScenarioStore::shiftsOf($row), null);
            $gap = Scenario::difference($here['wealth'], $origin['wealth']);

            $rows[] = [
                'cells' => [
                    [
                        'text' => (string) $row['name'],
                        'path' => $this->scenarioPath((int) $row['id']),
                        'continuity' => Continuity::name(Continuity::SCENARIO, (int) $row['id']),
                    ],
                    $this->context->amount((int) $here['monthly'], $currency),
                    $this->amountOrReason($here['wealth'], $here['wealthReason'], $currency),
                    $gap === null ? $this->context->text('scenarios.gap.unknown') : $this->signed($gap, $currency),
                ],
                'current' => false,
            ];
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('scenarios.list.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('scenarios.column.name'), 'numeric' => false],
                ['label' => $this->context->text('scenarios.matter.monthly'), 'numeric' => true],
                ['label' => $this->horizonText(), 'numeric' => true],
                ['label' => $this->context->text('scenarios.column.gap'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $this->card('scenarios.list.title', $table, $this->context->text('scenarios.list.note'));
    }

    /**
     * Il modulo che scrive uno scenario.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function createCard(array $values, array $errors): string
    {
        $form = $this->formFor(
            [
                'id' => self::CREATE_FORM,
                'action' => Routes::SCENARIOS,
                'submit' => $this->context->text('scenarios.create.submit'),
                'submitting' => $this->context->text('scenarios.create.submitting'),
                'secondary' => null,
                'hidden' => [],
            ],
            $values,
            $errors,
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('scenarios.create.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('scenarios.create.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il modulo che riscrive uno scenario, con scenario e revisione nascosti.
     *
     * @param array<string, mixed>  $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editCard(array $row, array $values, array $errors, ?string $conflict = null): string
    {
        $form = $this->formFor(
            [
                'id' => self::EDIT_FORM,
                'action' => Routes::SCENARIOS_SAVE,
                'submit' => $this->context->text('scenarios.edit.submit'),
                'submitting' => $this->context->text('scenarios.edit.submitting'),
                'secondary' => ['label' => $this->context->text('scenarios.back'), 'path' => Routes::SCENARIOS],
                'hidden' => [
                    self::IDENTIFIER_FIELD => (string) (int) $row['id'],
                    Version::FIELD => (string) (int) $row['version'],
                ],
            ],
            $values,
            $errors,
            $conflict ?? '',
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('scenarios.edit.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('scenarios.edit.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il riquadro che cancella uno scenario.
     *
     * @param array<string, mixed> $row
     */
    private function removalCard(array $row, int $id): string
    {
        $form = Component::render(Component::FORM, [
            'id' => self::DELETE_FORM,
            'action' => Routes::SCENARIOS_DELETE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) (int) $row['version'],
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('scenarios.delete.submit'),
            'submitting' => $this->context->text('scenarios.delete.submitting'),
            'secondary' => null,
            'danger' => true,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('scenarios.delete.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('scenarios.delete.lead'),
            'body' => $form,
            'note' => $this->context->text('scenarios.delete.note'),
            'action' => null,
        ]);
    }

    /**
     * Il modulo dei cinque campi, uguale per inserimento e riscrittura.
     *
     * @param array{id: string, action: string, submit: string, submitting: string, secondary: array{label: string, path: string}|null, hidden: array<string, string>} $form
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function formFor(array $form, array $values, array $errors, string $prelude = ''): string
    {
        $id = $form['id'];

        return Component::render(Component::FORM, [
            'id' => $id,
            'action' => $form['action'],
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->formKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => $form['hidden'],
            'summary' => $this->context->formSummary($id, $errors),

            'fields' => $prelude . Component::fields($this->fieldsFor($id, $values, $errors), $this->context->text('field.optional')),
            'submit' => $form['submit'],
            'submitting' => $form['submitting'],
            'secondary' => $form['secondary'],
            'danger' => false,
            'guard' => true,
            'live' => null,
        ]);
    }

    /**
     * I cinque campi con valore ed errore. Le leve non sono obbligatorie: di solito se ne sposta una.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fieldsFor(string $form, array $values, array $errors): array
    {
        $field = function (string $name, bool $required) use ($form, $values, $errors): array {
            $error = $errors[$name] ?? null;

            return [Component::FIELD, [
                'id' => $form . '-' . $name,
                'name' => $name,
                'label' => $this->context->text('scenarios.field.' . $name . '.label'),
                'type' => 'text',
                'value' => $values[$name] ?? '',
                'hint' => $this->context->text('scenarios.field.' . $name . '.hint'),
                'error' => $error === null ? null : $this->context->text($error),
                'required' => $required,
                'disabled' => false,
                'autocomplete' => null,
                'inputmode' => $required ? null : 'decimal',
                'maxlength' => $required ? self::NAME_MAX : Money::MAX_LENGTH,
                'money' => in_array($name, Scenario::AMOUNT_SHIFTS, true),
                'options' => [],
            ]];
        };

        $fields = [$field(self::NAME_FIELD, true)];

        foreach (Scenario::SHIFTS as $name) {
            $fields[] = $field($name, false);
        }

        return $fields;
    }

    /**
     * Un lato del confronto letto dalla stringa di ricerca. Un valore sconosciuto vale come caso base.
     *
     * @param list<array{id: int, name: string}> $choices
     * @return array{label: string, shifts: array<string, int>, value: string}
     */
    private function sideIn(string $parameter, array $choices): array
    {
        $asked = $this->context->query($parameter);

        foreach ($choices as $choice) {
            if ($asked === (string) $choice['id']) {
                $row = $this->store()->find($choice['id']);

                if ($row !== null) {
                    return [
                        'label' => (string) $row['name'],
                        'shifts' => ScenarioStore::shiftsOf($row),
                        'value' => (string) $choice['id'],
                    ];
                }
            }
        }

        return [
            'label' => $this->context->text('scenarios.side.base'),
            'shifts' => Scenario::unchanged(),
            'value' => Routes::BASE_SIDE,
        ];
    }

    /**
     * L'obiettivo su cui contare i mesi: quello chiesto, o il primo in corso. Il valore vuoto vuol dire nessuno.
     *
     * @return array<string, mixed>|null
     */
    private function chosenGoal(): ?array
    {
        $goals = $this->activeGoals();

        if ($goals === []) {
            return null;
        }

        $asked = $this->context->query(Routes::TARGET);

        if ($asked === null) {
            return $goals[0];
        }

        foreach ($goals as $goal) {
            if ($asked === (string) (int) $goal['id']) {
                return $goal;
            }
        }

        return null;
    }

    /**
     * Gli obiettivi in corso, letti tutti insieme perché riempiono una tendina.
     *
     * @return list<array<string, mixed>>
     */
    private function activeGoals(): array
    {
        $goals = new GoalStore($this->context->database(), $this->membership());

        return $goals->page(null, Quota::GOALS, GoalStore::ACTIVE)['rows'];
    }

    /**
     * L'indirizzo del confronto con i suoi tre valori.
     *
     * @param array<string, mixed>|null $goal
     */
    private function comparePath(?string $first, ?string $second, ?array $goal): string
    {
        $query = [];

        if ($first !== null) {
            $query[Routes::FIRST_SIDE] = $first;
        }

        if ($second !== null) {
            $query[Routes::SECOND_SIDE] = $second;
        }

        if ($goal !== null) {
            $query[Routes::TARGET] = (string) (int) $goal['id'];
        }

        return $query === []
            ? Routes::SCENARIOS_COMPARE
            : Routes::SCENARIOS_COMPARE . '?' . http_build_query($query);
    }

    /** L'indirizzo dell'elenco, con il segnalibro se c'è. */
    private function listPath(?string $cursor): string
    {
        return $cursor === null
            ? Routes::SCENARIOS
            : Routes::SCENARIOS . '?' . http_build_query([Routes::CURSOR => $cursor]);
    }

    /** L'indirizzo della scheda di uno scenario. */
    private function scenarioPath(int $id): string
    {
        return Routes::SCENARIOS . '/' . $id;
    }

    /** Il ritorno all'elenco con l'esito. */
    private function backToList(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SCENARIOS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il ritorno alla scheda con l'esito. */
    private function backToScenario(int $id, string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, $this->scenarioPath($id) . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il messaggio con l'esito di un invio. */
    private function noticeFor(?string $outcome, ?string $item = null): ?string
    {
        $notice = match ($outcome) {
            Routes::CREATED => [Component::TONE_SUCCESS, 'notice.done', 'scenarios.created'],
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'scenarios.saved'],
            Routes::DELETED => [Component::TONE_SUCCESS, 'notice.done', 'scenarios.deleted'],
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'scenarios.restored'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'scenarios.full'],
            Routes::ELSEWHERE => [Component::TONE_WARNING, 'notice.attention', 'scenarios.elsewhere'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return $this->toast(
            self::NOTICE_ID,
            $tone,
            $title,
            $this->context->text($text),
            $outcome === Routes::DELETED ? $this->undoFor($item) : null,
        );
    }

    /**
     * L'annullamento da offrire nel messaggio, deciso dall'istante della cancellazione letto dal database.
     *
     * @return array{label: string, path: string, token: string, tokenField: string, fields: array<string, string>}|null
     */
    private function undoFor(?string $item): ?array
    {
        if ($item === null) {
            return null;
        }

        $trash = new TrashStore($this->context->database(), $this->membership());

        return Trash::undo(
            TrashStore::SCENARIO,
            $item,
            $trash->deletedAt(TrashStore::SCENARIO, $item),
            $this->context->now(),
            [
                'token' => $this->context->csrfToken(),
                'label' => $this->context->text('trash.undo'),
            ],
        );
    }

    /** Il messaggio di un invio rifiutato. */
    private function refusal(): string
    {
        return $this->toast(
            self::NOTICE_ID,
            Component::TONE_DANGER,
            'notice.failed',
            $this->context->text('scenarios.invalid'),
        );
    }

    /**
     * L'avviso sul limite, solo quando ci si avvicina o è raggiunto.
     *
     * @param array<string, mixed> $quota
     */
    private function limitNotice(array $quota): ?string
    {
        if ($quota['full']) {
            return $this->toast(null, Component::TONE_DANGER, 'notice.failed', $this->limitText('scenarios.limit.reached', $quota));
        }

        if (!$quota['near']) {
            return null;
        }

        return $this->toast(null, Component::TONE_WARNING, 'notice.attention', $this->limitText('scenarios.limit.near', $quota));
    }

    /**
     * La riga che dichiara la stima: su che cosa poggia e con quali ipotesi.
     *
     * @param array<string, mixed>|null $goal
     */
    private function assumptionText(?array $goal, string $currency): string
    {
        $key = $goal === null ? 'scenarios.assumption.noGoal' : 'scenarios.assumption.withGoal';

        return $this->context->text($key, [
            'years' => (string) Dashboard::PROJECTION_YEARS,
            'date' => Formatter::date($this->today()) ?? $this->today(),
            'amount' => $goal === null ? '' : $this->context->amount((int) $goal['amount_cents'], $currency),
        ]);
    }

    /**
     * La riga che dice in che verso si legge la differenza.
     *
     * @param array{label: string, shifts: array<string, int>, value: string} $first
     * @param array{label: string, shifts: array<string, int>, value: string} $second
     */
    private function directionText(array $first, array $second): string
    {
        return $this->context->text('scenarios.compare.direction', [
            'first' => $first['label'],
            'second' => $second['label'],
        ]);
    }
    /** La riga che dice da dove partono i numeri. */
    private function baseText(array $base): string
    {
        $applied = Scenario::apply($base['incoming'], $base['outgoing'], $base['rate'], Scenario::unchanged(), (int) $base['kept'] + (int) $base['contribution']);
        $monthly = Budget::monthlyFlow((int) $base['salary'], (int) $base['payments'], $applied['incoming'], $applied['outgoing'])['net'];

        return $this->context->text('scenarios.base', [
            'amount' => $this->context->amount($monthly, (string) $base['currency']),
            'share' => $this->percent((int) $base['rate']),
            'years' => (string) Dashboard::PROJECTION_YEARS,
        ]);
    }

    /** L'intestazione della colonna del patrimonio, con l'orizzonte. */
    private function horizonText(): string
    {
        return $this->context->text('scenarios.matter.wealth', ['years' => (string) Dashboard::PROJECTION_YEARS]);
    }

    /**
     * Il nome della voce dei mesi, con l'obiettivo.
     *
     * @param array<string, mixed>|null $goal
     */
    private function goalText(?array $goal): string
    {
        if ($goal === null) {
            return $this->context->text('scenarios.matter.months.none');
        }

        return $this->context->text('scenarios.matter.months', ['name' => (string) $goal['name']]);
    }

    /** Un importo, oppure il motivo per cui manca. */
    private function amountOrReason(?int $value, ?string $reason, string $currency): string
    {
        if ($value !== null) {
            return $this->context->amount($value, $currency);
        }

        return $this->context->text('scenarios.reason.' . ($reason ?? 'unavailable'));
    }

    /** Un numero di mesi, oppure il motivo per cui manca. */
    private function monthsOrReason(?int $months, ?string $reason): string
    {
        if ($months !== null) {
            return $this->monthsText($months);
        }

        return $this->context->text('scenarios.reason.' . ($reason ?? 'unavailable'));
    }

    /** Un numero di mesi scritto come lo direbbe una persona. */
    private function monthsText(int $months): string
    {
        if ($months === 0) {
            return $this->context->text('scenarios.months.now');
        }

        return $this->context->plural('scenarios.months', $months);
    }

    /** Una distanza in mesi con il segno; la parola accanto evita di leggerla al contrario. */
    private function signedMonths(int $months): string
    {
        $key = match (true) {
            $months < 0 => 'scenarios.months.sooner',
            $months > 0 => 'scenarios.months.later',
            default => 'scenarios.months.same',
        };

        return $this->context->text($key, ['months' => $this->context->plural('scenarios.months', abs($months))]);
    }

    /** Un importo con il segno anche quando è positivo, leggibile senza colore. */
    private function signed(int $cents, string $currency): string
    {
        $written = $this->context->amount($cents, $currency);

        return $cents > 0 ? '+' . $written : $written;
    }

    /** Una quota in punti base scritta come percentuale. */
    private function percent(int $basisPoints): string
    {
        return $this->context->text('scenarios.percent', ['number' => Formatter::number($basisPoints, Money::DECIMALS)]);
    }

    /** La stessa quota con il segno anche quando sale. */
    private function signedPercent(int $basisPoints): string
    {
        $written = $this->percent($basisPoints);

        return $basisPoints > 0 ? '+' . $written : $written;
    }

    /** Un messaggio di esito. */
    private function toast(?string $id, string $tone, string $titleKey, string $text, ?array $action = null): string
    {
        return Component::render(Component::TOAST, [
            'id' => $id,
            'tone' => $tone,
            'title' => $this->context->text($titleKey),
            'text' => $text,
            'dismissible' => true,

            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => $action,
        ]);
    }

    /**
     * I valori del modulo vuoto: le leve nascono vuote e non a zero.
     *
     * @return array<string, string>
     */
    private function blank(): array
    {
        $values = [self::NAME_FIELD => ''];

        foreach (Scenario::SHIFTS as $name) {
            $values[$name] = '';
        }

        return $values;
    }

    /**
     * I valori di uno scenario come li mostra il modulo; una leva ferma torna vuota.
     *
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function valuesOf(array $row): array
    {
        $shifts = ScenarioStore::shiftsOf($row);
        $values = [self::NAME_FIELD => (string) $row['name']];

        foreach (Scenario::SHIFTS as $name) {
            $values[$name] = $shifts[$name] === 0 ? '' : Money::write($shifts[$name]);
        }

        return $values;
    }

    /**
     * I valori inviati, senza spazi ai bordi.
     *
     * @return array<string, string>
     */
    private function submitted(): array
    {
        $values = [];

        foreach (array_merge([self::NAME_FIELD], Scenario::SHIFTS) as $name) {
            $values[$name] = trim($this->context->form($name) ?? '');
        }

        return $values;
    }

    /**
     * Gli errori dei valori inviati, controllati tutti. Il nome già usato lo controlla il vincolo di unicità.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function errorsIn(array $submitted): array
    {
        $errors = [];
        $name = $submitted[self::NAME_FIELD];

        if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > self::NAME_MAX) {
            $errors[self::NAME_FIELD] = 'scenarios.field.name.error';
        }

        foreach (Scenario::SHIFTS as $lever) {
            if ($this->shiftIn($submitted, $lever) === null) {
                $errors[$lever] = 'scenarios.field.' . $lever . '.error';
            }
        }

        return $errors;
    }

    /**
     * Uno scostamento letto dal testo scritto, oppure null; le percentuali si leggono come gli importi.
     *
     * @param array<string, string> $submitted
     */
    private function shiftIn(array $submitted, string $lever): ?int
    {
        $written = $submitted[$lever] ?? '';

        if ($written === '') {
            return 0;
        }

        $value = Money::parse($written);

        if ($value === null || abs($value) > Scenario::limitOf($lever)) {
            return null;
        }

        return $value;
    }

    /**
     * I quattro scostamenti inviati, già controllati.
     *
     * @param array<string, string> $submitted
     * @return array<string, int>
     */
    private function shiftsIn(array $submitted): array
    {
        $shifts = [];

        foreach (Scenario::SHIFTS as $lever) {
            $shifts[$lever] = $this->shiftIn($submitted, $lever) ?? 0;
        }

        return $shifts;
    }

    /** Il mese solare da cui parte la proiezione, cioè il prossimo. */
    private function nextSolarMonth(): int
    {
        $month = (int) substr($this->today(), CalendarDate::MONTH_AT, CalendarDate::PART_DIGITS);

        return $month === Frequency::MONTHS ? 1 : $month + 1;
    }

    /** Il giorno da cui si contano i mesi. */
    private function today(): string
    {
        return CalendarDate::today($this->context->now());
    }

    /** Una data stimata, oppure la frase che dice che non c'è. */
    private function dateText(?string $date): string
    {
        return $date === null
            ? $this->context->text('scenarios.date.unknown')
            : (Formatter::date($date) ?? $date);
    }

    /** La valuta degli importi. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** L'identificativo di uno scenario arrivato dal client; un valore non valido vale come scenario inesistente. */
    private function identifierIn(?string $value): int
    {
        if ($value === null || preg_match(Repository::IDENTIFIER_SHAPE, $value) !== 1) {
            throw new NotFoundError('Identificativo di scenario non utilizzabile.');
        }

        return (int) $value;
    }

    /**
     * Lo scenario indicato dall'invio, oppure il rifiuto.
     *
     * @return array<string, mixed>
     */
    private function found(int $id): array
    {
        $row = $this->store()->find($id);

        if ($row === null) {
            throw new NotFoundError('Scenario inesistente o di un altro proprietario.');
        }

        return $row;
    }

    /** L'identificativo dell'operazione portato dall'invio. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /** L'identificativo per il prossimo invio; dopo un rifiuto resta lo stesso, per non creare un doppione. */
    private function formKey(): string
    {
        return $this->context->operationKey() ?? Idempotency::newKey();
    }

    /** Il deposito degli scenari di chi ha la sessione. */
    private function store(): ScenarioStore
    {
        return new ScenarioStore($this->context->database(), $this->membership());
    }

    /** Il registro delle operazioni già eseguite. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** Chi sta guardando; il controllo resta anche se la rotta è già riservata. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata degli scenari raggiunta senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può modificare; decide solo che cosa disegnare, la difesa sta nello strato dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::SCENARIOS_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata degli scenari raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
