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
use Wf\Data\Categories;
use Wf\Data\EventLog;
use Wf\Data\Loans as LoanStore;
use Wf\Data\Operations;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Repository;
use Wf\Data\Trash as TrashStore;
use Wf\Data\Version;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Loan;
use Wf\Domain\Money;
use Wf\Domain\Movement;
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
 * Il simulatore di finanziamento: la rata e quanto costa in tutto.
 *
 * Si salvano il nome e i cinque valori, non il piano, che si rifà a ogni apertura.
 */
final class Loans
{
    use ListScreen;
    use ScreenCard;
    use ScreenToast;

    /** L'area dei consigli per risparmiare che le schermate dei finanziamenti portano in fondo. */
    private const ADVICE_AREA = 'debt';

    public const NAME_FIELD = 'name';
    public const PRINCIPAL_FIELD = 'principal';
    public const RATE_FIELD = 'rate';
    public const TERM_FIELD = 'term';
    public const FEES_FIELD = 'fees';
    public const START_FIELD = 'start';

    /** Il campo nascosto con il finanziamento dell'invio. */
    public const IDENTIFIER_FIELD = 'loan';

    /** La lunghezza massima del nome, quella della colonna. */
    public const NAME_MAX = 150;

    /** Le cifre massime del numero di mesi. */
    public const TERM_MAX_LENGTH = 3;

    /** I nomi dei tre gesti nel registro delle azioni. */
    public const CREATE_EVENT = 'loan.create';
    public const UPDATE_EVENT = 'loan.update';
    public const DELETE_EVENT = 'loan.delete';

    /** I cinque valori della simulazione e il loro nome nell'indirizzo. */
    private const QUERY_OF = [
        self::PRINCIPAL_FIELD => Routes::LOAN_PRINCIPAL,
        self::RATE_FIELD => Routes::LOAN_RATE,
        self::TERM_FIELD => Routes::LOAN_TERM,
        self::FEES_FIELD => Routes::LOAN_FEES,
        self::START_FIELD => Routes::LOAN_START,
    ];

    /** Gli identificativi dei moduli e dei messaggi. */
    private const NOTICE_ID = 'loans-notice';
    private const SIMULATE_FORM = 'loan-simulate';
    private const CREATE_FORM = 'loan-new';
    private const EDIT_FORM = 'loan-edit';
    private const DELETE_FORM = 'loan-delete';
    private const INSTALMENT_FORM = 'loan-instalment';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco dei finanziamenti, il simulatore e il piano. */
    public function index(): Response
    {
        $this->identity();

        $asked = $this->asked();
        $errors = $asked === null ? [] : $this->errorsIn($asked, false);

        return Response::html(Response::STATUS_OK, $this->listPage(
            $asked ?? $this->blank(),
            $errors,
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /** La scheda di un finanziamento, con il suo piano. */
    public function show(): Response
    {
        $this->identity();
        $loan = $this->found($this->identifierIn($this->context->segment()));

        return Response::html(Response::STATUS_OK, $this->loanPage(
            $loan,
            $this->valuesOf($loan),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /** Salva con un nome il finanziamento appena simulato. */
    public function create(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $quota = Quota::state($store->count(), Quota::LOANS);

        if ($quota['full']) {
            $this->deny(self::CREATE_EVENT, 'Salvataggio di un finanziamento oltre il limite dichiarato.');

            return $this->backToList(Routes::FULL);
        }

        $submitted = $this->submitted();
        $errors = $this->errorsIn($submitted, true);

        if ($errors !== []) {
            $this->deny(self::CREATE_EVENT, 'Campi non validi nel salvataggio di un finanziamento.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->listPage($submitted, $errors, $this->refusal()));
        }

        $done = $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::CREATE_EVENT,
            fn (): array => ['loan' => $store->create(
                [
                    'name' => $submitted[self::NAME_FIELD],
                    'principalCents' => (int) Money::parse($submitted[self::PRINCIPAL_FIELD]),
                    'rateBp' => (int) Money::parse($submitted[self::RATE_FIELD]),
                    'termMonths' => (int) $submitted[self::TERM_FIELD],
                    'feesCents' => $this->feesIn($submitted),
                    'startsOn' => $this->startIn($submitted),
                ],
            )],
        );

        $written = (int) $done['result']['loan'];

        $this->done($done, self::CREATE_EVENT, $identity, $written, 'Finanziamento salvato.');

        return $this->backToLoan($written, Routes::CREATED);
    }

    /** La riscrittura di un finanziamento esistente. */
    public function save(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $loan = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $loan['id'];

        $submitted = Conflict::resolve(
            $this->submitted(),
            $this->valuesOf($loan),
            Conflict::taken(array_keys($this->blank()), $this->context->form(...)),
        );
        $errors = $this->errorsIn($submitted, true);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Campi non validi nella riscrittura di un finanziamento.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->loanPage($loan, $submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->rewrite($store, $id, $revision, $submitted);
        } catch (ConflictError $clash) {
            return $this->clashed($clash, $id, $revision, $submitted);
        }

        $this->done($done, self::UPDATE_EVENT, $identity, $id, 'Finanziamento riscritto.');

        return $this->backToLoan($id, Routes::SAVED);
    }

    /**
     * Riscrive il finanziamento dentro l'operazione con la sua chiave.
     *
     * @param array<string, string> $submitted
     * @return array<string, mixed>
     */
    private function rewrite(LoanStore $store, int $id, int $revision, array $submitted): array
    {
        return $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::UPDATE_EVENT,
            function () use ($store, $id, $revision, $submitted): array {
                $store->update(
                    $id,
                    $revision,
                    [
                        'name' => $submitted[self::NAME_FIELD],
                        'principalCents' => (int) Money::parse($submitted[self::PRINCIPAL_FIELD]),
                        'rateBp' => (int) Money::parse($submitted[self::RATE_FIELD]),
                        'termMonths' => (int) $submitted[self::TERM_FIELD],
                        'feesCents' => $this->feesIn($submitted),
                        'startsOn' => $this->startIn($submitted),
                    ],
                );

                return ['loan' => $id];
            },
        );
    }

    /**
     * Il conflitto di scrittura: il modulo torna con i suoi valori e il confronto campo per campo.
     *
     * @param array<string, string> $submitted
     */
    private function clashed(ConflictError $clash, int $id, int $revision, array $submitted): Response
    {
        $current = $this->found($id);

        if ((int) $current['version'] === $revision) {
            throw $clash;
        }

        $this->deny(self::UPDATE_EVENT, 'Riscrittura di un finanziamento costruita su una revisione vecchia.');

        $block = Conflict::composed(
            self::EDIT_FORM . '-conflict',
            $this->editFields($submitted, []),
            ['submitted' => $submitted, 'current' => $this->valuesOf($current), 'veiled' => $this->context->concealed()],
            $this->context->text(...),
            $this->loanPath($id, null),
        );

        return Response::html(Response::STATUS_CONFLICT, $this->loanPage($current, $submitted, [], $this->toast(
            self::NOTICE_ID,
            Component::TONE_WARNING,
            'notice.attention',
            $this->context->text('loans.conflict'),
        ), $block));
    }

    /** Un gesto sullo stato su una revisione vecchia: la scheda com'è adesso. */
    private function elsewhere(ConflictError $clash, string $event, int $id, int $revision): Response
    {
        if ((int) $this->found($id)['version'] === $revision) {
            throw $clash;
        }

        $this->deny($event, 'Gesto sullo stato costruito su una revisione vecchia.');

        return $this->backToLoan($id, Routes::ELSEWHERE);
    }

    /** Cancella un finanziamento. */
    public function remove(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $loan = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $loan['id'];

        $now = $this->context->now();

        try {
            $done = $this->operations()->once(
                $now,
                $this->operationKey(),
                self::DELETE_EVENT,
                function () use ($store, $id, $revision, $now): array {
                    $store->delete($id, $revision, Session::stamp($now));

                    return ['loan' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::DELETE_EVENT, $id, $revision);
        }

        $this->done($done, self::DELETE_EVENT, $identity, $id, 'Finanziamento cancellato.');

        return $this->backToList(Routes::DELETED, (string) $loan['public_id']);
    }

    /** Crea l'uscita ricorrente della rata, compilata dal piano e legata al finanziamento; una volta sola. */
    public function instalment(): Response
    {
        $identity = $this->identity();
        $loan = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $id = (int) $loan['id'];
        $movements = new RecurringStore($this->context->database(), $this->membership());
        $today = CalendarDate::today($this->context->now());

        if ($movements->forLoan($id) !== null) {
            return $this->backToLoan($id, Routes::INSTALMENT_ADDED);
        }

        if (Quota::state(Movement::total($movements->monthlyGroups($today)), Quota::RECURRING)['full']) {
            $this->deny(Recurring::CREATE_EVENT, 'Rata di un finanziamento oltre il limite dei movimenti.');

            return $this->backToLoan($id, Routes::INSTALMENT_FULL);
        }

        $outgoing = Loan::asOutgoing(
            (int) $loan['principal_cents'],
            (int) $loan['rate_bp'],
            (int) $loan['term_months'],
            $loan['starts_on'] === null ? null : (string) $loan['starts_on'],
        );

        if ($outgoing === null) {
            $this->deny(Recurring::CREATE_EVENT, 'Rata chiesta per un finanziamento senza un piano.');

            return $this->backToLoan($id, Routes::INVALID);
        }

        $name = mb_substr($this->context->text('loans.instalment.name', ['name' => (string) $loan['name']]), 0, Recurring::NAME_MAX);

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                Recurring::CREATE_EVENT,
                fn (): array => ['movement' => $movements->create([
                    'name' => $name,
                    'amountCents' => $outgoing['amountCents'],
                    'validFrom' => $outgoing['startsOn'] ?? $today,
                    'direction' => Movement::OUTGOING,
                    'frequency' => Frequency::MONTHLY,
                    'categoryCode' => Categories::DEBT_CODE,
                    'essential' => Movement::NEEDED_FLAG,
                    'loanId' => $id,
                    'chargeDay' => $outgoing['chargeDay'],
                    'startsOn' => $outgoing['startsOn'],
                    'endsOn' => $outgoing['endsOn'],
                ])],
            );
        } catch (ConflictError) {
            return $this->backToLoan($id, Routes::INSTALMENT_ADDED);
        }

        if ($done['replayed']) {
            $this->context->logger()->write(Logger::INFO, Recurring::CREATE_EVENT, 'repeated', 'Rata già aggiunta dal primo invio.', $identity);
        } else {
            $this->context->events()->record(Recurring::CREATE_EVENT, EventLog::SUCCESS, $identity, (int) $done['result']['movement']);
            $this->context->logger()->write(Logger::INFO, Recurring::CREATE_EVENT, 'success', 'Rata del finanziamento aggiunta alle uscite.', $identity);
        }

        return $this->backToLoan($id, Routes::INSTALMENT_ADDED);
    }

    /**
     * La pagina dell'elenco: simulatore, piano e finanziamenti salvati.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listPage(array $values, array $errors, ?string $notice): string
    {
        $this->context->streamHead();

        $store = $this->store();
        $page = $store->page($this->context->query(Routes::CURSOR), null);
        $currency = $this->currency();
        $quota = Quota::state($store->count(), Quota::LOANS);
        $numbers = array_diff_key($errors, [self::NAME_FIELD => '']);
        $plan = $numbers === [] && $this->hasValues($values) ? $this->planOf($values) : null;

        $notices = [];

        if ($notice !== null) {
            $notices[] = $notice;
        }

        $limitNotice = $this->limitNotice($quota);

        if ($limitNotice !== null) {
            $notices[] = $limitNotice;
        }

        return Response::view(__DIR__ . '/../View/loans.php', $this->frame('loans.title') + [
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'intro' => $this->context->text('loans.intro'),
            'notices' => $notices,
            'quotaText' => $this->limitText('loans.quota', $quota),
            'simulator' => [
                'action' => Routes::LOANS,
                'legend' => $this->context->text('loans.simulate.legend'),
                'fields' => $this->simulatorFields($values, $errors),
                'submit' => $this->context->text('loans.simulate.submit'),
            ],
            'plan' => $plan === null ? null : $this->planCards($plan, $values, $currency),
            'keep' => $plan === null || $plan['instalment'] === null || $quota['full']
                ? null
                : ($this->writes()
                    ? $this->keepCard($values, $errors, $currency)
                    : $this->context->denied(Permissions::LOANS_WRITE, 'loans.keep.title')),
            'list' => $this->listCard($page, $currency),
            'more' => $page['next'] === null ? null : [
                'label' => $this->context->text('loans.more'),
                'path' => $this->listPath($page['next']),
            ],
        ]);
    }

    /**
     * La pagina di un finanziamento: piano, scheda e gesti.
     *
     * @param array<string, mixed>  $loan
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function loanPage(array $loan, array $values, array $errors, ?string $notice, ?string $conflict = null): string
    {
        $this->context->streamHead();

        $currency = $this->currency();
        $id = (int) $loan['id'];
        $plan = $this->planOf($this->valuesOf($loan));

        return Response::view(__DIR__ . '/../View/loan.php', $this->frame('loans.one.title') + [
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'companion' => $this->companion($id, $currency),
            'heading' => (string) $loan['name'],
            'continuity' => Continuity::name(Continuity::LOAN, $id),
            'notices' => $notice === null ? [] : [$notice],
            'plan' => $this->planCards($plan, $this->valuesOf($loan), $currency, $id),
            'summary' => $this->summaryCard($loan, $currency),
            'instalment' => $this->instalmentCard($loan, $plan, $currency),
            'form' => $this->writes()
                ? $this->editCard($loan, $values, $errors, $conflict)
                : $this->context->denied(Permissions::LOANS_WRITE, 'loans.edit.title'),
            'removal' => $this->writes() ? $this->removalCard($loan, $id) : null,
            'backLabel' => $this->context->text('loans.back'),
            'backPath' => Routes::LOANS,
        ]);
    }

    /** L'elenco ridotto accanto alla scheda. */
    private function companion(int $current, string $currency): string
    {
        $page = $this->store()->page(null, Companion::ROWS_MAX);
        $rows = [];

        foreach ($page['rows'] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'value' => $this->context->amount((int) $row['principal_cents'], $currency),
                'path' => $this->loanPath((int) $row['id'], null),
            ];
        }

        return Companion::panel(
            [
                'id' => 'companion-loans',
                'title' => $this->context->text('loans.title'),
                'subject' => Continuity::LOAN,
            ],
            $rows,
            $current,
            $page['next'] === null ? null : [
                'label' => $this->context->text('companion.rest'),
                'path' => Routes::LOANS,
            ],
            $this->context->text('companion.empty'),
        );
    }

    /**
     * Il piano che esce dai valori scritti.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private function planOf(array $values): array
    {
        return Loan::plan(
            (int) Money::parse($values[self::PRINCIPAL_FIELD]),
            (int) Money::parse($values[self::RATE_FIELD]),
            (int) $values[self::TERM_FIELD],
            $this->feesIn($values),
        );
    }

    /**
     * I riquadri del piano; senza piano resta solo il motivo.
     *
     * @param array<string, mixed>       $plan
     * @param array<string, string>|null $values i valori da riportare nei collegamenti, quando il piano è simulato
     */
    private function planCards(array $plan, ?array $values, string $currency, ?int $id = null): string
    {
        if ($plan['instalment'] === null) {
            return $this->card('loans.plan.title', Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('loans.plan.empty.title'),
                'text' => $this->reasonText($plan),
                'action' => [
                    'label' => $this->context->text('loans.plan.empty.action'),
                    'path' => $id === null ? '#' . self::SIMULATE_FORM . '-' . self::PRINCIPAL_FIELD : '#' . self::EDIT_FORM,
                ],
            ]), $this->context->text('loans.plan.empty.note'));
        }

        $months = $plan['months'];
        $years = Loan::years($months);
        $span = count($years);
        $year = $this->yearIn($span);
        $start = $values === null ? null : $this->startIn($values);

        $cards = [$this->costCard($plan, $currency)];

        if ($span > 1) {
            $cards[] = $this->yearsCard($years, $currency);
        }

        $cards[] = $this->monthsCard(
            Loan::monthsOfYear($months, $year),
            $this->yearLinks($span, $year, $values, $id),
            $start,
            $currency,
        );

        return implode('', $cards);
    }

    /**
     * Il riquadro del costo: rata, interessi e costo totale.
     *
     * @param array<string, mixed> $plan
     */
    private function costCard(array $plan, string $currency): string
    {
        $rows = [
            [
                $this->context->text('loans.cost.instalment'),
                $this->context->amount((int) $plan['instalment'], $currency),
            ],
            [
                $this->context->text('loans.cost.instalments'),
                $this->monthsText((int) $plan['instalments']),
            ],
            [
                $this->context->text('loans.cost.interest'),
                $this->context->amount((int) $plan['interest'], $currency),
            ],
            [
                $this->context->text('loans.cost.fees'),
                $this->context->amount((int) $plan['fees'], $currency),
            ],
            [
                $this->context->text('loans.cost.total'),
                $this->context->amount((int) $plan['total'], $currency),
            ],
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('loans.cost.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('loans.column.field'), 'numeric' => false],
                ['label' => $this->context->text('loans.column.value'), 'numeric' => true],
            ],
            'rows' => array_map(
                static fn (array $row): array => ['cells' => [$row[0], $row[1]], 'current' => false],
                $rows,
            ),
        ]);

        return $this->card('loans.cost.title', $table, $this->context->text('loans.cost.note'));
    }

    /**
     * Il riquadro degli anni: come scende il debito.
     *
     * @param list<array<string, int>> $years
     */
    private function yearsCard(array $years, string $currency): string
    {
        $rows = [];

        foreach ($years as $year) {
            $rows[] = [
                'cells' => [
                    $this->yearText($year['year']),
                    $this->context->amount($year['paid'], $currency),
                    $this->context->amount($year['interest'], $currency),
                    $this->context->amount($year['principal'], $currency),
                    $this->context->amount($year['remaining'], $currency),
                ],
                'current' => false,
            ];
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('loans.years.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('loans.column.year'), 'numeric' => false],
                ['label' => $this->context->text('loans.column.paid'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.interest'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.repaid'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.remaining'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $this->card('loans.years.title', $table, $this->context->text('loans.years.note'));
    }

    /**
     * I mesi di un anno del piano; la data solo se si conosce la prima rata.
     *
     * @param list<array<string, int>>                        $months
     * @param list<array{label: string, path: string, current: bool}> $links
     */
    private function monthsCard(array $months, array $links, ?string $start, string $currency): string
    {
        $dated = $start !== null;
        $rows = [];

        foreach ($months as $row) {
            $cells = [$this->monthLabel($row['month'])];

            if ($dated) {
                $cells[] = $this->dateOf($start, $row['month']);
            }

            $cells[] = $this->context->amount($row['instalment'], $currency);
            $cells[] = $this->context->amount($row['interest'], $currency);
            $cells[] = $this->context->amount($row['principal'], $currency);
            $cells[] = $this->context->amount($row['remaining'], $currency);

            $rows[] = ['cells' => $cells, 'current' => false];
        }

        $columns = [['label' => $this->context->text('loans.column.month'), 'numeric' => false]];

        if ($dated) {
            $columns[] = ['label' => $this->context->text('loans.column.date'), 'numeric' => false];
        }

        $columns[] = ['label' => $this->context->text('loans.column.instalment'), 'numeric' => true];
        $columns[] = ['label' => $this->context->text('loans.column.interest'), 'numeric' => true];
        $columns[] = ['label' => $this->context->text('loans.column.repaid'), 'numeric' => true];
        $columns[] = ['label' => $this->context->text('loans.column.remaining'), 'numeric' => true];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('loans.months.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => $columns,
            'rows' => $rows,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('loans.months.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => count($links) > 1 ? $this->context->text('loans.months.lead') : null,
            'body' => $this->yearNavigation($links) . $table,
            'note' => $this->context->text('loans.months.note'),
            'action' => null,
        ]);
    }

    /**
     * I collegamenti fra gli anni del piano.
     *
     * @param array<string, string>|null $values
     * @return list<array{label: string, path: string, current: bool}>
     */
    private function yearLinks(int $span, int $year, ?array $values, ?int $id): array
    {
        $links = [];

        for ($index = 1; $index <= $span; $index++) {
            $links[] = [
                'label' => $this->yearText($index),
                'path' => $id === null
                    ? $this->simulationPath($values ?? $this->blank(), $index)
                    : $this->loanPath($id, $index),
                'current' => $index === $year,
            ];
        }

        return $links;
    }

    /**
     * I collegamenti degli anni, resi come una fila di scelte.
     *
     * @param list<array{label: string, path: string, current: bool}> $links
     */
    private function yearNavigation(array $links): string
    {
        if (count($links) < 2) {
            return '';
        }

        return Component::render(Component::FILTERS, [
            'name' => null,
            'id' => null,
            'page' => true,
            'sort' => false,
            'choices' => $links,
        ]);
    }

    /**
     * L'elenco dei finanziamenti, con rata e costo totale.
     *
     * @param array<string, mixed> $page
     */
    private function listCard(array $page, string $currency): string
    {
        if ($page['rows'] === []) {
            return Component::render(Component::EMPTY_STATE, [
                'filtered' => false,
                'title' => $this->context->text('loans.empty.title'),
                'text' => $this->context->text('loans.empty.text'),
                'action' => ['label' => $this->context->text('loans.empty.action'), 'path' => '#' . self::SIMULATE_FORM . '-' . self::PRINCIPAL_FIELD],
            ]);
        }

        $rows = $this->loanRows($page, $currency);

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('loans.list.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('loans.column.name'), 'numeric' => false],
                ['label' => $this->context->text('loans.column.principal'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.rate'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.term'), 'numeric' => false],
                ['label' => $this->context->text('loans.column.instalment'), 'numeric' => true],
                ['label' => $this->context->text('loans.column.total'), 'numeric' => true],
            ],
            'rows' => $rows,
        ]);

        return $this->card('loans.list.title', $table, $this->context->text('loans.list.note'));
    }

    /**
     * Le righe dell'elenco.
     *
     * @param array<string, mixed> $page
     * @return list<array{cells: list<mixed>, current: bool}>
     */
    private function loanRows(array $page, string $currency): array
    {
        $rows = [];

        foreach ($page['rows'] as $row) {
            $plan = Loan::plan(
                (int) $row['principal_cents'],
                (int) $row['rate_bp'],
                (int) $row['term_months'],
                (int) $row['fees_cents'],
            );

            $rows[] = [
                'cells' => [
                    [
                        'text' => (string) $row['name'],
                        'path' => $this->loanPath((int) $row['id'], null),
                        'continuity' => Continuity::name(Continuity::LOAN, (int) $row['id']),
                    ],
                    $this->context->amount((int) $row['principal_cents'], $currency),
                    $this->rateText((int) $row['rate_bp']),
                    $this->monthsText((int) $row['term_months']),
                    $plan['instalment'] === null
                        ? $this->context->text('loans.instalment.unknown')
                        : $this->context->amount((int) $plan['instalment'], $currency),
                    $plan['instalment'] === null
                        ? $this->context->text('loans.instalment.unknown')
                        : $this->context->amount((int) $plan['total'], $currency),
                ],
                'current' => false,
            ];
        }

        return $rows;
    }

    /**
     * La scheda che riassume un finanziamento.
     *
     * @param array<string, mixed> $loan
     */
    private function summaryCard(array $loan, string $currency): string
    {
        $rows = [
            [
                $this->context->text('loans.column.principal'),
                $this->context->amount((int) $loan['principal_cents'], $currency),
            ],
            [
                $this->context->text('loans.column.rate'),
                $this->rateText((int) $loan['rate_bp']),
            ],
            [
                $this->context->text('loans.column.term'),
                $this->monthsText((int) $loan['term_months']),
            ],
            [
                $this->context->text('loans.column.fees'),
                $this->context->amount((int) $loan['fees_cents'], $currency),
            ],
            [
                $this->context->text('loans.column.start'),
                $loan['starts_on'] === null
                    ? $this->context->text('loans.start.unset')
                    : (Formatter::date((string) $loan['starts_on']) ?? (string) $loan['starts_on']),
            ],
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('loans.summary.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('loans.column.field'), 'numeric' => false],
                ['label' => $this->context->text('loans.column.value'), 'numeric' => false],
            ],
            'rows' => array_map(
                static fn (array $row): array => ['cells' => [$row[0], $row[1]], 'current' => false],
                $rows,
            ),
        ]);

        return $this->card('loans.summary.title', $table, $this->context->text('loans.summary.note'));
    }

    /**
     * La rata fra le uscite: se c'è già lo dice, altrimenti offre di crearla.
     *
     * @param array<string, mixed> $loan
     * @param array<string, mixed> $plan
     */
    private function instalmentCard(array $loan, array $plan, string $currency): string
    {
        $linked = (new RecurringStore($this->context->database(), $this->membership()))->forLoan((int) $loan['id']);

        if ($linked !== null) {
            $planned = Loan::asOutgoing(
                (int) $loan['principal_cents'],
                (int) $loan['rate_bp'],
                (int) $loan['term_months'],
                $loan['starts_on'] === null ? null : (string) $loan['starts_on'],
            );
            $lead = match (true) {
                $linked['deleted'] => $this->context->text('loans.instalment.trashed'),
                !Loan::matches($linked, $planned) => $this->context->text('loans.instalment.stale', [
                    'current' => $this->context->amount($linked['amount'], $currency),
                    'currentEnd' => $linked['endsOn'] === null ? $this->context->text('loans.instalment.noEnd') : (Formatter::date((string) $linked['endsOn']) ?? (string) $linked['endsOn']),
                    'amount' => $this->context->amount((int) ($planned['amountCents'] ?? 0), $currency),
                    'end' => ($planned['endsOn'] ?? null) === null ? $this->context->text('loans.instalment.noEnd') : (Formatter::date((string) $planned['endsOn']) ?? (string) $planned['endsOn']),
                ]),
                default => $this->context->text('loans.instalment.linked'),
            };

            return Component::render(Component::CARD, [
                'title' => $this->context->text('loans.instalment.title'),
                'level' => 2,
                'hidden' => false,
                'lead' => $lead,
                'body' => '',
                'note' => null,
                'action' => $linked['deleted']
                    ? ['label' => $this->context->text('loans.instalment.trash'), 'path' => Routes::TRASH]
                    : ['label' => $this->context->text('loans.instalment.open'), 'path' => Routes::MOVEMENTS . '/' . $linked['id']],
            ]);
        }

        if ($plan['instalment'] === null) {
            return '';
        }

        $denied = $this->context->denied(Permissions::RECURRING_WRITE, 'loans.instalment.title');

        if ($denied !== null) {
            return $denied;
        }

        $form = Component::render(Component::FORM, [
            'id' => self::INSTALMENT_FORM,
            'action' => Routes::LOANS_INSTALMENT,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [self::IDENTIFIER_FIELD => (string) (int) $loan['id']],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('loans.instalment.submit'),
            'submitting' => $this->context->text('loans.instalment.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('loans.instalment.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('loans.instalment.lead', [
                'amount' => $this->context->amount((int) $plan['instalment'], $currency),
            ]),
            'body' => $form,
            'note' => $this->context->text($loan['starts_on'] === null ? 'loans.instalment.undated' : 'loans.instalment.note'),
            'action' => null,
        ]);
    }

    /**
     * Il modulo per salvare la simulazione, solo quando c'è un piano.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function keepCard(array $values, array $errors, string $currency): string
    {
        $error = $errors[self::NAME_FIELD] ?? null;

        $form = Component::render(Component::FORM, [
            'id' => self::CREATE_FORM,
            'action' => Routes::LOANS,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->formKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => $this->hiddenValues($values),
            'summary' => null,
            'fields' => Component::fields([[Component::FIELD, [
                'id' => self::CREATE_FORM . '-' . self::NAME_FIELD,
                'name' => self::NAME_FIELD,
                'label' => $this->context->text('loans.field.name.label'),
                'type' => 'text',
                'value' => $values[self::NAME_FIELD] ?? '',
                'hint' => $this->context->text('loans.field.name.hint'),
                'error' => $error === null ? null : $this->context->text($error),
                'required' => true,
                'disabled' => false,
                'autocomplete' => null,
                'inputmode' => null,
                'maxlength' => self::NAME_MAX,
                'options' => [],
            ]]], $this->context->text('field.optional')),
            'submit' => $this->context->text('loans.keep.submit'),
            'submitting' => $this->context->text('loans.keep.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => true,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('loans.keep.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->keepLead($values, $currency),
            'body' => $form,
            'note' => $this->context->text('loans.keep.note'),
            'action' => null,
        ]);
    }

    /**
     * La riga con il finanziamento che si sta per salvare.
     *
     * @param array<string, string> $values
     */
    private function keepLead(array $values, string $currency): string
    {
        return $this->context->plural('loans.keep.lead', (int) $values[self::TERM_FIELD], [
            'amount' => $this->context->amount((int) Money::parse($values[self::PRINCIPAL_FIELD]), $currency),
            'rate' => $this->rateText((int) Money::parse($values[self::RATE_FIELD])),
        ]);
    }

    /**
     * Il modulo che riscrive un finanziamento.
     *
     * @param array<string, mixed>  $loan
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editCard(array $loan, array $values, array $errors, ?string $conflict = null): string
    {
        $form = Component::render(Component::FORM, [
            'id' => self::EDIT_FORM,
            'action' => Routes::LOANS_SAVE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->formKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) (int) $loan['id'],
                Version::FIELD => (string) (int) $loan['version'],
            ],
            'summary' => $this->context->formSummary(self::EDIT_FORM, $errors),

            'fields' => ($conflict ?? '') . Component::fields($this->editFields($values, $errors), $this->context->text('field.optional')),
            'submit' => $this->context->text('loans.edit.submit'),
            'submitting' => $this->context->text('loans.edit.submitting'),
            'secondary' => [
                'label' => $this->context->text('loans.back'),
                'path' => Routes::LOANS,
            ],
            'danger' => false,
            'guard' => true,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('loans.edit.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('loans.edit.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il gesto che cancella un finanziamento.
     *
     * @param array<string, mixed> $loan
     */
    private function removalCard(array $loan, int $id): string
    {
        $form = Component::render(Component::FORM, [
            'id' => self::DELETE_FORM,
            'action' => Routes::LOANS_DELETE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) (int) $loan['version'],
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('loans.delete.submit'),
            'submitting' => $this->context->text('loans.delete.submitting'),
            'secondary' => null,
            'danger' => true,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('loans.delete.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('loans.delete.lead'),
            'body' => $form,
            'note' => $this->context->text('loans.delete.note'),
            'action' => null,
        ]);
    }

    /**
     * I cinque campi del simulatore, con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function simulatorFields(array $values, array $errors): string
    {
        $state = ['values' => $values, 'errors' => $errors];

        return Component::fields([
            $this->field(self::SIMULATE_FORM, self::PRINCIPAL_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            $this->field(self::SIMULATE_FORM, self::RATE_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
            ]),
            $this->context->glossary('nominalRate'),
            $this->field(self::SIMULATE_FORM, self::TERM_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => self::TERM_MAX_LENGTH,
                'inputmode' => 'numeric',
            ]),
            $this->field(self::SIMULATE_FORM, self::FEES_FIELD, 'text', $state, [
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            $this->field(self::SIMULATE_FORM, self::START_FIELD, 'date', $state, [
                'maxlength' => CalendarDate::LENGTH,
            ]),
        ], $this->context->text('field.optional'));
    }

    /**
     * I sei campi del modulo di riscrittura: i cinque del simulatore più il nome.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function editFields(array $values, array $errors): array
    {
        $state = ['values' => $values, 'errors' => $errors];

        return [
            $this->field(self::EDIT_FORM, self::NAME_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => self::NAME_MAX,
            ]),
            $this->field(self::EDIT_FORM, self::PRINCIPAL_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            $this->field(self::EDIT_FORM, self::RATE_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
            ]),
            $this->context->glossary('nominalRate'),
            $this->field(self::EDIT_FORM, self::TERM_FIELD, 'text', $state, [
                'required' => true,
                'maxlength' => self::TERM_MAX_LENGTH,
                'inputmode' => 'numeric',
            ]),
            $this->field(self::EDIT_FORM, self::FEES_FIELD, 'text', $state, [
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            $this->field(self::EDIT_FORM, self::START_FIELD, 'date', $state, [
                'maxlength' => CalendarDate::LENGTH,
            ]),
        ];
    }

    /**
     * Un campo, con il nome che porta nell'indirizzo.
     *
     * @param array{values: array<string, string>, errors: array<string, string>} $state i valori scritti e gli errori del modulo
     * @param array<string, mixed>  $extra
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function field(
        string $form,
        string $name,
        string $type,
        array $state,
        array $extra,
    ): array {
        $error = $state['errors'][$name] ?? null;

        return [Component::FIELD, $extra + [
            'id' => $form . '-' . $name,
            'name' => $form === self::SIMULATE_FORM ? self::QUERY_OF[$name] : $name,
            'label' => $this->context->text('loans.field.' . $name . '.label'),
            'type' => $type,
            'value' => $state['values'][$name] ?? '',
            'hint' => $this->context->text('loans.field.' . $name . '.hint'),
            'error' => $error === null ? null : $this->context->text($error),
            'required' => false,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => [],
        ]];
    }

    /**
     * I valori della simulazione come campi nascosti.
     *
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function hiddenValues(array $values): array
    {
        $hidden = [];

        foreach (array_keys(self::QUERY_OF) as $name) {
            $hidden[$name] = $values[$name] ?? '';
        }

        return $hidden;
    }

    /**
     * I valori chiesti dall'indirizzo, oppure null se non ce n'è nessuno.
     *
     * @return array<string, string>|null
     */
    private function asked(): ?array
    {
        $values = $this->blank();
        $found = false;

        foreach (self::QUERY_OF as $name => $query) {
            $written = $this->context->query($query);

            if ($written === null) {
                continue;
            }

            $found = true;
            $values[$name] = trim($written);
        }

        return $found ? $values : null;
    }

    /**
     * I valori inviati, senza spazi ai bordi.
     *
     * @return array<string, string>
     */
    private function submitted(): array
    {
        $values = $this->blank();

        foreach (array_keys($values) as $name) {
            $values[$name] = trim($this->context->form($name) ?? '');
        }

        return $values;
    }

    /**
     * I valori dei moduli vuoti.
     *
     * @return array<string, string>
     */
    private function blank(): array
    {
        return [
            self::NAME_FIELD => '',
            self::PRINCIPAL_FIELD => '',
            self::RATE_FIELD => '',
            self::TERM_FIELD => '',
            self::FEES_FIELD => '',
            self::START_FIELD => '',
        ];
    }

    /**
     * I valori di un finanziamento come li mostra il modulo.
     *
     * @param array<string, mixed> $loan
     * @return array<string, string>
     */
    private function valuesOf(array $loan): array
    {
        return [
            self::NAME_FIELD => (string) $loan['name'],
            self::PRINCIPAL_FIELD => Money::write((int) $loan['principal_cents']),
            self::RATE_FIELD => Money::write((int) $loan['rate_bp']),
            self::TERM_FIELD => (string) (int) $loan['term_months'],
            self::FEES_FIELD => Money::write((int) $loan['fees_cents']),
            self::START_FIELD => $loan['starts_on'] === null ? '' : (string) $loan['starts_on'],
        ];
    }

    /**
     * Se i tre valori obbligatori ci sono.
     *
     * @param array<string, string> $values
     */
    private function hasValues(array $values): bool
    {
        foreach ([self::PRINCIPAL_FIELD, self::RATE_FIELD, self::TERM_FIELD] as $name) {
            if (($values[$name] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Gli errori dei valori scritti, tutti insieme; il nome si controlla solo al salvataggio.
     *
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function errorsIn(array $values, bool $named): array
    {
        $errors = [];

        if ($named) {
            $name = $values[self::NAME_FIELD];

            if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > self::NAME_MAX) {
                $errors[self::NAME_FIELD] = 'loans.field.name.error';
            }
        }

        $principal = Money::parse($values[self::PRINCIPAL_FIELD]);

        if ($principal === null || $principal < 1 || $principal > Loan::MAX_PRINCIPAL) {
            $errors[self::PRINCIPAL_FIELD] = 'loans.field.principal.error';
        }

        $rate = Money::parse($values[self::RATE_FIELD]);

        if ($rate === null || $rate < 0 || $rate > Loan::MAX_RATE_BP) {
            $errors[self::RATE_FIELD] = 'loans.field.rate.error';
        }

        return $errors + $this->planErrorsIn($values);
    }

    /**
     * Gli errori di durata, spese e data della prima rata.
     *
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function planErrorsIn(array $values): array
    {
        $errors = [];

        $term = $values[self::TERM_FIELD];

        if (
            preg_match('/^[1-9][0-9]{0,2}$/', $term) !== 1
            || (int) $term < Loan::MIN_TERM
            || (int) $term > Loan::MAX_TERM
        ) {
            $errors[self::TERM_FIELD] = 'loans.field.term.error';
        }

        $fees = $values[self::FEES_FIELD];
        $parsedFees = $fees === '' ? 0 : Money::parse($fees);

        if ($parsedFees === null || $parsedFees < 0 || $parsedFees > Loan::MAX_PRINCIPAL) {
            $errors[self::FEES_FIELD] = 'loans.field.fees.error';
        }

        $start = $values[self::START_FIELD];

        if ($start !== '' && !CalendarDate::valid($start)) {
            $errors[self::START_FIELD] = 'loans.field.start.error';
        }

        return $errors;
    }

    /**
     * Le spese di apertura, zero se assenti.
     *
     * @param array<string, string> $values
     */
    private function feesIn(array $values): int
    {
        $written = $values[self::FEES_FIELD] ?? '';

        return $written === '' ? 0 : (int) Money::parse($written);
    }

    /**
     * Il giorno della prima rata nella forma della colonna, oppure null.
     *
     * @param array<string, string> $values
     */
    private function startIn(array $values): ?string
    {
        $written = $values[self::START_FIELD] ?? '';

        return $written === '' || !CalendarDate::valid($written) ? null : $written;
    }

    /** L'anno del piano che si guarda; un anno che non c'è riporta al primo. */
    private function yearIn(int $span): int
    {
        $asked = $this->context->query(Routes::YEAR);

        if ($asked === null || preg_match('/^[1-9][0-9]{0,2}$/', $asked) !== 1) {
            return 1;
        }

        $year = (int) $asked;

        return $year > $span ? 1 : $year;
    }

    /** Il numero di un mese del piano, scritto per una persona. */
    private function monthLabel(int $month): string
    {
        return $this->context->text('loans.month', ['number' => (string) $month]);
    }

    /** La data della rata di un mese, contando dalla prima. */
    private function dateOf(string $start, int $month): string
    {
        $date = Schedule::afterMonths($start, $month - 1);

        return $date === null ? $this->context->text('loans.date.unknown') : (Formatter::date($date) ?? $date);
    }

    /** Un numero di mesi scritto per una persona. */
    private function monthsText(int $months): string
    {
        return $this->context->plural('loans.months', $months);
    }

    /** Un anno del piano, contando dal primo. */
    private function yearText(int $year): string
    {
        return $this->context->text('loans.year', ['number' => (string) $year]);
    }

    /** Un tasso in punti base scritto in percento. */
    private function rateText(int $rateBp): string
    {
        return $this->context->text('loans.rate', ['rate' => Formatter::number($rateBp, Money::DECIMALS)]);
    }

    /**
     * Il motivo per cui il piano non c'è.
     *
     * @param array<string, mixed> $plan
     */
    private function reasonText(array $plan): string
    {
        return $this->context->text('loans.plan.reason.' . ((string) ($plan['reason'] ?? Loan::NO_PRINCIPAL)), [
            'months' => (string) Loan::MAX_TERM,
            'rate' => Formatter::number(Loan::MAX_RATE_BP, Money::DECIMALS),
        ]);
    }

    /** L'indirizzo dell'elenco, con il segnalibro. */
    private function listPath(?string $cursor): string
    {
        return $cursor === null
            ? Routes::LOANS
            : Routes::LOANS . '?' . http_build_query([Routes::CURSOR => $cursor]);
    }

    /**
     * L'indirizzo di una simulazione, con l'anno che si guarda.
     *
     * @param array<string, string> $values
     */
    private function simulationPath(array $values, ?int $year): string
    {
        $query = [];

        foreach (self::QUERY_OF as $name => $key) {
            $written = $values[$name] ?? '';

            if ($written !== '') {
                $query[$key] = $written;
            }
        }

        if ($year !== null) {
            $query[Routes::YEAR] = (string) $year;
        }

        return $query === [] ? Routes::LOANS : Routes::LOANS . '?' . http_build_query($query);
    }

    /** L'indirizzo della scheda di un finanziamento, dalla tabella delle rotte. */
    private function loanPath(int $id, ?int $year): string
    {
        $path = Routes::LOANS . '/' . $id;

        return $year === null
            ? $path
            : $path . '?' . http_build_query([Routes::YEAR => (string) $year]);
    }

    /** Il ritorno all'elenco con l'esito. */
    private function backToList(string $outcome, ?string $item = null): Response
    {
        $undo = $item === null ? '' : '&' . Routes::UNDO . '=' . rawurlencode($item);

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::LOANS . '?' . Routes::OUTCOME . '=' . $outcome . $undo);
    }

    /** Il ritorno alla scheda di un finanziamento. */
    private function backToLoan(int $id, string $outcome): Response
    {
        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            $this->loanPath($id, null) . '?' . Routes::OUTCOME . '=' . $outcome,
        );
    }

    /** Il messaggio dell'esito di un invio. */
    private function noticeFor(?string $outcome, ?string $item = null): ?string
    {
        $notice = match ($outcome) {
            Routes::CREATED => [Component::TONE_SUCCESS, 'notice.done', 'loans.created'],
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'loans.saved'],
            Routes::DELETED => [Component::TONE_SUCCESS, 'notice.done', 'loans.deleted'],
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'loans.restored'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'loans.full'],
            Routes::ELSEWHERE => [Component::TONE_WARNING, 'notice.attention', 'loans.elsewhere'],
            Routes::INSTALMENT_ADDED => [Component::TONE_SUCCESS, 'notice.done', 'loans.instalment.added'],
            Routes::INSTALMENT_FULL => [Component::TONE_DANGER, 'notice.failed', 'loans.instalment.full'],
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
            TrashStore::LOAN,
            $item,
            $trash->deletedAt(TrashStore::LOAN, $item),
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
            $this->context->text('loans.invalid'),
        );
    }

    /**
     * L'avviso sul limite.
     *
     * @param array<string, mixed> $quota
     */
    private function limitNotice(array $quota): ?string
    {
        if ($quota['full']) {
            return $this->toast(null, Component::TONE_DANGER, 'notice.failed', $this->limitText('loans.limit.reached', $quota));
        }

        if (!$quota['near']) {
            return null;
        }

        return $this->toast(null, Component::TONE_WARNING, 'notice.attention', $this->limitText('loans.limit.near', $quota));
    }

    /** La valuta degli importi. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** L'identificativo di un finanziamento arrivato dal client; un valore storto vale come inesistente. */
    private function identifierIn(?string $value): int
    {
        if ($value === null || preg_match(Repository::IDENTIFIER_SHAPE, $value) !== 1) {
            throw new NotFoundError('Identificativo di finanziamento non utilizzabile.');
        }

        return (int) $value;
    }

    /**
     * Il finanziamento dell'invio, oppure il rifiuto.
     *
     * @return array<string, mixed>
     */
    private function found(int $id): array
    {
        $loan = $this->store()->find($id);

        if ($loan === null) {
            throw new NotFoundError('Finanziamento inesistente o di un altro proprietario.');
        }

        return $loan;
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

    /** Il deposito dei finanziamenti. */
    private function store(): LoanStore
    {
        return new LoanStore($this->context->database(), $this->membership());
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
            throw new ForbiddenError('Schermata dei finanziamenti raggiunta senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può cambiare quello che vede; la difesa vera sta nello strato dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::LOANS_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata dei finanziamenti raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
