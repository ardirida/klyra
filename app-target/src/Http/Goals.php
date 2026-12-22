<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\NotFoundError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ValidationError;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\EventLog;
use Wf\Data\Goals as GoalStore;
use Wf\Data\Operations;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Repository;
use Wf\Data\Settings as SettingsStore;
use Wf\Data\Trash as TrashStore;
use Wf\Data\Version;
use Wf\Domain\Budget;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Domain\Projection;
use Wf\Domain\Quota;
use Wf\Domain\SafeText;
use Wf\Domain\Schedule;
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
 * Gli obiettivi di risparmio: quanto serve, quanto manca e quando ci si arriva a numeri invariati.
 *
 * Ogni stima dichiara di essere una stima e su che cosa poggia; senza numero compare il motivo.
 */
final class Goals
{
    use ListScreen;
    use SavingsScreen;
    use ScreenCard;
    use ScreenToast;

    /** L'area dei consigli per risparmiare che le schermate degli obiettivi portano in fondo. */
    private const ADVICE_AREA = 'basics';

    public const NAME_FIELD = 'name';
    public const AMOUNT_FIELD = 'amount';
    public const ACCOUNT_FIELD = 'account';
    public const DUE_FIELD = 'due';

    /** Il campo con lo stato che l'invio vuole dare all'obiettivo. */
    public const STATE_FIELD = 'state';

    /** Il campo nascosto con l'obiettivo dell'invio. */
    public const IDENTIFIER_FIELD = 'goal';

    /** La lunghezza massima del nome, quella della colonna. */
    public const NAME_MAX = 120;

    /** La cifra massima di un obiettivo, la stessa del reddito annuo massimo. */
    public const AMOUNT_MAX_CENTS = 100000000000;

    /** I nomi dei sei gesti nel registro delle azioni. */
    public const CREATE_EVENT = 'goal.create';
    public const UPDATE_EVENT = 'goal.update';
    public const REACH_EVENT = 'goal.reach';
    public const ABANDON_EVENT = 'goal.abandon';
    public const PURSUE_EVENT = 'goal.pursue';
    public const DELETE_EVENT = 'goal.delete';

    /** Il motivo per cui un obiettivo non inseguito non porta una stima. */
    private const NOT_PURSUED = ScreenReason::Notpursued->value;

    /** Il motivo per cui un obiettivo su un conto in altra valuta non porta una stima: manca il cambio. */
    private const OTHER_CURRENCY = ScreenReason::Othercurrency->value;

    /** Gli identificativi dei moduli e dei messaggi. */
    private const NOTICE_ID = 'goals-notice';
    public const CREATE_FORM = 'goal-new';
    private const EDIT_FORM = 'goal-edit';
    private const REACH_FORM = 'goal-reach';
    private const ABANDON_FORM = 'goal-abandon';
    private const PURSUE_FORM = 'goal-pursue';
    private const DELETE_FORM = 'goal-delete';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La scheda di un obiettivo, con la stima e i gesti. */
    public function show(): Response
    {
        $this->identity();
        $goal = $this->found($this->identifierIn($this->context->segment()));

        return Response::html(Response::STATUS_OK, $this->goalPage(
            $goal,
            $this->valuesOf($goal),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /** L'inserimento di un obiettivo nuovo. */
    public function create(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $quota = Quota::state($this->countIn($store->counts()), Quota::GOALS);

        if ($quota['full']) {
            $this->deny(self::CREATE_EVENT, 'Inserimento di un obiettivo oltre il limite dichiarato.');

            return $this->backToList(null, Routes::FULL);
        }

        $submitted = $this->submitted();
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::CREATE_EVENT, 'Campi non validi nell\'inserimento di un obiettivo.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->listPage($submitted, $errors, $this->refusal()));
        }

        $done = $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::CREATE_EVENT,
            fn (): array => ['goal' => $store->create(
                $submitted[self::NAME_FIELD],
                (int) Money::parse($submitted[self::AMOUNT_FIELD]),
                $this->dueIn($submitted),
                $this->accountIn($submitted),
            )],
        );

        $written = (int) $done['result']['goal'];

        $this->done($done, self::CREATE_EVENT, $identity, $written, 'Obiettivo inserito.');

        return $this->backToGoal($written, Routes::CREATED);
    }

    /** La riscrittura di un obiettivo esistente. */
    public function save(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $goal = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $goal['id'];

        $submitted = Conflict::resolve(
            $this->submitted(),
            $this->valuesOf($goal),
            Conflict::taken(array_keys($this->blank()), $this->context->form(...)),
        );
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Campi non validi nella riscrittura di un obiettivo.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->goalPage($goal, $submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::UPDATE_EVENT,
                function () use ($store, $id, $revision, $submitted): array {
                    $store->update($id, $revision, [
                        'name' => $submitted[self::NAME_FIELD],
                        'amountCents' => (int) Money::parse($submitted[self::AMOUNT_FIELD]),
                        'dueOn' => $this->dueIn($submitted),
                        'accountId' => $this->accountIn($submitted),
                    ]);

                    return ['goal' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->clashed($clash, $id, $revision, $submitted);
        }

        $this->done($done, self::UPDATE_EVENT, $identity, $id, 'Obiettivo riscritto.');

        return $this->backToGoal($id, Routes::SAVED);
    }

    /**
     * Il conflitto di scrittura: la scheda con i valori scritti e il confronto campo per campo.
     *
     * @param array<string, string> $submitted
     */
    private function clashed(ConflictError $clash, int $id, int $revision, array $submitted): Response
    {
        $current = $this->found($id);

        if ((int) $current['version'] === $revision) {
            throw $clash;
        }

        $this->deny(self::UPDATE_EVENT, 'Riscrittura di un obiettivo costruita su una revisione vecchia.');

        $block = Conflict::composed(
            self::EDIT_FORM . '-conflict',
            $this->fieldsFor(self::EDIT_FORM, $submitted, [], $this->currency()),
            ['submitted' => $submitted, 'current' => $this->valuesOf($current), 'veiled' => $this->context->concealed()],
            $this->context->text(...),
            $this->goalPath($id),
        );

        return Response::html(Response::STATUS_CONFLICT, $this->goalPage($current, $submitted, [], $this->toast(
            self::NOTICE_ID,
            Component::TONE_WARNING,
            'notice.attention',
            $this->context->text('goals.conflict'),
        ), $block));
    }

    /** Cambia lo stato di un obiettivo; lo stato voluto arriva dall'invio. */
    public function state(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $goal = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $goal['id'];
        $target = $this->context->form(self::STATE_FIELD) ?? '';

        if (!in_array($target, GoalStore::STATUSES, true)) {
            throw new ValidationError([self::STATE_FIELD], 'Stato non previsto per un obiettivo.');
        }

        [$event, $detail, $outcome] = $this->passageTo($target);

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                $event,
                function () use ($store, $id, $revision, $target): array {
                    $store->setStatus($id, $revision, $target);

                    return ['goal' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, $event, $id, $revision);
        }

        $this->done($done, $event, $identity, $id, $detail);

        return $this->backToGoal($id, $outcome);
    }

    /** Un gesto sullo stato su una revisione vecchia: la scheda com'è adesso. */
    private function elsewhere(ConflictError $clash, string $event, int $id, int $revision): Response
    {
        if ((int) $this->found($id)['version'] === $revision) {
            throw $clash;
        }

        $this->deny($event, 'Gesto sullo stato costruito su una revisione vecchia.');

        return $this->backToGoal($id, Routes::ELSEWHERE);
    }

    /** Cancella un obiettivo. */
    public function remove(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $goal = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $goal['id'];

        $now = $this->context->now();

        try {
            $done = $this->operations()->once(
                $now,
                $this->operationKey(),
                self::DELETE_EVENT,
                function () use ($store, $id, $revision, $now): array {
                    $store->delete($id, $revision, Session::stamp($now));

                    return ['goal' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::DELETE_EVENT, $id, $revision);
        }

        $this->done($done, self::DELETE_EVENT, $identity, $id, 'Obiettivo cancellato.');

        return $this->backToList(
            $this->filterOf((string) $goal['status']),
            Routes::DELETED,
            (string) $goal['public_id'],
        );
    }

    /**
     * Evento, riga di registro ed esito per ciascuno dei tre passaggi di stato.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function passageTo(string $target): array
    {
        return match ($target) {
            GoalStore::REACHED => [self::REACH_EVENT, 'Obiettivo raggiunto.', Routes::REACHED],
            GoalStore::ABANDONED => [self::ABANDON_EVENT, 'Obiettivo abbandonato.', Routes::ABANDONED],
            default => [self::PURSUE_EVENT, 'Obiettivo di nuovo in corso.', Routes::RESUMED],
        };
    }

    /**
     * La pagina dell'elenco, con il limite e il modulo di inserimento.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listPage(array $values, array $errors, ?string $notice): string
    {
        $this->context->streamHead();

        $store = $this->store();
        $filter = $this->filterIn();
        $status = $this->statusOf($filter);
        $counts = $store->counts();
        $page = $store->page($this->context->query(Routes::CURSOR), null, $status);
        $currency = $this->currency();
        $saving = $this->saving();
        $quota = Quota::state($this->countIn($counts), Quota::GOALS);

        $notices = [];

        if ($notice !== null) {
            $notices[] = $notice;
        }

        $limitNotice = $this->limitNotice($quota);

        if ($limitNotice !== null) {
            $notices[] = $limitNotice;
        }

        return Response::view(__DIR__ . '/../View/goals.php', $this->frame('goals.title') + [
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'intro' => $this->context->text('goals.intro'),
            'notices' => $notices,
            'savingText' => $this->savingText($saving, $currency),
            'quotaText' => $this->limitText('goals.quota', $quota),
            'filters' => Component::render(Component::FILTERS, [
                'name' => null,
                'id' => null,
                'page' => true,
                'sort' => false,
                'choices' => $this->filters($filter, $counts),
            ]),
            'list' => $this->listCard($page, $status, $saving, $currency),
            'more' => $page['next'] === null ? null : [
                'label' => $this->context->text('goals.more'),
                'path' => $this->listPath($filter, $page['next']),
            ],
            'form' => $quota['full']
                ? null
                : ($this->writes()
                    ? $this->createCard($values, $errors, $currency)
                    : $this->context->denied(Permissions::GOALS_WRITE, 'goals.create.title')),
        ]);
    }

    /**
     * La pagina di un obiettivo: stima, scheda, modulo e gesti.
     *
     * @param array<string, mixed>  $goal
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function goalPage(array $goal, array $values, array $errors, ?string $notice, ?string $conflict = null): string
    {
        $this->context->streamHead();

        $filter = $this->filterIn() ?? $this->filterOf((string) $goal['status']);
        $currency = $this->currency();
        $forecast = $this->forecast($goal, $this->saving(), $currency);
        $id = (int) $goal['id'];

        return Response::view(__DIR__ . '/../View/goal.php', $this->frame('goals.one.title') + [
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'companion' => $this->companion($filter, $id, $currency),
            'heading' => (string) $goal['name'],
            'continuity' => Continuity::name(Continuity::GOAL, $id),
            'notices' => $notice === null ? [] : [$notice],
            'forecast' => $this->forecastCard($forecast, $currency),
            'effort' => $this->effortCard($forecast, $currency),
            'summary' => $this->summaryCard($goal, $forecast, $currency),
            'form' => $this->writes()
                ? $this->editCard($goal, $values, $errors, $currency, $conflict)
                : $this->context->denied(Permissions::GOALS_WRITE, 'goals.edit.title'),
            'state' => $this->writes() ? $this->stateCard($goal, $id) : null,
            'removal' => $this->writes() ? $this->removalCard($goal, $id) : null,
            'backLabel' => $this->context->text('goals.back'),
            'backPath' => $this->listPath($filter, null),
        ]);
    }

    /** L'elenco ridotto accanto alla scheda. */
    private function companion(?string $filter, int $current, string $currency): string
    {
        $page = $this->store()->page(null, Companion::ROWS_MAX, $this->statusOf($filter));
        $rows = [];

        foreach ($page['rows'] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'value' => $this->context->amount((int) $row['amount_cents'], $currency),
                'path' => $this->goalPath((int) $row['id'], $filter),
            ];
        }

        return Companion::panel(
            [
                'id' => 'companion-goals',
                'title' => $this->context->text('goals.title'),
                'subject' => Continuity::GOAL,
            ],
            $rows,
            $current,
            $page['next'] === null ? null : [
                'label' => $this->context->text('companion.rest'),
                'path' => $this->listPath($filter, null),
            ],
            $this->context->text('companion.empty'),
        );
    }

    /**
     * Quanto manca a un obiettivo e in quanto tempo; il calcolo sta nel modello.
     *
     * @param array<string, mixed> $goal
     * @return array{months: ?int, date: ?string, reason: ?string, saved: ?int, target: int, gap: int, needed: array<int, ?int>, saving: int, late: ?bool}
     */
    private function forecast(array $goal, int $saving, string $currency): array
    {
        $target = (int) $goal['amount_cents'];
        $due = $goal['due_on'] === null ? null : (string) $goal['due_on'];
        $saved = $this->savedOn($goal, $currency);
        $estimate = Projection::goal($target, $saved ?? 0, $saving, $this->expectedReturn());
        $withheld = $this->withholding($goal, $saved);

        $months = $withheld === null ? $estimate['value'] : null;
        $date = $months === null ? null : Schedule::afterMonths($this->today(), $months);

        return [
            'months' => $months,
            'date' => $date,
            'reason' => $withheld ?? $estimate['reason'],

            'saved' => $saved,
            'target' => $target,
            'gap' => (int) $estimate['gap'],
            'needed' => $estimate['needed'],
            'saving' => $saving,

            'late' => $date === null || $due === null ? null : !CalendarDate::notAfter($date, $due),
        ];
    }

    /**
     * Il motivo per cui la schermata non mostra la stima, oppure null.
     *
     * @param array<string, mixed> $goal
     */
    private function withholding(array $goal, ?int $saved): ?string
    {
        if ((string) $goal['status'] !== GoalStore::ACTIVE) {
            return self::NOT_PURSUED;
        }

        return $saved === null ? self::OTHER_CURRENCY : null;
    }

    /**
     * Il riquadro della stima: la data in grande, i mesi accanto.
     *
     * @param array<string, mixed> $forecast
     */
    private function forecastCard(array $forecast, string $currency): string
    {
        if ($forecast['months'] === null) {
            return $this->card('goals.forecast.title', Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('goals.forecast.empty.title'),
                'text' => $this->reasonText($forecast, $currency),
                'action' => ($forecast['reason'] ?? self::NOT_PURSUED) === self::NOT_PURSUED
                    ? ['label' => $this->context->text('goals.forecast.empty.pursue'), 'path' => '#' . self::PURSUE_FORM]
                    : ['label' => $this->context->text('goals.forecast.empty.edit'), 'path' => '#' . self::EDIT_FORM],
            ]), $this->context->text('goals.forecast.empty.note'));
        }

        $months = (int) $forecast['months'];
        $rows = [
            [
                $this->context->text('goals.forecast.months'),
                $this->monthsText($months),
            ],
            [
                $this->context->text('goals.forecast.date'),
                Formatter::date((string) $forecast['date']) ?? (string) $forecast['date'],
            ],
            [
                $this->context->text('goals.forecast.gap'),
                $this->context->amount((int) $forecast['gap'], $currency),
            ],
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('goals.forecast.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('goals.column.field'), 'numeric' => false],
                ['label' => $this->context->text('goals.column.value'), 'numeric' => false],
            ],
            'rows' => array_map(
                static fn (array $row): array => ['cells' => [$row[0], $row[1]], 'current' => false],
                $rows,
            ),
        ]);

        return $this->card(
            'goals.forecast.title',
            $table . $this->punctuality($forecast),
            $this->assumptionText($forecast, $currency),
        );
    }

    /**
     * Se la data stimata arriva entro quella voluta, quando ce n'è una.
     *
     * @param array<string, mixed> $forecast
     */
    private function punctuality(array $forecast): string
    {
        if ($forecast['late'] === null) {
            return '';
        }

        return Component::render(Component::TOAST, [
            'id' => null,
            'tone' => $forecast['late'] === true ? Component::TONE_WARNING : Component::TONE_SUCCESS,
            'title' => $this->context->text($forecast['late'] === true ? 'notice.attention' : 'notice.done'),
            'text' => $this->context->text($forecast['late'] === true ? 'goals.due.late' : 'goals.due.intime'),
            'dismissible' => false,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /**
     * Le tre rate per arrivarci in uno, due o tre anni, con la differenza da ciò che resta oggi.
     *
     * @param array<string, mixed> $forecast
     */
    private function effortCard(array $forecast, string $currency): string
    {
        $saving = (int) $forecast['saving'];
        $rows = [];

        foreach (Projection::GOAL_HORIZONS as $horizon) {
            $needed = $forecast['needed'][$horizon] ?? null;

            $rows[] = [
                'cells' => [
                    $this->yearsText($horizon),
                    $needed === null
                        ? $this->context->text('goals.effort.unreachable')
                        : $this->context->amount((int) $needed, $currency),
                    $needed === null
                        ? $this->context->text('goals.effort.unknown')
                        : $this->distanceText((int) $needed - $saving, $currency),
                ],
                'current' => false,
            ];
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('goals.effort.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('goals.effort.column.horizon'), 'numeric' => false],
                ['label' => $this->context->text('goals.effort.column.instalment'), 'numeric' => true],
                ['label' => $this->context->text('goals.effort.column.distance'), 'numeric' => false],
            ],
            'rows' => $rows,
        ]);

        return $this->card('goals.effort.title', $table, $this->context->text('goals.effort.note'));
    }

    /**
     * La scheda che riassume un obiettivo.
     *
     * @param array<string, mixed> $goal
     * @param array<string, mixed> $forecast
     */
    private function summaryCard(array $goal, array $forecast, string $currency): string
    {
        $rows = [
            [
                $this->context->text('goals.column.amount'),
                $this->context->amount((int) $goal['amount_cents'], $currency),
            ],
            [
                $this->context->text('goals.column.saved'),
                $forecast['saved'] === null
                    ? $this->context->text('goals.saved.unknown')
                    : $this->context->amount((int) $forecast['saved'], $currency),
            ],
            [
                $this->context->text('goals.column.account'),
                $goal['account_name'] === null
                    ? $this->context->text('goals.account.none')
                    : (string) $goal['account_name'],
            ],
            [
                $this->context->text('goals.column.due'),
                $goal['due_on'] === null
                    ? $this->context->text('goals.due.unset')
                    : (Formatter::date((string) $goal['due_on']) ?? (string) $goal['due_on']),
            ],
            [
                $this->context->text('goals.column.status'),
                $this->context->text('goals.status.' . (string) $goal['status']),
            ],
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('goals.summary.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('goals.column.field'), 'numeric' => false],
                ['label' => $this->context->text('goals.column.value'), 'numeric' => false],
            ],
            'rows' => array_map(
                static fn (array $row): array => ['cells' => [$row[0], $row[1]], 'current' => false],
                $rows,
            ),
        ]);

        return $this->card('goals.summary.title', $table, $this->context->text('goals.summary.note'));
    }

    /**
     * L'elenco, oppure il motivo per cui è vuoto.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     */
    private function listCard(array $page, string $status, int $saving, string $currency): string
    {
        $pursued = $status === GoalStore::ACTIVE;

        if ($page['rows'] === []) {
            return Component::render(Component::EMPTY_STATE, [
                'filtered' => !$pursued,
                'title' => $this->context->text('goals.empty.' . $status . '.title'),
                'text' => $this->context->text('goals.empty.' . $status . '.text'),
                'action' => $pursued ? ['label' => $this->context->text('goals.empty.active.action'), 'path' => '#' . self::CREATE_FORM] : [
                    'label' => $this->context->text('goals.filter.active'),
                    'path' => $this->listPath(null, null),
                ],
            ]);
        }

        $rows = $this->goalRows($page, $status, $saving, $currency);

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('goals.list.caption.' . $status),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('goals.column.name'), 'numeric' => false],
                ['label' => $this->context->text('goals.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('goals.column.gap'), 'numeric' => true],
                ['label' => $this->context->text('goals.column.months'), 'numeric' => false],
                ['label' => $this->context->text('goals.column.date'), 'numeric' => false],
            ],
            'rows' => $rows,
        ]);

        return $this->card(
            'goals.list.' . $status,
            $table,
            $this->context->text('goals.list.note'),
        );
    }

    /**
     * Le righe dell'elenco.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @return list<array{cells: list<mixed>, current: bool}>
     */
    private function goalRows(array $page, string $status, int $saving, string $currency): array
    {
        $rows = [];

        foreach ($page['rows'] as $row) {
            $forecast = $this->forecast($row, $saving, $currency);

            $rows[] = [
                'cells' => [
                    [
                        'text' => (string) $row['name'],
                        'path' => $this->goalPath((int) $row['id'], $this->filterOf($status)),
                        'continuity' => Continuity::name(Continuity::GOAL, (int) $row['id']),
                    ],
                    $this->context->amount((int) $row['amount_cents'], $currency),
                    $this->context->amount((int) $forecast['gap'], $currency),
                    $forecast['months'] === null
                        ? $this->context->text('goals.months.unknown')
                        : $this->monthsText((int) $forecast['months']),
                    $forecast['date'] === null
                        ? $this->context->text('goals.date.unknown')
                        : (Formatter::date((string) $forecast['date']) ?? (string) $forecast['date']),
                ],
                'current' => false,
            ];
        }

        return $rows;
    }

    /**
     * Il modulo di inserimento.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function createCard(array $values, array $errors, string $currency): string
    {
        $form = $this->formFor(
            [
                'id' => self::CREATE_FORM,
                'action' => Routes::GOALS,
                'submit' => $this->context->text('goals.create.submit'),
                'submitting' => $this->context->text('goals.create.submitting'),
                'secondary' => null,
                'hidden' => [],
            ],
            $values,
            $errors,
            $currency,
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('goals.create.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('goals.create.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il modulo di riscrittura, con l'obiettivo e la revisione nascosti.
     *
     * @param array<string, mixed>  $goal
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editCard(array $goal, array $values, array $errors, string $currency, ?string $conflict = null): string
    {
        $form = $this->formFor(
            [
                'id' => self::EDIT_FORM,
                'action' => Routes::GOALS_SAVE,
                'submit' => $this->context->text('goals.edit.submit'),
                'submitting' => $this->context->text('goals.edit.submitting'),
                'secondary' => [
                    'label' => $this->context->text('goals.back'),
                    'path' => $this->listPath($this->filterOf((string) $goal['status']), null),
                ],
                'hidden' => [
                    self::IDENTIFIER_FIELD => (string) (int) $goal['id'],
                    Version::FIELD => (string) (int) $goal['version'],
                ],
            ],
            $values,
            $errors,
            $currency,
            $conflict ?? '',
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('goals.edit.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('goals.edit.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * I gesti che cambiano lo stato, senza conferma perché si disfano.
     *
     * @param array<string, mixed> $goal
     */
    private function stateCard(array $goal, int $id): string
    {
        $revision = ['id' => $id, 'version' => (int) $goal['version']];
        $status = (string) $goal['status'];

        if ($status === GoalStore::ACTIVE) {
            $body = $this->stateForm(self::REACH_FORM, $revision, GoalStore::REACHED, 'goals.reach', false)
                . $this->stateForm(self::ABANDON_FORM, $revision, GoalStore::ABANDONED, 'goals.abandon', true);

            return $this->card('goals.state.active.title', $body, $this->context->text('goals.state.active.note'));
        }

        $body = $this->stateForm(self::PURSUE_FORM, $revision, GoalStore::ACTIVE, 'goals.pursue', false);

        return $this->card('goals.state.' . $status . '.title', $body, $this->context->text('goals.state.other.note'));
    }

    /**
     * Un gesto di passaggio di stato.
     *
     * @param array{id: int, version: int} $revision l'obiettivo e la revisione su cui il gesto è costruito
     */
    private function stateForm(
        string $form,
        array $revision,
        string $target,
        string $key,
        bool $danger,
    ): string {
        return Component::render(Component::FORM, [
            'id' => $form,
            'action' => Routes::GOALS_STATE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $revision['id'],
                Version::FIELD => (string) $revision['version'],
                self::STATE_FIELD => $target,
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text($key . '.submit'),
            'submitting' => $this->context->text($key . '.submitting'),
            'secondary' => null,
            'danger' => $danger,
            'guard' => false,
            'live' => null,
        ]);
    }

    /**
     * Il gesto che cancella un obiettivo, in un riquadro a parte.
     *
     * @param array<string, mixed> $goal
     */
    private function removalCard(array $goal, int $id): string
    {
        $form = Component::render(Component::FORM, [
            'id' => self::DELETE_FORM,
            'action' => Routes::GOALS_DELETE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) (int) $goal['version'],
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('goals.delete.submit'),
            'submitting' => $this->context->text('goals.delete.submitting'),
            'secondary' => null,
            'danger' => true,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('goals.delete.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('goals.delete.lead'),
            'body' => $form,
            'note' => $this->context->text('goals.delete.note'),
            'action' => null,
        ]);
    }

    /**
     * Il modulo dei quattro campi, uguale per inserimento e riscrittura.
     *
     * @param array{id: string, action: string, submit: string, submitting: string, secondary: array{label: string, path: string}|null, hidden: array<string, string>} $form
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function formFor(array $form, array $values, array $errors, string $currency, string $prelude = ''): string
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

            'fields' => $prelude . Component::fields($this->fieldsFor($id, $values, $errors, $currency), $this->context->text('field.optional')),
            'submit' => $form['submit'],
            'submitting' => $form['submitting'],
            'secondary' => $form['secondary'],
            'danger' => false,
            'guard' => true,
            'live' => null,
        ]);
    }

    /**
     * I quattro campi, con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fieldsFor(string $form, array $values, array $errors, string $currency): array
    {
        $withExtra = static function (array $entry, array $extra): array {
            [$name, $data] = $entry;

            return [$name, $extra + $data];
        };

        return [
            $withExtra($this->goalField($form, $values, $errors, self::NAME_FIELD, 'text'), ['maxlength' => self::NAME_MAX]),
            $withExtra($this->goalField($form, $values, $errors, self::AMOUNT_FIELD, 'text'), [
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            $withExtra($this->goalField($form, $values, $errors, self::ACCOUNT_FIELD, 'select'), [
                'required' => false,
                'options' => array_merge(
                    [['value' => '', 'label' => $this->context->text('goals.field.account.none')]],
                    array_map(
                        static fn (array $choice): array => [
                            'value' => (string) $choice['id'],
                            'label' => $choice['name'],
                        ],
                        $this->accountChoices($currency),
                    ),
                ),
            ]),
            $withExtra($this->goalField($form, $values, $errors, self::DUE_FIELD, 'date'), [
                'maxlength' => CalendarDate::LENGTH,

                'required' => false,
            ]),
        ];
    }

    /**
     * Un campo del modulo con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function goalField(string $form, array $values, array $errors, string $name, string $type): array
    {
        $error = $errors[$name] ?? null;

        return [Component::FIELD, [
            'id' => $form . '-' . $name,
            'name' => $name,
            'label' => $this->context->text('goals.field.' . $name . '.label'),
            'type' => $type,
            'value' => $values[$name] ?? '',
            'hint' => $this->context->text('goals.field.' . $name . '.hint'),
            'error' => $error === null ? null : $this->context->text($error),
            'required' => true,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => [],
        ]];
    }

    /**
     * I conti su cui accumulare: solo quelli nella valuta di riferimento.
     *
     * @return list<array{id: int, name: string, currency: string}>
     */
    private function accountChoices(string $currency): array
    {
        $accounts = new AccountStore($this->context->database(), $this->membership());

        return array_values(array_filter(
            $accounts->choices(),
            static fn (array $choice): bool => $choice['currency'] === $currency,
        ));
    }

    /**
     * I tre filtri dell'elenco, con quanti obiettivi ha ciascuno.
     *
     * @param array<string, int> $counts
     * @return list<array{label: string, path: string, current: bool}>
     */
    private function filters(?string $filter, array $counts): array
    {
        $entries = [
            [null, 'goals.filter.active', GoalStore::ACTIVE],
            [Routes::FILTER_REACHED, 'goals.filter.reached', GoalStore::REACHED],
            [Routes::FILTER_ABANDONED, 'goals.filter.abandoned', GoalStore::ABANDONED],
        ];

        $filters = [];

        foreach ($entries as [$value, $key, $status]) {
            $filters[] = [
                'label' => $this->context->text($key, ['number' => (string) ($counts[$status] ?? 0)]),
                'path' => $this->listPath($value, null),
                'current' => $filter === $value,
            ];
        }

        return $filters;
    }

    /** Il filtro chiesto, oppure null per quelli in corso. */
    private function filterIn(): ?string
    {
        $asked = $this->context->query(Routes::FILTER);

        return in_array($asked, [Routes::FILTER_REACHED, Routes::FILTER_ABANDONED], true) ? $asked : null;
    }

    /** Lo stato che un filtro seleziona. */
    private function statusOf(?string $filter): string
    {
        return match ($filter) {
            Routes::FILTER_REACHED => GoalStore::REACHED,
            Routes::FILTER_ABANDONED => GoalStore::ABANDONED,
            default => GoalStore::ACTIVE,
        };
    }

    /** Il filtro di uno stato. */
    private function filterOf(string $status): ?string
    {
        return match ($status) {
            GoalStore::REACHED => Routes::FILTER_REACHED,
            GoalStore::ABANDONED => Routes::FILTER_ABANDONED,
            default => null,
        };
    }

    /** L'indirizzo dell'elenco, con filtro e segnalibro. */
    private function listPath(?string $filter, ?string $cursor): string
    {
        $query = [];

        if ($filter !== null) {
            $query[Routes::FILTER] = $filter;
        }

        if ($cursor !== null) {
            $query[Routes::CURSOR] = $cursor;
        }

        return $query === [] ? Routes::GOALS : Routes::GOALS . '?' . http_build_query($query);
    }

    /** L'indirizzo della scheda di un obiettivo, dalla tabella delle rotte. */
    private function goalPath(int $id, ?string $filter = null): string
    {
        $path = Routes::GOALS . '/' . $id;

        return $filter === null ? $path : $path . '?' . http_build_query([Routes::FILTER => $filter]);
    }

    /** Il ritorno all'elenco con l'esito. */
    private function backToList(?string $filter, string $outcome, ?string $item = null): Response
    {
        $path = $this->listPath($filter, null);
        $separator = str_contains($path, '?') ? '&' : '?';

        $undo = $item === null ? '' : '&' . Routes::UNDO . '=' . rawurlencode($item);

        return Response::redirect(Response::STATUS_SEE_OTHER, $path . $separator . Routes::OUTCOME . '=' . $outcome . $undo);
    }

    /** Il ritorno alla scheda di un obiettivo. */
    private function backToGoal(int $id, string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, $this->goalPath($id) . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il messaggio dell'esito di un invio. */
    private function noticeFor(?string $outcome, ?string $item = null): ?string
    {
        $notice = match ($outcome) {
            Routes::CREATED => [Component::TONE_SUCCESS, 'notice.done', 'goals.created'],
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'goals.saved'],
            Routes::REACHED => [Component::TONE_SUCCESS, 'notice.done', 'goals.reached'],
            Routes::ABANDONED => [Component::TONE_SUCCESS, 'notice.done', 'goals.abandoned'],
            Routes::RESUMED => [Component::TONE_SUCCESS, 'notice.done', 'goals.pursued'],
            Routes::DELETED => [Component::TONE_SUCCESS, 'notice.done', 'goals.deleted'],
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'goals.restored'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'goals.full'],
            Routes::ELSEWHERE => [Component::TONE_WARNING, 'notice.attention', 'goals.elsewhere'],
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
     * L'annullamento da offrire nel messaggio dopo una cancellazione, oppure null.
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
            TrashStore::GOAL,
            $item,
            $trash->deletedAt(TrashStore::GOAL, $item),
            $this->context->now(),
            [
                'token' => $this->context->csrfToken(),
                'label' => $this->context->text('trash.undo'),
            ],
        );
    }

    /** Il messaggio di un invio rifiutato per i campi. */
    private function refusal(): string
    {
        return $this->toast(
            self::NOTICE_ID,
            Component::TONE_DANGER,
            'notice.failed',
            $this->context->text('goals.invalid'),
        );
    }

    /**
     * L'avviso sul limite, solo quando è vicino o raggiunto.
     *
     * @param array<string, mixed> $quota
     */
    private function limitNotice(array $quota): ?string
    {
        if ($quota['full']) {
            return $this->toast(null, Component::TONE_DANGER, 'notice.failed', $this->limitText('goals.limit.reached', $quota));
        }

        if (!$quota['near']) {
            return null;
        }

        return $this->toast(null, Component::TONE_WARNING, 'notice.attention', $this->limitText('goals.limit.near', $quota));
    }

    /**
     * La riga che dichiara la stima, su che cosa poggia e con quale ipotesi.
     *
     * @param array<string, mixed> $forecast
     */
    private function assumptionText(array $forecast, string $currency): string
    {
        return $this->context->text('goals.forecast.assumption.' . Projection::CONSTANT_SAVING, [
            'amount' => $this->context->amount((int) $forecast['saving'], $currency),
            'date' => Formatter::date($this->today()) ?? $this->today(),
            'share' => $this->context->text('goals.percent', [
                'number' => \Wf\View\Formatter::number($this->expectedReturn(), Money::DECIMALS),
            ]),
        ]);
    }

    /**
     * Il motivo per cui la stima non c'è, con i numeri.
     *
     * @param array<string, mixed> $forecast
     */
    private function reasonText(array $forecast, string $currency): string
    {
        return $this->context->text('goals.forecast.reason.' . ($forecast['reason'] ?? self::NOT_PURSUED), [
            'amount' => $this->context->amount((int) $forecast['saving'], $currency),
            'months' => (string) Projection::MAX_HORIZON,
        ]);
    }

    /** La riga con quanto resta ogni mese. */
    private function savingText(int $saving, string $currency): string
    {
        return $this->context->text($saving > 0 ? 'goals.saving.some' : 'goals.saving.none', [
            'amount' => $this->context->amount($saving, $currency),
        ]);
    }

    /** Un numero di mesi scritto bene; lo zero ha una frase sua. */
    private function monthsText(int $months): string
    {
        if ($months === 0) {
            return $this->context->text('goals.months.now');
        }

        return $this->context->plural('goals.months', $months);
    }

    /** Un orizzonte di mesi scritto in anni. */
    private function yearsText(int $months): string
    {
        return $this->context->plural('goals.effort.year', intdiv($months, Frequency::MONTHS));
    }

    /** Quanto una rata dista da ciò che resta oggi. */
    private function distanceText(int $difference, string $currency): string
    {
        if ($difference <= 0) {
            return $this->context->text('goals.effort.within', ['amount' => $this->context->amount(-$difference, $currency)]);
        }

        return $this->context->text('goals.effort.beyond', ['amount' => $this->context->amount($difference, $currency)]);
    }

    /**
     * I valori del modulo vuoto.
     *
     * @return array<string, string>
     */
    private function blank(): array
    {
        return [
            self::NAME_FIELD => '',
            self::AMOUNT_FIELD => '',
            self::ACCOUNT_FIELD => '',
            self::DUE_FIELD => '',
        ];
    }

    /**
     * I valori di un obiettivo come li mostra il modulo.
     *
     * @param array<string, mixed> $goal
     * @return array<string, string>
     */
    private function valuesOf(array $goal): array
    {
        return [
            self::NAME_FIELD => (string) $goal['name'],
            self::AMOUNT_FIELD => Money::write((int) $goal['amount_cents']),
            self::ACCOUNT_FIELD => $goal['account_id'] === null ? '' : (string) (int) $goal['account_id'],
            self::DUE_FIELD => $goal['due_on'] === null ? '' : (string) $goal['due_on'],
        ];
    }

    /**
     * I valori inviati, senza spazi ai bordi.
     *
     * @return array<string, string>
     */
    private function submitted(): array
    {
        $values = [];

        foreach ([self::NAME_FIELD, self::AMOUNT_FIELD, self::ACCOUNT_FIELD, self::DUE_FIELD] as $name) {
            $values[$name] = trim($this->context->form($name) ?? '');
        }

        return $values;
    }

    /**
     * Gli errori dei valori inviati, campo per campo, tutti insieme.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function errorsIn(array $submitted): array
    {
        $errors = [];
        $name = $submitted[self::NAME_FIELD];

        if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > self::NAME_MAX) {
            $errors[self::NAME_FIELD] = 'goals.field.name.error';
        }

        $amount = Money::parse($submitted[self::AMOUNT_FIELD]);

        if ($amount === null || $amount <= 0 || $amount > self::AMOUNT_MAX_CENTS) {
            $errors[self::AMOUNT_FIELD] = 'goals.field.amount.error';
        }

        if (!$this->accountIsReadable($submitted)) {
            $errors[self::ACCOUNT_FIELD] = 'goals.field.account.error';
        }

        $due = $submitted[self::DUE_FIELD];

        if ($due !== '' && !CalendarDate::valid($due)) {
            $errors[self::DUE_FIELD] = 'goals.field.due.error';
        }

        return $errors;
    }

    /**
     * Se il conto inviato è leggibile; che sia di chi scrive lo verifica il deposito.
     *
     * @param array<string, string> $submitted
     */
    private function accountIsReadable(array $submitted): bool
    {
        $written = $submitted[self::ACCOUNT_FIELD];

        return $written === '' || preg_match(Repository::IDENTIFIER_SHAPE, $written) === 1;
    }

    /**
     * Il conto associato, oppure null.
     *
     * @param array<string, string> $submitted
     */
    private function accountIn(array $submitted): ?int
    {
        $written = $submitted[self::ACCOUNT_FIELD];

        return $written === '' ? null : (int) $written;
    }

    /**
     * La data voluta nella forma della colonna, oppure null.
     *
     * @param array<string, string> $submitted
     */
    private function dueIn(array $submitted): ?string
    {
        $written = $submitted[self::DUE_FIELD];

        return $written === '' ? null : $written;
    }

    /** Quello che si mette da parte ogni mese: lo stesso numero del quadro. */
    private function saving(): int
    {
        $settings = $this->context->settings();
        $plan = $settings === null
            ? ['income' => 0, 'payments' => 0, 'months' => 0]
            : $settings->plan();

        $recurring = new RecurringStore($this->context->database(), $this->membership());
        $today = CalendarDate::today($this->context->now());
        $monthly = Movement::monthly($recurring->monthlyGroups($today));
        $setAside = (int) Budget::buckets($recurring->bucketGroups($today))['totals'][Budget::SAVINGS];

        return Budget::monthlySaving(
            Budget::monthlyFlow($plan['income'], $plan['payments'], (int) $monthly['incomingShare'], (int) $monthly['total'])['net'],
            $setAside,
        );
    }

    /** Il rendimento atteso già letto in questa richiesta. */
    private ?int $returnBp = null;

    /** Il rendimento atteso dello spazio. */
    private function expectedReturn(): int
    {
        if ($this->returnBp !== null) {
            return $this->returnBp;
        }

        $settings = $this->context->settings();

        return $this->returnBp = $settings === null ? SettingsStore::RETURN_BP : $settings->expectedReturn();
    }

    /** Il giorno da cui si contano i mesi. */
    private function today(): string
    {
        return CalendarDate::today($this->context->now());
    }

    /**
     * Quanti obiettivi esistono in tutto.
     *
     * @param array<string, int> $counts
     */
    private function countIn(array $counts): int
    {
        return array_sum($counts);
    }

    /** La valuta degli importi. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** L'identificativo di un obiettivo arrivato dal client; un valore storto vale come inesistente. */
    private function identifierIn(?string $value): int
    {
        if ($value === null || preg_match(Repository::IDENTIFIER_SHAPE, $value) !== 1) {
            throw new NotFoundError('Identificativo di obiettivo non utilizzabile.');
        }

        return (int) $value;
    }

    /**
     * L'obiettivo dell'invio, oppure il rifiuto.
     *
     * @return array<string, mixed>
     */
    private function found(int $id): array
    {
        $goal = $this->store()->find($id);

        if ($goal === null) {
            throw new NotFoundError('Obiettivo inesistente o di un altro proprietario.');
        }

        return $goal;
    }

    /** L'identificativo dell'operazione dell'invio. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /** L'identificativo del prossimo invio: dopo un rifiuto resta lo stesso. */
    private function formKey(): string
    {
        return $this->context->operationKey() ?? Idempotency::newKey();
    }

    /** Il deposito degli obiettivi. */
    private function store(): GoalStore
    {
        return new GoalStore($this->context->database(), $this->membership());
    }

    /** Il ricordo delle operazioni già eseguite. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** Chi sta guardando, controllato comunque. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata degli obiettivi raggiunta senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può cambiare quello che vede; la difesa vera sta nello strato dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::GOALS_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata degli obiettivi raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
