<?php
declare(strict_types=1);

namespace Wf\Http;

use Closure;
use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\NotFoundError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ValidationError;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\Categories;
use Wf\Data\EventLog;
use Wf\Data\Operations;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Labels;
use Wf\Data\Repository;
use Wf\Data\Users;
use Wf\Data\Trash as TrashStore;
use Wf\Data\Version;
use Wf\Domain\Budget;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Label;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Domain\Resemblance;
use Wf\Domain\SafeText;
use Wf\Domain\SavedView;
use Wf\Domain\Series;
use Wf\Security\Csrf;
use Wf\Security\Encryption;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\Session;
use Wf\View\AfterSave;
use Wf\View\Companion;
use Wf\View\Component;
use Wf\View\Conflict;
use Wf\View\Continuity;
use Wf\View\Formatter;
use Wf\View\Tips;

/**
 * I movimenti ricorrenti: quanto esce a ogni periodo, quanto pesa su un mese, come è cambiato nel tempo.
 *
 * Le periodicità si mostrano in quota mensile. Un movimento che non vale più si sospende: la cancellazione manda
 * nel cestino anche lo storico degli importi. Un doppio invio riceve l'esito del primo.
 */
final class Recurring
{
    use ListScreen;
    use SavedViewReplies;
    use ScreenToast;

    /** L'area dei consigli per risparmiare che le schermate delle entrate e uscite portano in fondo. */
    private const ADVICE_AREA = 'subscriptions';

    public const NAME_FIELD = 'name';
    public const AMOUNT_FIELD = 'amount';
    public const FROM_FIELD = 'from';
    public const FREQUENCY_FIELD = 'frequency';
    public const DAY_FIELD = 'day';
    public const MONTH_FIELD = 'month';
    public const CATEGORY_FIELD = 'category';
    public const NECESSITY_FIELD = 'necessity';
    public const ACCOUNT_FIELD = 'account';
    public const START_FIELD = 'start';
    public const END_FIELD = 'end';
    /** Il campo delle etichette, separate da una virgola. */
    public const LABELS_FIELD = 'labels';

    public const NOTES_FIELD = 'notes';

    /** Il campo con il movimento simile già mostrato: distingue il primo invio dal secondo. */
    public const TWIN_FIELD = 'twin';

    /** Il campo che dice che la domanda sullo stipendio è già stata posta, e il suo valore. */
    public const SALARY_FIELD = 'salary';
    public const SALARY_ASKED = '1';

    /** Il campo nascosto con il movimento di cui parla un invio. */
    public const IDENTIFIER_FIELD = 'movement';

    /** Il campo con la riga dello storico da riportare in vigore. */
    public const ENTRY_FIELD = 'entry';

    /** Il campo con lo stato che l'invio vuole ottenere. */
    public const STATE_FIELD = 'state';

    /** Il campo nascosto che dice se l'inserimento è un'uscita o un'entrata. */
    public const DIRECTION_FIELD = 'direction';

    /** La lunghezza massima del nome di un movimento. */
    public const NAME_MAX = 150;

    /** La lunghezza massima della nota: il valore è cifrato e deve stare nei duemila byte della colonna. */
    public const NOTES_MAX = 400;

    /** L'importo massimo di un movimento, lo stesso del reddito annuo massimo. */
    public const AMOUNT_MAX_CENTS = 100000000000;

    /** Le cifre del giorno e del mese di addebito. */
    public const DAY_DIGITS = 2;

    /** I nomi dei gesti nel registro delle azioni. */
    public const CREATE_EVENT = 'recurring.create';
    public const UPDATE_EVENT = 'recurring.update';
    public const SUSPEND_EVENT = 'recurring.suspend';
    public const RESUME_EVENT = 'recurring.resume';
    public const NECESSITY_EVENT = 'recurring.necessity';
    public const SALARY_EVENT = 'recurring.salary';
    public const REVERT_EVENT = 'recurring.revert';
    public const DELETE_EVENT = 'recurring.delete';

    /** I nomi degli ordinamenti nell'indirizzo e nel deposito. */
    private const SORT_KEYS = [
        Routes::SORT_AMOUNT => RecurringStore::SORT_AMOUNT,
        Routes::SORT_SHARE => RecurringStore::SORT_SHARE,
    ];

    /** L'ordinamento di partenza: dal più caro al meno caro. */
    private const DEFAULT_SORT = [['key' => Routes::SORT_AMOUNT, 'descending' => true]];

    /** Le colonne che si possono togliere dalla vista, nell'ordine della tabella. */
    private const HIDEABLE = [
        Routes::COLUMN_CATEGORY,
        Routes::COLUMN_FREQUENCY,
        Routes::COLUMN_WHEN,
        Routes::COLUMN_SHARE,
    ];

    /** Le colonne visibili quando l'indirizzo tace: tutte tranne il giorno. */
    private const DEFAULT_COLUMNS = [
        Routes::COLUMN_CATEGORY,
        Routes::COLUMN_FREQUENCY,
        Routes::COLUMN_SHARE,
    ];

    /** La chiave del testo di ciascuna colonna. */
    private const COLUMN_LABELS = [
        Routes::COLUMN_CATEGORY => 'movements.column.category',
        Routes::COLUMN_FREQUENCY => 'movements.column.frequency',
        Routes::COLUMN_WHEN => 'movements.column.when',
        Routes::COLUMN_SHARE => 'movements.column.share',
    ];

    /** Gli identificativi dei moduli e dei messaggi. */
    private const NOTICE_ID = 'movements-notice';
    private const VIEW_NOTICE_ID = 'movements-views-notice';
    public const CREATE_FORM = 'movement-new';
    private const EDIT_FORM = 'movement-edit';
    private const STATE_FORM = 'movement-state';
    private const NECESSITY_FORM = 'movement-necessity';
    private const SALARY_FORM = 'movement-salary';
    private const REVERT_FORM = 'movement-revert';
    private const DELETE_FORM = 'movement-delete';

    /** Le celle del riepilogo che un gesto immediato riscrive senza ricaricare. */
    private const STATUS_VALUE = 'movement-status';
    private const NECESSITY_VALUE = 'movement-necessity';

    /** @var array<string, string>|null i nomi delle categorie, letti una volta per richiesta */
    private ?array $categories = null;

    /** @var string|null l'uscita ricordata dopo il salvataggio, letta una volta per richiesta */
    private ?string $afterSave = null;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco dei movimenti, in vigore o sospesi, con il modulo già compilato se c'è un movimento da copiare. */
    public function index(): Response
    {
        $this->identity();
        $source = $this->copiedIn();

        return Response::html(Response::STATUS_OK, $this->listPage(
            $source === null ? $this->viewedDirection() : (string) $source['direction'],
            $source === null ? $this->blank() : $this->valuesOf($source),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
            $source === null ? null : (int) $source['id'],
        ));
    }

    /** La scheda di un movimento, con il modulo e lo storico. */
    public function show(): Response
    {
        $this->identity();
        $movement = $this->found($this->identifierIn($this->context->segment()));

        return Response::html(Response::STATUS_OK, $this->movementPage(
            $movement,
            $this->valuesOf($movement),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME), $this->context->query(Routes::UNDO)),
        ));
    }

    /** L'inserimento di un movimento nuovo. */
    public function create(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $direction = $this->submittedDirection();
        $quota = Quota::state(Movement::total($store->monthlyGroups(CalendarDate::today($this->context->now()))), Quota::RECURRING);

        if ($quota['full']) {
            $this->deny(self::CREATE_EVENT, 'Inserimento di un movimento oltre il limite dichiarato.');

            return $this->backToList($direction, Routes::FULL);
        }

        $submitted = $this->submitted();
        $errors = $this->errorsIn($submitted, $direction);

        if ($errors !== []) {
            $this->deny(self::CREATE_EVENT, 'Campi non validi nell\'inserimento di un movimento.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->listPage($direction, $submitted, $errors, $this->refusal()));
        }

        $shown = $this->twinShown($store, $submitted, $direction, $identity)
            ?? $this->salaryShown($submitted, $direction, $identity);

        if ($shown !== null) {
            return $shown;
        }

        $done = $this->inserted($store, $submitted, $direction);

        $created = (int) $done['result']['movement'];

        $this->done($done, self::CREATE_EVENT, $identity, $created, 'Movimento inserito.');

        return match ($this->afterIn($identity)) {
            AfterSave::ANOTHER => $this->backToForm($direction, Routes::CREATED),
            AfterSave::CLOSE => $this->backToList($direction, Routes::CREATED),
            default => $this->backToMovement($created, Routes::CREATED),
        };
    }

    /**
     * La pagina con il movimento simile, mostrata prima di scrivere, oppure null.
     *
     * @param array<string, string> $submitted
     */
    private function twinShown(RecurringStore $store, array $submitted, string $direction, int $identity): ?Response
    {
        $twin = Resemblance::closest($this->comparableOf($submitted, $direction), $store->comparable($direction));

        if ($twin !== null && $this->twinIn() !== $twin['id']) {
            $this->context->logger()->write(
                Logger::INFO,
                self::CREATE_EVENT,
                'pending',
                'Movimento somigliante mostrato prima di scrivere: ' . $twin['score'] . ' su cento.',
                $identity,
            );

            return Response::html(
                Response::STATUS_OK,
                $this->listPage($direction, $submitted, [], $this->twinNotice($twin), $twin['id']),
            );
        }

        return null;
    }

    /** Se la domanda sullo stipendio è già stata posta in questo modulo. */
    private bool $salaryAsked = false;

    /**
     * La pagina con la domanda sullo stipendio, prima di scrivere un'entrata che gli somiglia, oppure null.
     *
     * @param array<string, string> $submitted
     */
    private function salaryShown(array $submitted, string $direction, int $identity): ?Response
    {
        if ($direction !== Movement::INCOMING || $this->context->form(self::SALARY_FIELD) === self::SALARY_ASKED) {
            return null;
        }

        $salary = $this->salaryPlan();
        $amount = Money::parse($submitted[self::AMOUNT_FIELD]);

        if ($amount === null || !Budget::resemblesSalary(
            $submitted[self::NAME_FIELD],
            $amount,
            $submitted[self::FREQUENCY_FIELD],
            $salary['income'],
            $salary['payments'],
        )) {
            return null;
        }

        $this->context->logger()->write(
            Logger::INFO,
            self::CREATE_EVENT,
            'pending',
            'Entrata che somiglia allo stipendio mostrata prima di scrivere.',
            $identity,
        );
        $this->salaryAsked = true;

        $notice = Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => 'warning',
            'title' => $this->context->text('notice.attention'),
            'text' => $this->context->text('movements.salary.twin', [
                'amount' => $this->context->amount($salary['income'], $this->currency()),
                'payments' => (string) $salary['payments'],
            ]),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => [
                'label' => $this->context->text('movements.salary.open'),
                'path' => Routes::SETTINGS,
            ],
        ]);

        return Response::html(Response::STATUS_OK, $this->listPage($direction, $submitted, [], $notice, $this->twinIn()));
    }

    /**
     * Scrive il movimento con le etichette dentro l'operazione con la sua chiave.
     *
     * @param array<string, string> $submitted
     * @return array<string, mixed>
     */
    private function inserted(RecurringStore $store, array $submitted, string $direction): array
    {
        return $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::CREATE_EVENT,
            function () use ($store, $submitted, $direction): array {
                $written = $store->create(
                    [
                        'name' => $submitted[self::NAME_FIELD],
                        'amountCents' => (int) $this->amountIn($submitted),
                        'validFrom' => $submitted[self::FROM_FIELD],
                        'direction' => $direction,
                        'frequency' => $submitted[self::FREQUENCY_FIELD],
                        'categoryCode' => $this->categoryIn($submitted, $direction),
                        'essential' => $this->necessityIn($submitted, $direction),
                        'distinctFromSalary' => $direction === Movement::INCOMING
                            && $this->context->form(self::SALARY_FIELD) === self::SALARY_ASKED ? 1 : 0,
                        'accountId' => $this->accountIn($submitted),
                        'chargeDay' => $this->dayIn($submitted),
                        'chargeMonth' => $this->monthIn($submitted),
                        'startsOn' => $this->optionalDateIn($submitted[self::START_FIELD]),
                        'endsOn' => $this->optionalDateIn($submitted[self::END_FIELD]),
                        'sealedNotes' => $this->sealedNoteIn($submitted),
                    ],
                );

                $this->labels()->attach($written, Label::parse($submitted[self::LABELS_FIELD]));

                return ['movement' => $written];
            },
        );
    }

    /** La riscrittura di un movimento esistente. */
    public function save(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];

        $direction = (string) $movement['direction'];

        $submitted = Conflict::resolve(
            $this->submitted(),
            $this->storedValuesOf($movement),
            Conflict::taken(array_keys($this->blank()), $this->context->form(...)),
        );
        $errors = $this->errorsIn($submitted, $direction);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Campi non validi nella riscrittura di un movimento.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->movementPage($movement, $submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->rewrite($store, $id, $revision, $submitted, $direction);
        } catch (ConflictError $clash) {
            return $this->clashed($clash, $id, $revision, $submitted);
        }

        $this->done($done, self::UPDATE_EVENT, $identity, $id, 'Movimento riscritto.');

        return match ($this->afterIn($identity)) {
            AfterSave::ANOTHER => $this->backToForm($direction, Routes::SAVED),
            AfterSave::CLOSE => $this->backToList($direction, Routes::SAVED),
            default => $this->backToMovement($id, Routes::SAVED),
        };
    }

    /**
     * Riscrive il movimento con le etichette dentro l'operazione con la sua chiave.
     *
     * @param array<string, string> $submitted
     * @return array<string, mixed>
     */
    private function rewrite(RecurringStore $store, int $id, int $revision, array $submitted, string $direction): array
    {
        return $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::UPDATE_EVENT,
            function () use ($store, $id, $revision, $submitted, $direction): array {
                $store->update(
                    $id,
                    $revision,
                    [
                        'name' => $submitted[self::NAME_FIELD],
                        'amountCents' => (int) $this->amountIn($submitted),
                        'validFrom' => $submitted[self::FROM_FIELD],
                        'direction' => $direction,
                        'frequency' => $submitted[self::FREQUENCY_FIELD],
                        'categoryCode' => $this->categoryIn($submitted, $direction),
                        'essential' => $this->necessityIn($submitted, $direction),
                        'accountId' => $this->accountIn($submitted),
                        'chargeDay' => $this->dayIn($submitted),
                        'chargeMonth' => $this->monthIn($submitted),
                        'startsOn' => $this->optionalDateIn($submitted[self::START_FIELD]),
                        'endsOn' => $this->optionalDateIn($submitted[self::END_FIELD]),
                        'sealedNotes' => $this->sealedNoteIn($submitted),
                    ],
                );

                $this->labels()->attach($id, Label::parse($submitted[self::LABELS_FIELD]));

                return ['movement' => $id];
            },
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

        $this->deny(self::UPDATE_EVENT, 'Riscrittura di un movimento costruita su una revisione vecchia.');

        $direction = (string) $current['direction'];
        $categories = $this->categories();
        $block = Conflict::composed(
            self::EDIT_FORM . '-conflict',
            $this->fieldsFor(self::EDIT_FORM, $direction, $submitted, [], $categories),
            ['submitted' => $submitted, 'current' => $this->storedValuesOf($current), 'veiled' => $this->context->concealed()],
            $this->context->text(...),
            $this->movementPath($id),
        );

        return Response::html(Response::STATUS_CONFLICT, $this->movementPage($current, $submitted, [], $this->toast(
            self::NOTICE_ID,
            Component::TONE_WARNING,
            'notice.attention',
            $this->context->text('movements.conflict'),
        ), $block));
    }

    /**
     * I valori della riga come li mostra il modulo, senza la data da cui l'importo vale.
     *
     * @param array<string, mixed> $movement
     * @return array<string, string>
     */
    private function storedValuesOf(array $movement): array
    {
        $values = $this->valuesOf($movement);
        unset($values[self::FROM_FIELD]);

        return $values;
    }

    /** Sospende o rimette in vigore un movimento, secondo lo stato chiesto dall'invio. */
    public function state(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];
        $target = $this->context->form(self::STATE_FIELD) ?? '';

        if (!in_array($target, RecurringStore::STATUSES, true)) {
            throw new ValidationError([self::STATE_FIELD], 'Stato non previsto per un movimento ricorrente.');
        }

        $suspending = $target === RecurringStore::PAUSED;
        $event = $suspending ? self::SUSPEND_EVENT : self::RESUME_EVENT;

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                $event,
                function () use ($store, $id, $revision, $target): array {
                    $store->setStatus($id, $revision, $target);

                    return ['movement' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, $event, $id, $revision);
        }

        $this->done($done, $event, $identity, $id, $suspending ? 'Movimento sospeso.' : 'Movimento in vigore.');

        if ($this->context->asksData()) {
            return $this->applied(
                $revision,
                $suspending ? RecurringStore::ACTIVE : RecurringStore::PAUSED,
                $suspending ? 'movements.suspended' : 'movements.resumed',
                'movements.status.' . $target,
            );
        }

        return $this->backToMovement($id, $suspending ? Routes::SUSPENDED : Routes::RESUMED);
    }

    /** Dichiara una spesa necessaria o rinunciabile. */
    public function necessity(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];
        $flag = Movement::flagOf($this->context->form(self::NECESSITY_FIELD) ?? '');

        if ($flag === null) {
            throw new ValidationError([self::NECESSITY_FIELD], 'Valore non previsto per una spesa essenziale.');
        }

        if ((string) $movement['direction'] !== Movement::OUTGOING) {
            $this->deny(self::NECESSITY_EVENT, 'Necessità dichiarata su un movimento in entrata.');

            throw new ValidationError(
                [self::NECESSITY_FIELD],
                'La necessità appartiene alle sole uscite ricorrenti.',
            );
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::NECESSITY_EVENT,
                function () use ($store, $id, $revision, $flag): array {
                    $store->setEssential($id, $revision, $flag);

                    return ['movement' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::NECESSITY_EVENT, $id, $revision);
        }

        return $this->necessityDone($done, $identity, $id, $revision, $flag);
    }

    /** Dice che un'entrata non è lo stipendio delle impostazioni. Vale solo per le entrate. */
    public function salaryAnswer(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];

        if ((string) $movement['direction'] !== Movement::INCOMING) {
            $this->deny(self::SALARY_EVENT, 'Risposta sullo stipendio data per un movimento in uscita.');

            throw new ValidationError([self::IDENTIFIER_FIELD], 'La risposta sullo stipendio appartiene alle sole entrate.');
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::SALARY_EVENT,
                function () use ($store, $id, $revision): array {
                    $store->setDistinctFromSalary($id, $revision);

                    return ['movement' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::SALARY_EVENT, $id, $revision);
        }

        if ($done['replayed']) {
            $this->context->logger()->write(Logger::INFO, self::SALARY_EVENT, 'repeated', 'Risposta già data dal primo invio.', $identity);
        } else {
            $this->context->events()->record(self::SALARY_EVENT, EventLog::SUCCESS, $identity, $id);
            $this->context->logger()->write(Logger::INFO, self::SALARY_EVENT, 'success', 'Entrata dichiarata diversa dallo stipendio.', $identity);
        }

        return $this->backToMovement($id, Routes::SALARY_ANSWERED);
    }

    /**
     * L'esito della necessità dichiarata: registro, risposta ai dati o ritorno alla scheda.
     *
     * @param array{result: array<string, mixed>, replayed: bool} $done
     */
    private function necessityDone(array $done, int $identity, int $id, int $revision, int $flag): Response
    {
        $needed = $flag === Movement::NEEDED_FLAG;

        $this->done(
            $done,
            self::NECESSITY_EVENT,
            $identity,
            $id,
            $needed ? 'Spesa dichiarata necessaria.' : 'Spesa dichiarata rinunciabile.',
        );

        if ($this->context->asksData()) {
            return $this->applied(
                $revision,
                $needed ? Movement::OPTIONAL : Movement::NEEDED,
                $needed ? 'movements.marked' : 'movements.unmarked',
                'movements.necessity.' . Movement::choiceOf($flag),
            );
        }

        return $this->backToMovement($id, $needed ? Routes::NEEDED : Routes::GIVEUP);
    }

    /** Un gesto immediato su una revisione vecchia: la risposta dice com'è la riga adesso. */
    private function elsewhere(ConflictError $clash, string $event, int $id, int $revision): Response
    {
        $current = $this->found($id);

        if ((int) $current['version'] === $revision) {
            throw $clash;
        }

        $this->deny($event, 'Gesto immediato costruito su una revisione vecchia.');

        if (!$this->context->asksData()) {
            return $this->backToMovement($id, Routes::ELSEWHERE);
        }

        $paused = (string) $current['status'] === RecurringStore::PAUSED;
        $needed = (int) $current['essential'] === Movement::NEEDED_FLAG;
        $status = $event === self::NECESSITY_EVENT;

        return Response::json(Response::STATUS_CONFLICT, [
            'status' => Response::STATUS_CONFLICT,
            'version' => (int) $current['version'],
            'next' => $status
                ? ($needed ? Movement::OPTIONAL : Movement::NEEDED)
                : ($paused ? RecurringStore::ACTIVE : RecurringStore::PAUSED),
            'done' => $this->context->text('movements.elsewhere'),
            'shown' => $this->context->text($status
                ? 'movements.necessity.' . Movement::choiceOf((int) $current['essential'])
                : 'movements.status.' . (string) $current['status']),
            'operation' => Idempotency::newKey(),
        ]);
    }

    /** La risposta per la pagina rimasta aperta: revisione nuova, testi e un identificativo di operazione nuovo. */
    private function applied(int $revision, string $next, string $done, string $shown): Response
    {
        return Response::json(Response::STATUS_OK, [
            'status' => Response::STATUS_OK,
            'version' => $revision + 1,
            'next' => $next,
            'done' => $this->context->text($done),
            'shown' => $this->context->text($shown),
            'operation' => Idempotency::newKey(),
        ]);
    }

    /** Riporta in vigore un importo dello storico, da una data nuova. Lo storico cresce sempre in avanti. */
    public function revert(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];
        $entry = $this->identifierIn($this->context->form(self::ENTRY_FIELD));
        $from = trim($this->context->form(self::FROM_FIELD) ?? '');

        if (!CalendarDate::valid($from)) {
            $this->deny(self::REVERT_EVENT, 'Data non leggibile nel ripristino di un importo.');

            return $this->backToMovement($id, Routes::INVALID);
        }

        $amount = $store->amountAt($id, $entry);

        if ($amount === null) {
            throw new NotFoundError('Riga di storico assente o di un altro movimento.');
        }

        try {
            $done = $this->reverted($store, $movement, $revision, $amount, $from);
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::REVERT_EVENT, $id, $revision);
        }

        $this->done($done, self::REVERT_EVENT, $identity, $id, 'Importo precedente riportato in vigore.');

        return $this->backToMovement($id, Routes::REVERTED);
    }

    /**
     * Riscrive il movimento con l'importo dello storico e la sua data, dentro l'operazione con la sua chiave.
     *
     * @param array<string, mixed> $movement
     * @return array{result: array<string, mixed>, replayed: bool}
     */
    private function reverted(RecurringStore $store, array $movement, int $revision, int $amount, string $from): array
    {
        $id = (int) $movement['id'];

        return $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::REVERT_EVENT,
            function () use ($store, $movement, $id, $revision, $amount, $from): array {
                $store->update($id, $revision, [
                    'name' => (string) $movement['name'],
                    'amountCents' => $amount,
                    'validFrom' => $from,
                    'direction' => (string) $movement['direction'],
                    'frequency' => (string) $movement['frequency'],
                    'categoryCode' => (string) $movement['category_code'],
                    'essential' => (int) $movement['essential'],
                    'accountId' => $movement['account_id'] === null ? null : (int) $movement['account_id'],
                    'chargeDay' => $movement['charge_day'] === null ? null : (int) $movement['charge_day'],
                    'chargeMonth' => $movement['charge_month'] === null ? null : (int) $movement['charge_month'],
                    'startsOn' => $movement['starts_on'] === null ? null : (string) $movement['starts_on'],
                    'endsOn' => $movement['ends_on'] === null ? null : (string) $movement['ends_on'],

                    'sealedNotes' => isset($movement['notes']) ? (string) $movement['notes'] : null,
                ]);

                return ['movement' => $id];
            },
        );
    }

    /** Manda un movimento nel cestino, con il suo storico. */
    public function remove(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $movement = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $movement['id'];

        $now = $this->context->now();

        try {
            $done = $this->operations()->once(
                $now,
                $this->operationKey(),
                self::DELETE_EVENT,
                function () use ($store, $id, $revision, $now): array {
                    $store->delete($id, $revision, Session::stamp($now));

                    return ['movement' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::DELETE_EVENT, $id, $revision);
        }

        $this->done($done, self::DELETE_EVENT, $identity, $id, 'Movimento cancellato.');

        return $this->backToList(
            (string) $movement['direction'],
            Routes::DELETED,
            (string) $movement['public_id'],
        );
    }

    /** Salva la vista dell'elenco con un nome. */
    public function saveView(): Response
    {
        $identity = $this->identity();

        return $this->viewDone($this->savedViews()->save(), $identity);
    }

    /** Toglie una vista salvata. */
    public function forgetView(): Response
    {
        $identity = $this->identity();

        return $this->viewDone($this->savedViews()->forget(), $identity);
    }

    /**
     * La pagina dell'elenco, con valori ed errori del modulo per il ritorno da un invio rifiutato.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listPage(
        string $direction,
        array $values,
        array $errors,
        ?string $notice,
        ?int $twin = null,
    ): string {
        $shape = $this->shape();
        $incoming = $direction === Movement::INCOMING;
        $view = ['incoming' => $incoming] + $this->viewFrom($this->context->query(...));
        $paused = $view['paused'];
        $label = $view['label'];

        $store = $this->store();
        $status = $paused ? RecurringStore::PAUSED : RecurringStore::ACTIVE;
        $page = $this->pageOf($store, $view, $status, $direction, $shape);
        $selection = Movement::selection($store->totals(
            $status,
            $direction,
            $label,
            $paused ? null : CalendarDate::today($this->context->now()),
        ));
        $labelFilters = $this->labelFilters($view);
        $groups = $store->monthlyGroups(CalendarDate::today($this->context->now()));
        $monthly = Movement::monthly($groups);

        $quota = Quota::state(Movement::total($groups), Quota::RECURRING);

        $categories = $this->categories();

        return Response::view(__DIR__ . '/../View/movements.php', $this->frame('movements.title')
            + $this->summaryVariables($notice, $monthly, $quota)
            + $this->filterVariables($view, $labelFilters, $shape, $page['size'])
            + [
                'advice' => $this->context->advice(self::ADVICE_AREA),
                'list' => $this->listCard($page, $selection, $view, $categories),
                'more' => $this->moreLink($view, $page['next'], $incoming),
                'form' => $paused || $quota['full'] ? null : $this->createForm($direction, $values, $errors, $categories, $twin),
            ]
            + $this->importVariables());
    }

    /**
     * Le righe dell'elenco secondo la vista.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @return array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool}
     */
    private function pageOf(RecurringStore $store, array $view, string $status, string $direction, ListView $shape): array
    {
        $label = $view['label'];

        return $store->page(
            $this->context->query(Routes::CURSOR),
            $view['rows'],
            [
                'status' => $status,
                'direction' => $direction,
                'label' => $label,
            ],
            $shape->storeSort($view['sort']),
        );
    }

    /**
     * La parte alta dell'elenco: introduzione, avvisi, quadro mensile e consumo del limite.
     *
     * @param array<string, mixed> $monthly
     * @param array{used: int, limit: int, left: int, percent: int, near: bool, full: bool} $quota
     * @return array<string, mixed>
     */
    private function summaryVariables(?string $notice, array $monthly, array $quota): array
    {
        $notices = [];

        if ($notice !== null) {
            $notices[] = $notice;
        }

        $limitNotice = $this->limitNotice($quota);

        if ($limitNotice !== null) {
            $notices[] = $limitNotice;
        }

        return [
            'intro' => $this->context->text('movements.intro'),
            'notices' => $notices,
            'monthly' => $this->monthlyCard($monthly),
            'quotaText' => $this->limitText('movements.quota', $quota),
        ];
    }

    /**
     * I filtri dell'elenco.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param list<array{label: string, path: string, current: bool}> $labelFilters
     * @return array<string, mixed>
     */
    private function filterVariables(array $view, array $labelFilters, ListView $shape, int $size): array
    {
        return [
            'filters' => Component::render(Component::FILTERS, [
                'name' => null,
                'id' => null,
                'page' => true,
                'sort' => false,
                'choices' => $this->filters($view),
            ]),
            'labels' => $labelFilters === [] ? null : Component::render(Component::FILTERS, [
                'name' => $this->context->text('movements.labels.filter'),
                'id' => 'movements-labels',
                'page' => true,
                'sort' => false,
                'choices' => $labelFilters,
            ]),
            'views' => $this->savedViews()->panel($this->pathOf($view), $this->viewNoticeFor($this->context->query(Routes::OUTCOME))),
            'shape' => $shape->rows($view, $this->sortable($shape->shown($view)), $size, $this->pathOf(...), 'movements'),
            'applied' => $this->appliedFilters($view),
        ];
    }

    /**
     * Il collegamento alla pagina successiva, oppure null.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @return array{label: string, path: string}|null
     */
    private function moreLink(array $view, ?string $next, bool $incoming): ?array
    {
        return $next === null ? null : [
            'label' => $this->context->text($incoming ? 'movements.more.incoming' : 'movements.more'),
            'path' => $this->listPath($view, $next),
        ];
    }

    /**
     * Il modulo di inserimento, oppure il blocco che dice che il ruolo non lo concede.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $categories
     */
    private function createForm(string $direction, array $values, array $errors, array $categories, ?int $twin): string
    {
        $incoming = $direction === Movement::INCOMING;

        return $this->writes()
            ? $this->createCard($direction, $values, $errors, $categories, $twin)
            : $this->context->denied(
                Permissions::RECURRING_WRITE,
                'movements.create.' . ($incoming ? 'incoming' : 'outgoing') . '.title',
            );
    }

    /**
     * Il collegamento all'importazione.
     *
     * @return array{importLabel: string, importPath: string}
     */
    private function importVariables(): array
    {
        return [
            'importLabel' => $this->context->text('movements.import.link'),
            'importPath' => Routes::MOVEMENTS_IMPORT,
        ];
    }

    /**
     * La scheda di un movimento: riepilogo, modulo, storico e gesti.
     *
     * @param array<string, mixed>  $movement
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function movementPage(array $movement, array $values, array $errors, ?string $notice, ?string $conflict = null): string
    {
        $paused = (string) $movement['status'] === RecurringStore::PAUSED;
        $incoming = (string) $movement['direction'] === Movement::INCOMING;

        $view = $this->viewFrom($this->context->query(...));

        if ($this->pathOf($view) === Routes::MOVEMENTS) {
            $view = $this->plainView((string) $movement['direction'], (string) $movement['status']);
        }

        $this->context->streamHead();

        $id = (int) $movement['id'];
        $categories = $this->categories();
        $history = $this->store()->history($id, $this->context->query(Routes::CURSOR), null);
        $amounts = $this->store()->recentAmounts($id);
        $rises = $this->riseTexts(Series::anomalies(array_column($amounts, 'amount')), $amounts);

        $historyMore = $this->historyMore($id, $view, $history);

        return Response::view(
            __DIR__ . '/../View/movement.php',
            $this->frame($incoming ? 'movements.one.incoming.title' : 'movements.one.title') + [
                'companion' => $this->companion($view, $id),
                'advice' => $this->context->advice($incoming ? Tips::INCOMING_AREA : Tips::areaOf((string) $movement['category_code'])),
                'heading' => (string) $movement['name'],
                'continuity' => Continuity::name(Continuity::MOVEMENT, $id),
                'notices' => $notice === null ? [] : [$notice],
                'summary' => $this->summaryCard($movement, $categories),
                'form' => $this->writes()
                    ? $this->editCard($movement, $values, $errors, $categories, $conflict)
                    : $this->context->denied(
                        Permissions::RECURRING_WRITE,
                        'movements.edit.' . ($incoming ? 'incoming' : 'outgoing') . '.title',
                    ),
                'history' => $this->historyCard($movement, $history, $rises),
                'historyMore' => $historyMore,
                'state' => $this->writes() ? $this->stateCard($movement, $paused, $id) : null,
                'removal' => $this->writes() ? $this->removalCard($movement, $id, $history) : null,
                'backLabel' => $this->context->text($incoming ? 'movements.back.incoming' : 'movements.back'),
                'backPath' => $this->listPath($this->plainView((string) $movement['direction'], (string) $movement['status']), null),
            ],
        );
    }

    /**
     * Il collegamento alla pagina successiva dello storico, oppure null.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $history
     * @return array{label: string, path: string}|null
     */
    private function historyMore(int $id, array $view, array $history): ?array
    {
        $own = $this->movementPath($id, $view);
        return $history['next'] === null ? null : [
            'label' => $this->context->text('movements.history.more'),
            'path' => $own . (str_contains($own, '?') ? '&' : '?') . Routes::CURSOR . '=' . $history['next'],
        ];
    }

    /**
     * L'elenco accanto alla scheda: nome e importo di ogni riga.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function companion(array $view, int $current): string
    {
        $page = $this->store()->page(
            null,
            Companion::ROWS_MAX,
            [
                'status' => $view['paused'] ? RecurringStore::PAUSED : RecurringStore::ACTIVE,
                'direction' => $view['incoming'] ? Movement::INCOMING : Movement::OUTGOING,
                'label' => $view['label'],
            ],
            $this->shape()->storeSort($view['sort']),
        );
        $currency = $this->currency();
        $rows = [];

        foreach ($page['rows'] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'value' => $this->context->amount((int) $row['amount_cents'], $currency),
                'path' => $this->movementPath((int) $row['id'], $view),
            ];
        }

        return Companion::panel(
            [
                'id' => 'companion-movements',
                'title' => $this->context->text('movements.title'),
                'subject' => Continuity::MOVEMENT,
            ],
            $rows,
            $current,
            $page['next'] === null ? null : [
                'label' => $this->context->text('companion.rest'),
                'path' => $this->pathOf($view),
            ],
            $this->context->text('companion.empty'),
        );
    }

    /**
     * Quanto esce, quanto entra e che cosa resta ogni mese, con le uscite divise fra necessarie e rinunciabili.
     *
     * @param array<string, mixed> $monthly
     */
    private function monthlyCard(array $monthly): string
    {
        $currency = $this->currency();
        $salary = $this->salaryPlan();

        $flow = Budget::monthlyFlow($salary['income'], $salary['payments'], (int) $monthly['incomingShare'], (int) $monthly['total']);

        $rows = [
            [$this->context->text('movements.monthly.needed'), $monthly['essential'], (string) $monthly['essentialCount']],
            [$this->context->text('movements.monthly.optional'), $monthly['optional'], (string) $monthly['optionalCount']],
            [$this->context->text('movements.monthly.total'), $monthly['total'], (string) $monthly['count']],
        ];

        if ($flow['salary'] > 0) {
            $rows[] = [$this->context->text('movements.monthly.salary'), $flow['salary'], ''];
            $rows[] = [$this->context->text('movements.monthly.others'), $monthly['incomingShare'], (string) $monthly['incomingCount']];
        }

        $rows[] = [$this->context->text('movements.monthly.incoming'), $flow['income'], (string) $monthly['incomingCount']];
        $rows[] = [
            $this->context->text('movements.monthly.net'),
            $flow['net'],
            (string) ($monthly['count'] + $monthly['incomingCount']),
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('movements.monthly.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('movements.monthly.column.kind'), 'numeric' => false],
                ['label' => $this->context->text('movements.monthly.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('movements.monthly.column.movements'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $row): array => [
                    'cells' => [$row[0], $this->context->amount((int) $row[1], $currency), (string) $row[2]],
                    'current' => false,
                ],
                $rows,
            ),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.monthly.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text('movements.monthly.note', [
                'paused' => (string) ((int) $monthly['paused'] + (int) $monthly['incomingPaused']),
                'yearly' => $this->context->amount((int) $monthly['yearly'], $currency),
                'incoming' => $this->context->amount((int) $monthly['incomingYearly'], $currency),
            ]),
            'action' => null,
        ]);
    }

    /**
     * La tabella dei movimenti, o lo stato vuoto. Il piè porta il totale di tutte le pagine del filtro.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @param array{movements: int, amount: ?int, share: int, frequency: ?string} $selection
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param array<string, string> $categories
     */
    private function listCard(array $page, array $selection, array $view, array $categories): string
    {
        $incoming = $view['incoming'];
        $paused = $view['paused'];
        $kind = $incoming ? 'incoming' : 'outgoing';
        $state = $paused ? 'paused' : 'active';

        $salary = $this->salaryPlan();
        $counted = $incoming && !$paused && $view['label'] === null
            && Budget::monthlyIncome($salary['income'], $salary['payments']) > 0;
        $withSalary = $counted && $this->context->query(Routes::CURSOR) === null;

        if ($page['rows'] === [] && !$withSalary) {
            return Component::render(Component::EMPTY_STATE, [
                'filtered' => $paused,
                'title' => $this->context->text('movements.empty.' . $kind . '.' . $state . '.title'),
                'text' => $this->context->text('movements.empty.' . $kind . '.' . $state . '.text'),
                'action' => $paused ? [
                    'label' => $this->context->text('movements.filter.' . $kind . '.active'),
                    'path' => $this->listPath(['paused' => false] + $view, null),
                ] : [
                    'label' => $this->context->text('movements.empty.' . $kind . '.active.action'),
                    'path' => '#' . self::CREATE_FORM,
                ],
            ]);
        }

        $shape = $this->shape();
        $shown = $shape->shown($view);
        $currency = $this->currency();
        $rows = $this->movementRows($page, $view, $shown, $categories, $currency);

        if ($withSalary) {
            array_unshift($rows, $this->salaryRow($shown, $salary, $currency));
        }

        if ($counted) {
            $selection = $this->withSalary($selection, $salary);
        }

        [$columns, $footer] = $this->tableColumns($view, $shown, $shape, $selection, $currency);

        $title = $this->context->text('movements.list.' . $kind . '.' . $state);

        $table = Component::render(Component::TABLE, [
            'caption' => $title,
            'captionHidden' => true,
            'numeric' => false,
            'columns' => $columns,
            'rows' => $rows,
            'footer' => $footer,
        ]);

        return Component::render(Component::CARD, [
            'title' => $title,
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->orderText($view) . ' ' . $this->context->text('movements.list.' . $kind . '.' . $state . '.note'),
            'action' => null,
        ]);
    }

    /**
     * Le righe della tabella.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param list<string> $shown
     * @param array<string, string> $categories
     * @return list<array{cells: list<mixed>, current: bool}>
     */
    private function movementRows(array $page, array $view, array $shown, array $categories, string $currency): array
    {
        $incoming = $view['incoming'];
        $rows = [];

        foreach ($page['rows'] as $row) {
            $amount = (int) $row['amount_cents'];
            $frequency = (string) $row['frequency'];
            $cells = [[
                'text' => (string) $row['name'],
                'path' => $this->movementPath((int) $row['id'], $view),
                'continuity' => Continuity::name(Continuity::MOVEMENT, (int) $row['id']),
            ]];

            if (!$incoming && in_array(Routes::COLUMN_CATEGORY, $shown, true)) {
                $cells[] = $this->categoryName($categories, (string) $row['category_code']);
            }

            if (in_array(Routes::COLUMN_FREQUENCY, $shown, true)) {
                $cells[] = $this->context->text('movements.frequency.' . $frequency);
            }

            if (in_array(Routes::COLUMN_WHEN, $shown, true)) {
                $cells[] = $this->whenText($row);
            }

            $cells[] = $this->context->amount($amount, $currency);

            if (in_array(Routes::COLUMN_SHARE, $shown, true)) {
                $cells[] = $this->context->amount(Frequency::monthlyCents($amount, $frequency), $currency);
            }

            $rows[] = ['cells' => $cells, 'current' => false];
        }

        return $rows;
    }

    /**
     * La riga dello stipendio in cima alle entrate.
     *
     * @param list<string> $shown
     * @param array{income: int, payments: int} $salary
     * @return array{cells: list<mixed>, current: bool}
     */
    private function salaryRow(array $shown, array $salary, string $currency): array
    {
        $cells = [['text' => $this->context->text('movements.salary.name'), 'path' => Routes::SETTINGS]];

        if (in_array(Routes::COLUMN_FREQUENCY, $shown, true)) {
            $cells[] = $this->context->text('movements.salary.frequency', ['payments' => (string) $salary['payments']]);
        }

        if (in_array(Routes::COLUMN_WHEN, $shown, true)) {
            $cells[] = $this->context->text('movements.when.unset');
        }

        $cells[] = $this->context->amount($salary['income'], $currency);

        if (in_array(Routes::COLUMN_SHARE, $shown, true)) {
            $cells[] = $this->context->amount(Budget::monthlyIncome($salary['income'], $salary['payments']), $currency);
        }

        return ['cells' => $cells, 'current' => false];
    }

    /**
     * Il totale delle entrate con lo stipendio. Gli importi lo comprendono solo se tutto torna ogni mese.
     *
     * @param array{movements: int, amount: ?int, share: int, frequency: ?string} $selection
     * @param array{income: int, payments: int} $salary
     * @return array{movements: int, amount: ?int, share: int, frequency: ?string}
     */
    private function withSalary(array $selection, array $salary): array
    {
        $monthly = $salary['payments'] === Frequency::MONTHS
            && ($selection['frequency'] === null ? $selection['movements'] === 0 : $selection['frequency'] === Frequency::MONTHLY);

        return [
            'movements' => $selection['movements'],
            'amount' => $monthly && $selection['amount'] !== null ? $selection['amount'] + $salary['income'] : null,
            'share' => $selection['share'] + Budget::monthlyIncome($salary['income'], $salary['payments']),
            'frequency' => $monthly ? Frequency::MONTHLY : null,
        ];
    }

    /**
     * Lo stipendio delle impostazioni: netto di una mensilità e numero di mensilità, zero se non c'è.
     *
     * @return array{income: int, payments: int}
     */
    private function salaryPlan(): array
    {
        $settings = $this->context->settings();
        $plan = $settings === null ? ['income' => 0, 'payments' => 0, 'months' => 0] : $settings->plan();

        return ['income' => (int) $plan['income'], 'payments' => (int) $plan['payments']];
    }

    /**
     * Le intestazioni delle colonne e il piè con il totale del filtro.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param list<string> $shown
     * @param array{movements: int, amount: ?int, share: int, frequency: ?string} $selection
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function tableColumns(array $view, array $shown, ListView $shape, array $selection, string $currency): array
    {
        $incoming = $view['incoming'];

        $columns = [['label' => $this->context->text('movements.column.name'), 'numeric' => false]];
        $footer = [$this->context->plural(
            $view['paused'] ? 'movements.total' : 'movements.total.current',
            $selection['movements'],
            ['number' => (string) $selection['movements']],
        )];

        if (!$incoming && in_array(Routes::COLUMN_CATEGORY, $shown, true)) {
            $columns[] = ['label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_CATEGORY]), 'numeric' => false];
            $footer[] = '';
        }

        if (in_array(Routes::COLUMN_FREQUENCY, $shown, true)) {
            $columns[] = ['label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_FREQUENCY]), 'numeric' => false];
            $footer[] = '';
        }

        if (in_array(Routes::COLUMN_WHEN, $shown, true)) {
            $columns[] = ['label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_WHEN]), 'numeric' => false];
            $footer[] = '';
        }

        $columns[] = [
            'label' => $this->context->text('movements.column.amount'),
            'numeric' => true,
            'sort' => $shape->sortLink($view, Routes::SORT_AMOUNT, true, $this->pathOf(...)),
        ];
        $footer[] = $selection['amount'] === null ? '' : $this->context->amount($selection['amount'], $currency);

        if (in_array(Routes::COLUMN_SHARE, $shown, true)) {
            $columns[] = [
                'label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_SHARE]),
                'numeric' => true,
                'sort' => $shape->sortLink($view, Routes::SORT_SHARE, true, $this->pathOf(...)),
            ];
            $footer[] = $this->context->amount($selection['share'], $currency);
        }

        return [$columns, $footer];
    }

    /**
     * La frase che dice in che ordine sono le righe.
     *
     * @param array{incoming: bool, sort: list<array{key: string, descending: bool}>} $view
     */
    private function orderText(array $view): string
    {
        $first = $view['sort'][0];
        $key = $first['key'] === Routes::SORT_SHARE ? 'share' : 'amount';
        $direction = $first['descending'] ? 'descending' : 'ascending';

        return $this->context->text('movements.order.' . $key . '.' . $direction);
    }

    /**
     * Il modulo di inserimento.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $categories
     * @param int|null              $twin
     */
    private function createCard(
        string $direction,
        array $values,
        array $errors,
        array $categories,
        ?int $twin = null,
    ): string {
        $kind = $direction === Movement::INCOMING ? 'incoming' : 'outgoing';

        /* Un movimento nuovo non ha un importo precedente: il primo vale da oggi, senza chiederlo. */
        $hidden = [
            self::DIRECTION_FIELD => $direction,
            self::FROM_FIELD => $values[self::FROM_FIELD] ?? CalendarDate::today($this->context->now()),
        ];

        if ($twin !== null) {
            $hidden[self::TWIN_FIELD] = (string) $twin;
        }

        if ($this->salaryAsked) {
            $hidden[self::SALARY_FIELD] = self::SALARY_ASKED;
        }

        $form = $this->formFor(
            [
                'id' => self::CREATE_FORM,
                'action' => Routes::MOVEMENTS,
                'submit' => $this->context->text('movements.create.' . $kind . '.submit'),
                'submitting' => $this->context->text('movements.create.' . $kind . '.submitting'),
                'hidden' => $hidden,
                'choices' => $this->choicesFor([
                    AfterSave::STAY => 'movements.create.' . $kind . '.submit',
                    AfterSave::ANOTHER => 'movements.create.another',
                    AfterSave::CLOSE => 'movements.create.close',
                ]),
            ],
            $direction,
            $values,
            $errors,
            $categories,
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.create.' . $kind . '.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('movements.create.' . $kind . '.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il modulo che riscrive un movimento, con la revisione su cui è costruito.
     *
     * @param array<string, mixed>  $movement
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $categories
     */
    private function editCard(array $movement, array $values, array $errors, array $categories, ?string $conflict = null): string
    {
        $direction = (string) $movement['direction'];
        $incoming = $direction === Movement::INCOMING;
        $kind = $incoming ? 'incoming' : 'outgoing';

        $form = $this->formFor(
            [
                'id' => self::EDIT_FORM,
                'action' => Routes::MOVEMENTS_SAVE,
                'submit' => $this->context->text('movements.edit.submit'),
                'submitting' => $this->context->text('movements.edit.submitting'),
                'secondary' => [
                    'label' => $this->context->text($incoming ? 'movements.back.incoming' : 'movements.back'),
                    'path' => $this->listPath(
                        $this->plainView($direction, (string) $movement['status']),
                        null,
                    ),
                ],
                'hidden' => [
                    self::IDENTIFIER_FIELD => (string) (int) $movement['id'],
                    Version::FIELD => (string) (int) $movement['version'],
                ],
                'choices' => $this->choicesFor([
                    AfterSave::STAY => 'movements.edit.submit',
                    AfterSave::ANOTHER => 'movements.edit.another',
                    AfterSave::CLOSE => 'movements.edit.close',
                ]),
                'prelude' => $conflict ?? '',
            ],
            $direction,
            $values,
            $errors,
            $categories,
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.edit.' . $kind . '.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('movements.edit.' . $kind . '.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il riepilogo del movimento: importo, quota mensile e costo annuale.
     *
     * @param array<string, mixed>  $movement
     * @param array<string, string> $categories
     */
    private function summaryCard(array $movement, array $categories): string
    {
        $incoming = (string) $movement['direction'] === Movement::INCOMING;
        $rows = array_merge($this->summaryRows($movement, $categories), $this->summaryStateRows($movement));

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('movements.summary.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('movements.summary.column.field'), 'numeric' => false],
                ['label' => $this->context->text('movements.summary.column.value'), 'numeric' => false],
            ],
            'rows' => array_map(
                fn (array $row): array => [
                    'cells' => [$this->context->text($row[0]), $row[1]],
                    'current' => false,
                ],
                $rows,
            ),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.summary.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text($incoming ? 'movements.summary.incoming.note' : 'movements.summary.note'),
            'action' => $this->writes() ? [
                'label' => $this->context->text('movements.duplicate'),
                'path' => $this->copyPath((int) $movement['id']),
            ] : null,
        ]);
    }

    /**
     * Le righe del riepilogo fino alla necessità.
     *
     * @param array<string, mixed>  $movement
     * @param array<string, string> $categories
     * @return list<array{0: string, 1: mixed}>
     */
    private function summaryRows(array $movement, array $categories): array
    {
        $currency = $this->currency();
        $amount = (int) $movement['amount_cents'];
        $frequency = (string) $movement['frequency'];
        $direction = (string) $movement['direction'];
        $incoming = $direction === Movement::INCOMING;
        $account = $movement['account_name'];

        $rows = [['movements.column.direction', $this->context->text('movements.direction.' . $direction)]];

        if (!$incoming) {
            $rows[] = [
                'movements.column.category',
                $this->categoryName($categories, (string) $movement['category_code']),
            ];
        }

        $rows = array_merge($rows, [
            ['movements.column.account', is_string($account) && $account !== ''
                ? $account
                : $this->context->text('movements.account.none')],
            ['movements.column.frequency', $this->context->text('movements.frequency.' . $frequency)],
            ['movements.column.when', $this->whenText($movement)],
            ['movements.column.amount', $this->context->amount($amount, $currency)],
            ['movements.column.share', $this->context->amount(Frequency::monthlyCents($amount, $frequency), $currency)],
            ['movements.column.yearly', $this->context->amount(Frequency::yearlyCents($amount, $frequency), $currency)],
        ]);

        if (!$incoming) {
            $rows[] = ['movements.column.necessity', [
                'text' => $this->context->text(
                    'movements.necessity.' . Movement::choiceOf((int) $movement['essential']),
                ),
                'name' => self::NECESSITY_VALUE,
            ]];
        }

        return $rows;
    }

    /**
     * Le righe del riepilogo dopo la necessità: etichette, stato e date.
     *
     * @param array<string, mixed> $movement
     * @return list<array{0: string, 1: mixed}>
     */
    private function summaryStateRows(array $movement): array
    {
        $written = $this->labels()->of((int) $movement['id']);

        return [
            ['movements.column.labels', $written === []
                ? $this->context->text('movements.labels.none')
                : Label::write($written)],
            ['movements.column.status', [
                'text' => $this->context->text('movements.status.' . (string) $movement['status']),
                'name' => self::STATUS_VALUE,
            ]],
            ['movements.column.start', $this->dateText($movement['starts_on'])],
            ['movements.column.end', $this->dateText($movement['ends_on'])],
        ];
    }

    /**
     * Lo storico degli importi, dal più recente, e il modulo che ne riporta uno in vigore.
     *
     * @param array<string, mixed> $movement
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $history
     * @param array{lead: ?string, note: ?string} $rises
     */
    private function historyCard(array $movement, array $history, array $rises): string
    {
        $currency = $this->currency();
        $id = (int) $movement['id'];
        $current = (int) $movement['amount_cents'];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('movements.history.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('movements.history.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('movements.history.column.from'), 'numeric' => false],
                ['label' => $this->context->text('movements.history.column.recorded'), 'numeric' => false, 'sort' => ['path' => null, 'descending' => true]],
            ],
            'rows' => array_map(
                fn (array $row): array => [
                    'cells' => [
                        $this->context->amount((int) $row['amount_cents'], $currency),
                        $this->dateText($row['valid_from']),
                        $this->dateText(CalendarDate::fromMoment((string) $row['recorded_at'])),
                    ],
                    'current' => (int) $row['amount_cents'] === $current,
                ],
                $history['rows'],
            ),
        ]);

        $body = $table;
        $options = $this->revertOptions($history['rows'], $current, $currency);

        if ($options !== []) {
            $body .= $this->revertForm($id, (int) $movement['version'], $options);
        }

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.history.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $rises['lead'] === null
                ? $this->context->text('movements.history.lead')
                : $rises['lead'] . ' ' . $this->context->text('movements.history.lead'),
            'body' => $body,
            'note' => $this->context->text(
                $options === [] ? 'movements.history.note.same' : 'movements.history.note',
            ) . ($rises['note'] === null ? '' : ' ' . $rises['note']),
            'action' => null,
        ]);
    }

    /**
     * Le variazioni fuori norma della spesa: in cima con i due importi, in fondo le notizie quiete.
     *
     * @param array<string, mixed> $anomalies
     * @param list<array{amount: int, from: string}> $amounts
     * @return array{lead: ?string, note: ?string}
     */
    private function riseTexts(array $anomalies, array $amounts): array
    {
        if ($anomalies['value'] === null) {
            return [
                'lead' => null,
                'note' => $this->context->text('movements.history.rise.few', [
                    'number' => (string) Series::MIN_ANOMALY_VALUES,
                ]),
            ];
        }

        if ($anomalies['changes'] === []) {
            return ['lead' => null, 'note' => $this->context->text('movements.history.rise.none')];
        }

        $currency = $this->currency();
        $sentences = [];

        foreach ($anomalies['changes'] as $change) {
            $gap = (int) $change['change'];
            $sentences[] = $this->context->text('movements.history.rise.entry', [
                'date' => $this->dateText($amounts[$change['index']]['from']),
                'before' => $this->context->amount((int) $change['previous'], $currency),
                'after' => $this->context->amount((int) $change['current'], $currency),
                'gap' => ($gap > 0 ? '+' : '') . $this->context->amount($gap, $currency),
            ]);
        }

        return ['lead' => implode(' ', $sentences), 'note' => null];
    }

    /**
     * Gli importi che si possono riportare in vigore, ciascuno una volta sola.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{value: string, label: string}>
     */
    private function revertOptions(array $rows, int $current, string $currency): array
    {
        $options = [];
        $seen = [];

        foreach ($rows as $row) {
            $amount = (int) $row['amount_cents'];

            if ($amount === $current || isset($seen[$amount])) {
                continue;
            }

            $seen[$amount] = true;
            $options[] = [
                'value' => (string) (int) $row['id'],
                'label' => $this->context->text('movements.revert.option', [
                    'amount' => $this->context->amount($amount, $currency),
                    'date' => $this->dateText($row['valid_from']),
                ]),
            ];
        }

        return $options;
    }

    /**
     * Il modulo che riporta in vigore un importo passato, con la data da cui vale.
     *
     * @param list<array{value: string, label: string}> $options
     */
    private function revertForm(int $id, int $version, array $options): string
    {
        $fields = $this->revertFields($options);

        return Component::render(Component::FORM, [
            'id' => self::REVERT_FORM,
            'action' => Routes::MOVEMENTS_AMOUNT,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) $version,
            ],
            'summary' => null,
            'fields' => $fields,
            'submit' => $this->context->text('movements.revert.submit'),
            'submitting' => $this->context->text('movements.revert.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,
            'live' => null,
        ]);
    }

    /**
     * I due campi del modulo: la riga dello storico e la data.
     *
     * @param list<array{value: string, label: string}> $options
     */
    private function revertFields(array $options): string
    {
        return Component::fields([
            [Component::FIELD, [
                'id' => self::REVERT_FORM . '-' . self::ENTRY_FIELD,
                'name' => self::ENTRY_FIELD,
                'label' => $this->context->text('movements.revert.entry.label'),
                'type' => 'select',
                'value' => '',
                'hint' => $this->context->text('movements.revert.entry.hint'),
                'error' => null,
                'required' => true,
                'disabled' => false,
                'autocomplete' => null,
                'inputmode' => null,
                'maxlength' => null,
                'options' => array_merge(
                    [['value' => '', 'label' => $this->context->text('movements.field.choose')]],
                    $options,
                ),
            ]],
            [Component::FIELD, [
                'id' => self::REVERT_FORM . '-' . self::FROM_FIELD,
                'name' => self::FROM_FIELD,
                'label' => $this->context->text('movements.revert.from.label'),
                'type' => 'date',
                'value' => CalendarDate::today($this->context->now()),
                'hint' => $this->context->text('movements.revert.from.hint'),
                'error' => null,
                'required' => true,
                'disabled' => false,
                'autocomplete' => null,
                'inputmode' => null,
                'maxlength' => CalendarDate::LENGTH,
                'options' => [],
            ]],
        ], $this->context->text('field.optional'));
    }

    /**
     * La sospensione e la necessità: gesti reversibili, senza conferma.
     *
     * @param array<string, mixed> $movement
     */
    private function stateCard(array $movement, bool $paused, int $id): string
    {
        $version = (string) (int) $movement['version'];
        $needed = (int) $movement['essential'] === Movement::NEEDED_FLAG;
        $incoming = (string) $movement['direction'] === Movement::INCOMING;
        $kind = $incoming ? 'incoming' : 'outgoing';

        $state = $this->stateForm($paused, $id, $version);

        $twin = $incoming && $this->twinOfSalary($movement);
        $necessity = $incoming
            ? ($twin ? $this->salaryAnswerForm($id, $version) : '')
            : $this->necessityForm($needed, $id, $version);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.state.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text(
                'movements.state.lead.' . $kind . '.' . ($paused ? 'paused' : 'active'),
            ),
            'body' => $state . $necessity,
            'note' => match (true) {
                $twin => $this->context->text('movements.salary.answer.note'),
                $incoming => $this->context->text('movements.state.note.incoming'),
                default => $this->context->text($needed ? 'movements.state.note.needed' : 'movements.state.note.optional'),
            },
            'action' => null,
        ]);
    }

    /** Il comando che sospende il movimento o lo rimette in vigore. */
    private function stateForm(bool $paused, int $id, string $version): string
    {
        return Component::render(Component::FORM, [
            'id' => self::STATE_FORM,
            'action' => Routes::MOVEMENTS_STATE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => $version,
                self::STATE_FIELD => $paused ? RecurringStore::ACTIVE : RecurringStore::PAUSED,
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text($paused ? 'movements.resume.submit' : 'movements.suspend.submit'),
            'submitting' => $this->context->text($paused ? 'movements.resume.submitting' : 'movements.suspend.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,

            'live' => [
                'flip' => $this->context->text($paused ? 'movements.suspend.submit' : 'movements.resume.submit'),
                'busy' => $this->context->text($paused ? 'movements.suspend.submitting' : 'movements.resume.submitting'),
                'failure' => $this->context->text('movements.state.failure'),
                'value' => self::STATUS_VALUE,
            ],
        ]);
    }

    /**
     * Se un'entrata somiglia allo stipendio e nessuno ha detto che non lo è.
     *
     * @param array<string, mixed> $movement
     */
    private function twinOfSalary(array $movement): bool
    {
        if ((int) ($movement['distinct_from_salary'] ?? 0) === 1) {
            return false;
        }

        $salary = $this->salaryPlan();

        return Budget::resemblesSalary(
            (string) $movement['name'],
            (int) $movement['amount_cents'],
            (string) $movement['frequency'],
            $salary['income'],
            $salary['payments'],
        );
    }

    /** Il comando che dice che un'entrata non è lo stipendio. */
    private function salaryAnswerForm(int $id, string $version): string
    {
        return Component::render(Component::FORM, [
            'id' => self::SALARY_FORM,
            'action' => Routes::MOVEMENTS_SALARY_ANSWER,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => $version,
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('movements.salary.answer.submit'),
            'submitting' => $this->context->text('movements.salary.answer.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,
            'live' => null,
        ]);
    }

    /** Il comando che dichiara una spesa necessaria o rinunciabile. */
    private function necessityForm(bool $needed, int $id, string $version): string
    {
        return Component::render(Component::FORM, [
            'id' => self::NECESSITY_FORM,
            'action' => Routes::MOVEMENTS_ESSENTIAL,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => $version,
                self::NECESSITY_FIELD => $needed ? Movement::OPTIONAL : Movement::NEEDED,
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text($needed ? 'movements.giveup.submit' : 'movements.needed.submit'),
            'submitting' => $this->context->text($needed ? 'movements.giveup.submitting' : 'movements.needed.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,
            'live' => [
                'flip' => $this->context->text($needed ? 'movements.needed.submit' : 'movements.giveup.submit'),
                'busy' => $this->context->text($needed ? 'movements.needed.submitting' : 'movements.giveup.submitting'),
                'failure' => $this->context->text('movements.necessity.failure'),
                'value' => self::NECESSITY_VALUE,
            ],
        ]);
    }

    /**
     * La cancellazione, in fondo alla pagina: manda il movimento nel cestino, senza conferma.
     *
     * @param array<string, mixed> $movement
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $history
     */
    private function removalCard(array $movement, int $id, array $history): string
    {
        $entries = count($history['rows']);

        $form = Component::render(Component::FORM, [
            'id' => self::DELETE_FORM,
            'action' => Routes::MOVEMENTS_DELETE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) (int) $movement['version'],
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text('movements.delete.submit'),
            'submitting' => $this->context->text('movements.delete.submitting'),
            'secondary' => null,
            'danger' => true,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('movements.delete.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->deleteLead($entries, $history['next'] !== null),
            'body' => $form,
            'note' => $this->context->text('movements.delete.note'),
            'action' => null,
        ]);
    }

    /** La frase che spiega la cancellazione, secondo quante righe di storico sparirebbero. */
    private function deleteLead(int $entries, bool $truncated): string
    {
        if ($truncated) {
            return $this->context->text('movements.delete.lead.uncounted');
        }

        return $this->context->plural('movements.delete.lead', $entries);
    }

    /**
     * Il modulo di un movimento, uguale per inserimento e riscrittura. Il verso decide quali campi ci sono.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $categories
     * @param array{id: string, action: string, submit: string, submitting: string, secondary?: array{label: string, path: string}, hidden: array<string, string>, choices: array<string, mixed>|null, prelude?: string} $form
     */
    private function formFor(array $form, string $direction, array $values, array $errors, array $categories): string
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

            'fields' => ($form['prelude'] ?? '') . Component::fields($this->fieldsFor($id, $direction, $values, $errors, $categories), $this->context->text('field.optional')),
            'submit' => $form['submit'],
            'submitting' => $form['submitting'],
            'secondary' => $form['secondary'] ?? null,
            'danger' => false,

            'guard' => true,
            'live' => null,
            'choices' => $form['choices'],
        ]);
    }

    /**
     * Le tre uscite del salvataggio, con quella ricordata per prima.
     *
     * @param array<string, string> $labels
     * @return array{field: string, options: list<array{value: string, label: string}>}
     */
    private function choicesFor(array $labels): array
    {
        $options = [];

        foreach (AfterSave::ordered($this->afterSave()) as $choice) {
            $options[] = ['value' => $choice, 'label' => $this->context->text($labels[$choice])];
        }

        return ['field' => AfterSave::FIELD, 'options' => $options];
    }

    /** L'uscita dopo il salvataggio scelta l'ultima volta. */
    private function afterSave(): string
    {
        return $this->afterSave ??= $this->users()->afterSaveOf($this->identity());
    }

    /** L'uscita scelta dall'invio, ricordata per la prossima volta. */
    private function afterIn(int $identity): string
    {
        $written = $this->context->form(AfterSave::FIELD);

        if ($written === null) {
            return $this->afterSave();
        }

        $chosen = AfterSave::normalise($written);

        if ($this->afterSave() !== $chosen) {
            $this->users()->chooseAfterSave($identity, $chosen);
            $this->afterSave = $chosen;
        }

        return $chosen;
    }

    /**
     * Il movimento da copiare nel modulo, oppure null. Si legge come una scheda, quindi solo nel proprio spazio.
     *
     * @return array<string, mixed>|null
     */
    private function copiedIn(): ?array
    {
        $written = $this->context->query(Routes::COPY);

        return $written === null ? null : $this->found($this->identifierIn($written));
    }

    /**
     * I campi del modulo, con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $categories
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fieldsFor(
        string $form,
        string $direction,
        array $values,
        array $errors,
        array $categories,
    ): array {
        $kind = $direction === Movement::INCOMING ? 'incoming' : 'outgoing';

        $field = $this->fieldMaker($form, $kind, $values, $errors);

        $withExtra = static function (array $entry, array $extra): array {
            [$name, $data] = $entry;

            return [$name, $extra + $data];
        };

        $chooseOne = fn (array $options): array => array_merge(
            [['value' => '', 'label' => $this->context->text('movements.field.choose')]],
            $options,
        );

        $fields = array_merge(
            $this->basicFields($field, $withExtra, $chooseOne, $form !== self::CREATE_FORM),
            $this->scheduleFields($field, $withExtra, $chooseOne),
        );

        if ($direction !== Movement::INCOMING) {
            $fields = array_merge($fields, $this->spendingFields($field, $withExtra, $chooseOne, $categories, $values));
        }

        /* La nota è l'unico campo libero e lungo: chiude il modulo. */
        return array_merge(
            $fields,
            $this->placeFields($field, $withExtra, $values),
            $this->labelFields($field, $withExtra),
            [$withExtra($field(self::NOTES_FIELD, 'textarea'), [
                'maxlength' => self::NOTES_MAX,
                'required' => false,
            ])],
        );
    }

    /**
     * La funzione che compone un campo con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function fieldMaker(string $form, string $kind, array $values, array $errors): Closure
    {
        $renamed = [self::NAME_FIELD, self::AMOUNT_FIELD];

        return function (string $name, string $type) use ($form, $kind, $renamed, $values, $errors): array {
            $error = $errors[$name] ?? null;
            $key = 'movements.field.' . $name . (in_array($name, $renamed, true) ? '.' . $kind : '');

            return [Component::FIELD, [
                'id' => $form . '-' . $name,
                'name' => $name,
                'label' => $this->context->text($key . '.label'),
                'type' => $type,
                'value' => $values[$name] ?? '',
                'hint' => $this->context->text($key . '.hint'),
                'error' => $error === null ? null : $this->context->text($error),
                'required' => true,
                'disabled' => false,
                'autocomplete' => null,
                'inputmode' => null,
                'maxlength' => null,
                'options' => [],
            ]];
        };
    }

    /**
     * Nome, importo, la data da cui vale l'importo cambiato e periodicità.
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function basicFields(Closure $field, Closure $withExtra, Closure $chooseOne, bool $changing): array
    {
        $dated = $changing ? [$withExtra($field(self::FROM_FIELD, 'date'), ['maxlength' => CalendarDate::LENGTH])] : [];

        return [
            $withExtra($field(self::NAME_FIELD, 'text'), ['maxlength' => self::NAME_MAX]),
            $withExtra($field(self::AMOUNT_FIELD, 'text'), [
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),
            ...$dated,
            $withExtra($field(self::FREQUENCY_FIELD, 'select'), [
                'options' => $chooseOne(array_map(
                    fn (string $choice): array => [
                        'value' => $choice,
                        'label' => $this->context->text('movements.frequency.' . $choice),
                    ],
                    Frequency::CHOICES,
                )),
            ]),
            $this->context->glossary('frequency'),
        ];
    }

    /**
     * Il giorno e il mese dell'addebito, facoltativi.
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function scheduleFields(Closure $field, Closure $withExtra, Closure $chooseOne): array
    {
        return [
            $withExtra($field(self::DAY_FIELD, 'text'), [
                'maxlength' => self::DAY_DIGITS,
                'inputmode' => 'numeric',

                'required' => false,
            ]),
            $withExtra($field(self::MONTH_FIELD, 'select'), [
                'required' => false,

                'when' => ['field' => self::FREQUENCY_FIELD, 'values' => array_values(array_filter(
                    Frequency::CHOICES,
                    static fn (string $frequency): bool => Frequency::needsMonth($frequency),
                ))],
                'options' => $chooseOne(array_map(
                    fn (int $month): array => [
                        'value' => (string) $month,
                        'label' => $this->context->text('month.' . $month),
                    ],
                    range(Frequency::FIRST_MONTH, Frequency::LAST_MONTH),
                )),
            ]),
        ];
    }

    /**
     * La riga che dice in quale parte della regola finisce l'uscita, con le frasi dei quattro casi per lo script.
     *
     * @param array<string, string> $values
     * @return array{category: string, savings: list<string>, texts: array{savings: string, needed: string, optional: string, unset: string}, text: string}
     */
    private function bucketLine(array $values): array
    {
        $savings = [];

        foreach ((new Categories($this->context->database()))->listed() as $category) {
            if ($category['bucket'] === Budget::SAVINGS) {
                $savings[] = (string) $category['code'];
            }
        }

        $texts = [
            'savings' => $this->context->text('movements.bucket.savings'),
            Movement::NEEDED => $this->context->text('movements.bucket.needs'),
            Movement::OPTIONAL => $this->context->text('movements.bucket.wants'),
            'unset' => $this->context->text('movements.bucket.unset'),
        ];
        $chosen = $values[self::NECESSITY_FIELD] ?? '';

        return [
            'category' => self::CATEGORY_FIELD,
            'savings' => $savings,
            'texts' => $texts,
            'text' => match (true) {
                in_array($values[self::CATEGORY_FIELD] ?? '', $savings, true) => $texts['savings'],
                isset($texts[$chosen]) && $chosen !== 'savings' && $chosen !== 'unset' => $texts[$chosen],
                default => $texts['unset'],
            },
        ];
    }

    /**
     * Categoria e necessità, solo per le uscite.
     *
     * @param array<string, string> $categories
     * @param array<string, string> $values
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function spendingFields(Closure $field, Closure $withExtra, Closure $chooseOne, array $categories, array $values): array
    {
        $fields = [];
        $fields[] = $withExtra($field(self::CATEGORY_FIELD, 'select'), [
            'options' => $chooseOne(array_map(
                static fn (string $code, string $label): array => ['value' => $code, 'label' => $label],
                array_keys($categories),
                array_values($categories),
            )),
        ]);
        $fields[] = $withExtra($field(self::NECESSITY_FIELD, 'select'), [
            'bucket' => $this->bucketLine($values),
            'options' => $chooseOne(array_map(
                fn (string $choice): array => [
                    'value' => $choice,
                    'label' => $this->context->text('movements.necessity.' . $choice),
                ],
                Movement::NECESSITIES,
            )),
        ]);
        $fields[] = $this->context->glossary('essential');

        return $fields;
    }

    /**
     * Il conto e le due date.
     *
     * @param array<string, string> $values
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function placeFields(Closure $field, Closure $withExtra, array $values): array
    {
        $fields = [];
        $fields[] = $withExtra($field(self::ACCOUNT_FIELD, 'select'), [
            'required' => false,
            'options' => array_merge(
                [['value' => '', 'label' => $this->context->text('movements.account.none')]],
                array_map(
                    static fn (array $account): array => [
                        'value' => (string) $account['id'],
                        'label' => $account['name'],
                    ],
                    $this->accountChoices($values[self::ACCOUNT_FIELD] ?? ''),
                ),
            ),
        ]);
        $fields[] = $withExtra($field(self::START_FIELD, 'date'), [
            'maxlength' => CalendarDate::LENGTH,
            'required' => false,
        ]);
        $fields[] = $withExtra($field(self::END_FIELD, 'date'), [
            'maxlength' => CalendarDate::LENGTH,
            'required' => false,
        ]);

        return $fields;
    }

    /**
     * Le etichette, con le parole già usate proposte dal browser.
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function labelFields(Closure $field, Closure $withExtra): array
    {
        $fields = [];

        $suggested = $this->labels()->all();

        if (count($suggested) > \Wf\Data\Page::MAX_SIZE) {
            $ranked = $suggested;

            usort($ranked, static fn (array $first, array $second): int => [
                $second['movements'],
                $first['slug'],
            ] <=> [
                $first['movements'],
                $second['slug'],
            ]);

            $kept = array_flip(array_column(array_slice($ranked, 0, \Wf\Data\Page::MAX_SIZE), 'slug'));
            $suggested = array_values(array_filter(
                $suggested,
                static fn (array $label): bool => isset($kept[$label['slug']]),
            ));
        }

        $fields[] = $withExtra($field(self::LABELS_FIELD, 'text'), [
            'maxlength' => Label::fieldMax(),
            'required' => false,
            'options' => array_map(
                static fn (array $label): array => ['value' => $label['name'], 'label' => $label['name']],
                $suggested,
            ),
        ]);
        $fields[] = $this->context->glossary('label');

        return $fields;
    }

    /**
     * I conti associabili: quelli aperti più quello già nominato, anche se archiviato.
     *
     * @return list<array{id: int, name: string, currency: string}>
     */
    private function accountChoices(string $current): array
    {
        $accounts = new AccountStore($this->context->database(), $this->membership());
        $choices = $accounts->choices();

        if ($current === '' || preg_match(Repository::IDENTIFIER_SHAPE, $current) !== 1) {
            return $choices;
        }

        foreach ($choices as $choice) {
            if ($choice['id'] === (int) $current) {
                return $choices;
            }
        }

        $archived = $accounts->find((int) $current);

        if ($archived === null) {
            return $choices;
        }

        $choices[] = [
            'id' => (int) $archived['id'],
            'name' => (string) $archived['name'],
            'currency' => (string) $archived['currency'],
        ];

        return $choices;
    }

    /**
     * I quattro modi di guardare l'elenco: uscite o entrate, in vigore o sospese.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @return list<array{label: string, path: string, current: bool}>
     */
    private function filters(array $view): array
    {
        $entries = [];

        foreach ([false, true] as $wanted) {
            $kind = $wanted ? 'incoming' : 'outgoing';

            foreach ([false, true] as $suspended) {
                $entries[] = [
                    'label' => $this->context->text(
                        'movements.filter.' . $kind . '.' . ($suspended ? 'paused' : 'active'),
                    ),
                    'path' => $this->listPath(['incoming' => $wanted, 'paused' => $suspended] + $view, null),
                    'current' => $wanted === $view['incoming'] && $suspended === $view['paused'],
                ];
            }
        }

        return $entries;
    }

    /** I filtri in vigore, che si tolgono uno per volta. L'unico filtro è l'etichetta. */
    private function appliedFilters(array $view): string
    {
        $items = [];

        if ($view['label'] !== null) {
            $name = $view['label'];

            foreach ($this->labels()->all() as $label) {
                if ($label['slug'] === $view['label']) {
                    $name = $label['name'];
                }
            }

            $items[] = [
                'label' => $this->context->text('movements.applied.label', ['name' => $name]),
                'path' => $this->listPath(['label' => null] + $view, null),
            ];
        }

        return Component::render(Component::APPLIED_FILTERS, [
            'name' => $this->context->text('applied.name'),
            'id' => 'movements-applied',
            'items' => $items,
            'remove' => $this->context->text('applied.remove'),
            'clear' => [
                'label' => $this->context->text('applied.clear'),
                'path' => $this->listPath(['label' => null] + $view, null),
            ],
        ]);
    }

    /**
     * La vista dell'elenco letta da una stringa di ricerca.
     *
     * @param Closure(string): ?string $query
     * @return array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>}
     */
    private function viewFrom(Closure $query): array
    {
        $written = $query(Routes::LABEL);
        $label = $written === null ? null : Label::key($written);

        return $this->shape($query)->read() + [
            'incoming' => $query(Routes::DIRECTION) === Routes::DIRECTION_INCOMING,
            'paused' => $query(Routes::FILTER) === Routes::FILTER_PAUSED,
            'label' => $label === '' ? null : $label,
        ];
    }

    /** Le viste salvate di questo elenco. */
    private function savedViews(): SavedViewForms
    {
        return new SavedViewForms(
            $this->context,
            SavedView::SCREEN_MOVEMENTS,
            Routes::MOVEMENTS,
            fn (Closure $query): string => $this->listPath($this->viewFrom($query), null),
        );
    }

    /**
     * I filtri per etichetta, più quello che toglie il filtro. Senza etichette la fila non c'è.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @return list<array{label: string, path: string, current: bool}>
     */
    private function labelFilters(array $view): array
    {
        $entries = [];
        $labels = $this->labels()->all();

        $room = \Wf\Data\Page::MAX_SIZE - 1;

        if (count($labels) > $room) {
            $current = $view['label'];
            $ranked = $labels;

            usort($ranked, static fn (array $first, array $second): int => [
                $second['slug'] === $current,
                $second['movements'],
                $first['slug'],
            ] <=> [
                $first['slug'] === $current,
                $first['movements'],
                $second['slug'],
            ]);

            $kept = array_flip(array_column(array_slice($ranked, 0, $room), 'slug'));
            $labels = array_values(array_filter(
                $labels,
                static fn (array $label): bool => isset($kept[$label['slug']]),
            ));
        }

        foreach ($labels as $label) {
            $entries[] = [
                'label' => $label['name'],
                'path' => $this->listPath(['label' => $label['slug']] + $view, null),
                'current' => $label['slug'] === $view['label'],
            ];
        }

        if ($entries !== [] && $view['label'] !== null) {
            $entries[] = [
                'label' => $this->context->text('movements.labels.all'),
                'path' => $this->listPath(['label' => null] + $view, null),
                'current' => false,
            ];
        }

        return $entries;
    }

    /** La forma della vista di questo elenco: ordinamenti, ordine di partenza e colonne. */
    private function shape(?Closure $query = null): ListView
    {
        return new ListView(
            $query ?? $this->context->query(...),
            $this->context->text(...),
            [
                'sortKeys' => self::SORT_KEYS,
                'defaultSort' => self::DEFAULT_SORT,
                'hideable' => self::HIDEABLE,
                'defaultColumns' => self::DEFAULT_COLUMNS,
                'columnLabels' => self::COLUMN_LABELS,
            ],
            RecurringStore::serves(...),
        );
    }

    /**
     * La vista di partenza di una metà dell'elenco, per i collegamenti da fuori.
     *
     * @return array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>}
     */
    private function plainView(string $direction, string $status): array
    {
        return [
            'incoming' => $direction === Movement::INCOMING,
            'paused' => $status === RecurringStore::PAUSED,
            'label' => null,
            'sort' => self::DEFAULT_SORT,
            'rows' => null,
            'columns' => null,
        ];
    }

    /**
     * Le colonne visibili su cui l'elenco si ordina, con il verso di partenza.
     *
     * @param list<string> $shown
     * @return array<string, array{label: string, descendingFirst: bool}>
     */
    private function sortable(array $shown): array
    {
        $sortable = [
            Routes::SORT_AMOUNT => ['label' => $this->context->text('movements.column.amount'), 'descendingFirst' => true],
        ];

        if (in_array(Routes::COLUMN_SHARE, $shown, true)) {
            $sortable[Routes::SORT_SHARE] = [
                'label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_SHARE]),
                'descendingFirst' => true,
            ];
        }

        return $sortable;
    }

    /**
     * L'indirizzo della prima pagina di una vista.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function pathOf(array $view): string
    {
        return $this->listPath($view, null);
    }

    /**
     * L'indirizzo di una vista: filtri, forma e segnalibro, senza i valori di partenza.
     *
     * @param array{incoming: bool, paused: bool, label: ?string, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function listPath(array $view, ?string $cursor): string
    {
        $query = [];

        if ($view['incoming']) {
            $query[Routes::DIRECTION] = Routes::DIRECTION_INCOMING;
        }

        if ($view['paused']) {
            $query[Routes::FILTER] = Routes::FILTER_PAUSED;
        }

        if ($view['label'] !== null) {
            $query[Routes::LABEL] = $view['label'];
        }

        $query += $this->shape()->query($view);

        if ($cursor !== null) {
            $query[Routes::CURSOR] = $cursor;
        }

        return $query === [] ? Routes::MOVEMENTS : Routes::MOVEMENTS . '?' . http_build_query($query);
    }

    /** L'indirizzo della scheda di un movimento, dalla tabella delle rotte. */
    private function movementPath(int $id, ?array $view = null): string
    {
        $path = Routes::MOVEMENTS . '/' . $id;

        if ($view === null) {
            return $path;
        }

        $query = SavedView::queryOf($this->pathOf($view));

        return $query === '' ? $path : $path . '?' . $query;
    }

    /** L'indirizzo del modulo di inserimento già compilato con un movimento. */
    private function copyPath(int $id): string
    {
        return Routes::MOVEMENTS . '?' . http_build_query([Routes::COPY => (string) $id]) . '#' . self::CREATE_FORM;
    }

    /** Il ritorno al modulo di inserimento vuoto, per cominciarne subito un altro. */
    private function backToForm(string $direction, string $outcome): Response
    {
        $path = $this->listPath($this->plainView($direction, RecurringStore::ACTIVE), null);
        $separator = str_contains($path, '?') ? '&' : '?';

        return Response::redirect(Response::STATUS_SEE_OTHER, $path . $separator . Routes::OUTCOME . '=' . $outcome . '#' . self::CREATE_FORM);
    }

    /** Il ritorno all'elenco del verso di cui parlava l'invio, con l'esito. */
    private function backToList(string $direction, string $outcome, ?string $item = null): Response
    {
        $path = $this->listPath($this->plainView($direction, RecurringStore::ACTIVE), null);
        $separator = str_contains($path, '?') ? '&' : '?';

        $undo = $item === null ? '' : '&' . Routes::UNDO . '=' . rawurlencode($item);

        return Response::redirect(Response::STATUS_SEE_OTHER, $path . $separator . Routes::OUTCOME . '=' . $outcome . $undo);
    }

    /** Il ritorno alla scheda di un movimento dopo un invio. */
    private function backToMovement(int $id, string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, $this->movementPath($id) . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il messaggio con l'esito di un invio, con il tono dell'esito. */
    private function noticeFor(?string $outcome, ?string $item = null): ?string
    {
        $notice = match ($outcome) {
            Routes::CREATED => [Component::TONE_SUCCESS, 'notice.done', 'movements.created'],
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'movements.saved'],
            Routes::SUSPENDED => [Component::TONE_SUCCESS, 'notice.done', 'movements.suspended'],
            Routes::RESUMED => [Component::TONE_SUCCESS, 'notice.done', 'movements.resumed'],
            Routes::NEEDED => [Component::TONE_SUCCESS, 'notice.done', 'movements.marked'],
            Routes::GIVEUP => [Component::TONE_SUCCESS, 'notice.done', 'movements.unmarked'],
            Routes::SALARY_ANSWERED => [Component::TONE_SUCCESS, 'notice.done', 'movements.salary.answered'],
            Routes::REVERTED => [Component::TONE_SUCCESS, 'notice.done', 'movements.reverted'],
            Routes::DELETED => [Component::TONE_SUCCESS, 'notice.done', 'movements.deleted'],
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'movements.restored'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'movements.full'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'movements.revert.invalid'],
            Routes::ELSEWHERE => [Component::TONE_WARNING, 'notice.attention', 'movements.elsewhere'],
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
     * L'annullamento immediato da offrire nel messaggio, oppure null. Lo decide l'istante della cancellazione.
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
            TrashStore::RECURRING,
            $item,
            $trash->deletedAt(TrashStore::RECURRING, $item),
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
            'danger',
            'notice.failed',
            $this->context->text('movements.invalid'),
        );
    }

    /**
     * L'avviso sul limite, solo vicino o oltre il limite.
     *
     * @param array<string, mixed> $quota
     */
    private function limitNotice(array $quota): ?string
    {
        if ($quota['full']) {
            return $this->toast(
                null,
                Component::TONE_DANGER,
                'notice.failed',
                $this->limitText('movements.limit.reached', $quota),
            );
        }

        if (!$quota['near']) {
            return null;
        }

        return $this->toast(
            null,
            'warning',
            'notice.attention',
            $this->limitText('movements.limit.near', $quota),
        );
    }

    /**
     * Il movimento da scrivere, ridotto a quello su cui si misura la somiglianza.
     *
     * @param array<string, string> $submitted
     * @return array{name: string, amount: int, account: ?int, frequency: string, direction: string}
     */
    private function comparableOf(array $submitted, string $direction): array
    {
        return [
            'name' => $submitted[self::NAME_FIELD],
            'amount' => (int) $this->amountIn($submitted),
            'account' => $this->accountIn($submitted),
            'frequency' => $submitted[self::FREQUENCY_FIELD],
            'direction' => $direction,
        ];
    }

    /** Il movimento simile che l'invio dice di aver già visto, oppure null. */
    private function twinIn(): ?int
    {
        $written = $this->context->form(self::TWIN_FIELD);

        return $written === null || preg_match(Repository::IDENTIFIER_SHAPE, $written) !== 1
            ? null
            : (int) $written;
    }

    /**
     * L'avviso con il movimento simile e il collegamento per aprirlo.
     *
     * @param array{id: int, name: string, score: int} $twin
     */
    private function twinNotice(array $twin): string
    {
        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => 'warning',
            'title' => $this->context->text('notice.attention'),
            'text' => $this->context->text('movements.twin.text', ['name' => $twin['name']]),
            'dismissible' => true,
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => [
                'label' => $this->context->text('movements.twin.open'),
                'path' => $this->movementPath($twin['id']),
            ],
        ]);
    }

    /**
     * Quando cade l'addebito. Un giorno non indicato si dice tale.
     *
     * @param array<string, mixed> $row
     */
    private function whenText(array $row): string
    {
        if ($row['charge_day'] === null) {
            return $this->context->text('movements.when.unset');
        }

        $day = (string) (int) $row['charge_day'];

        if ($row['charge_month'] === null) {
            return $this->context->text('movements.when.day', ['day' => $day]);
        }

        return $this->context->text('movements.when.dayMonth', [
            'day' => $day,
            'month' => $this->context->text('month.' . (int) $row['charge_month']),
        ]);
    }

    /** Una data leggibile, oppure la frase che dice che non c'è. */
    private function dateText(mixed $value): string
    {
        $written = is_string($value) ? Formatter::date($value) : null;

        return $written ?? $this->context->text('movements.date.unset');
    }

    /**
     * Il nome di una categoria, oppure la frase che dice che non è più in uso.
     *
     * @param array<string, string> $categories
     */
    private function categoryName(array $categories, string $code): string
    {
        return $categories[$code] ?? $this->context->text('movements.category.retired');
    }

    /**
     * Le categorie in vigore, lette una volta per richiesta.
     *
     * @return array<string, string>
     */
    private function categories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }

        $names = [];

        foreach ((new Categories($this->context->database()))->listed() as $category) {
            $names[$category['code']] = $category['label'];
        }

        return $this->categories = $names;
    }

    /**
     * I valori di partenza del modulo. La data è oggi; periodicità e necessità le sceglie la persona.
     *
     * @return array<string, string>
     */
    private function blank(): array
    {
        return [
            self::NAME_FIELD => '',
            self::AMOUNT_FIELD => Money::write(0),
            self::FROM_FIELD => CalendarDate::today($this->context->now()),
            self::FREQUENCY_FIELD => '',
            self::DAY_FIELD => '',
            self::MONTH_FIELD => '',
            self::CATEGORY_FIELD => '',
            self::NECESSITY_FIELD => '',
            self::ACCOUNT_FIELD => '',
            self::START_FIELD => '',
            self::END_FIELD => '',
            self::NOTES_FIELD => '',
            self::LABELS_FIELD => '',
        ];
    }

    /**
     * I valori di un movimento come li mostra il modulo. La data è quella da cui varrà l'importo nuovo.
     *
     * @param array<string, mixed> $movement
     * @return array<string, string>
     */
    private function valuesOf(array $movement): array
    {
        return [
            self::NAME_FIELD => (string) $movement['name'],
            self::AMOUNT_FIELD => Money::write((int) $movement['amount_cents']),
            self::FROM_FIELD => CalendarDate::today($this->context->now()),
            self::FREQUENCY_FIELD => (string) $movement['frequency'],
            self::DAY_FIELD => $movement['charge_day'] === null ? '' : (string) (int) $movement['charge_day'],
            self::MONTH_FIELD => $movement['charge_month'] === null ? '' : (string) (int) $movement['charge_month'],
            self::CATEGORY_FIELD => (string) $movement['category_code'],
            self::NECESSITY_FIELD => Movement::choiceOf((int) $movement['essential']),
            self::ACCOUNT_FIELD => $movement['account_id'] === null ? '' : (string) (int) $movement['account_id'],
            self::START_FIELD => $movement['starts_on'] === null ? '' : (string) $movement['starts_on'],
            self::END_FIELD => $movement['ends_on'] === null ? '' : (string) $movement['ends_on'],
            self::NOTES_FIELD => $this->noteIn($movement) ?? '',
            self::LABELS_FIELD => Label::write($this->labels()->of((int) $movement['id'])),
        ];
    }

    /**
     * La nota in chiaro, oppure null se manca o non si apre.
     *
     * @param array<string, mixed> $movement
     */
    private function noteIn(array $movement): ?string
    {
        $sealed = $movement['notes'] ?? null;

        if (!is_string($sealed) || $sealed === '') {
            return null;
        }

        return $this->context->encryption()->reveal($sealed, Encryption::NOTES);
    }

    /**
     * La nota inviata, cifrata, oppure null se il campo è vuoto.
     *
     * @param array<string, string> $submitted
     */
    private function sealedNoteIn(array $submitted): ?string
    {
        $written = $submitted[self::NOTES_FIELD] ?? '';

        return $written === ''
            ? null
            : $this->context->encryption()->protect($written, Encryption::NOTES);
    }

    /**
     * I valori inviati, senza spazi ai bordi.
     *
     * @return array<string, string>
     */
    private function submitted(): array
    {
        $values = [];

        foreach (array_keys($this->blank()) as $name) {
            $written = $this->context->form($name) ?? '';
            $values[$name] = trim($name === self::NOTES_FIELD ? SafeText::lines($written) : $written);
        }

        return $values;
    }

    /**
     * Gli errori dei valori inviati, campo per campo, tutti insieme.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function errorsIn(array $submitted, string $direction): array
    {
        $errors = [];
        $name = $submitted[self::NAME_FIELD];

        if ($name === '' || !SafeText::isClean($name) || SafeText::length($name) > self::NAME_MAX) {
            $errors[self::NAME_FIELD] = 'movements.field.name.error';
        }

        if ($this->labelsLost($submitted[self::LABELS_FIELD])) {
            $errors[self::LABELS_FIELD] = 'movements.field.labels.error';
        }

        if ($this->amountIn($submitted) === null) {
            $errors[self::AMOUNT_FIELD] = 'movements.field.amount.error';
        }

        if (!CalendarDate::valid($submitted[self::FROM_FIELD])) {
            $errors[self::FROM_FIELD] = 'movements.field.from.error';
        }

        return $errors
            + $this->scheduleErrorsIn($submitted)
            + $this->spendingErrorsIn($submitted, $direction)
            + $this->periodErrorsIn($submitted);
    }

    /**
     * Gli errori di periodicità, giorno e mese dell'addebito.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function scheduleErrorsIn(array $submitted): array
    {
        $errors = [];
        $frequency = $submitted[self::FREQUENCY_FIELD];

        if (!Frequency::known($frequency)) {
            $errors[self::FREQUENCY_FIELD] = 'movements.field.frequency.error';
        }

        if (!$this->dayIsReadable($submitted)) {
            $errors[self::DAY_FIELD] = 'movements.field.day.error';
        }

        if (!$this->monthIsReadable($submitted)) {
            $errors[self::MONTH_FIELD] = Frequency::needsMonth($frequency)
                ? 'movements.field.month.error'
                : 'movements.field.month.only';
        }

        return $errors;
    }

    /**
     * Gli errori delle domande che valgono solo per le uscite.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function spendingErrorsIn(array $submitted, string $direction): array
    {
        $errors = [];

        if ($direction !== Movement::INCOMING) {
            if (!isset($this->categories()[$submitted[self::CATEGORY_FIELD]])) {
                $errors[self::CATEGORY_FIELD] = 'movements.field.category.error';
            }

            if (Movement::flagOf($submitted[self::NECESSITY_FIELD]) === null) {
                $errors[self::NECESSITY_FIELD] = 'movements.field.necessity.error';
            }
        }

        return $errors;
    }

    /**
     * Gli errori del conto, delle date, del loro ordine e della nota.
     *
     * @param array<string, string> $submitted
     * @return array<string, string>
     */
    private function periodErrorsIn(array $submitted): array
    {
        $errors = [];

        if (!$this->accountIsReadable($submitted)) {
            $errors[self::ACCOUNT_FIELD] = 'movements.field.account.error';
        }

        $start = $submitted[self::START_FIELD];
        $end = $submitted[self::END_FIELD];

        if ($start !== '' && !CalendarDate::valid($start)) {
            $errors[self::START_FIELD] = 'movements.field.start.error';
        }

        if ($end !== '' && !CalendarDate::valid($end)) {
            $errors[self::END_FIELD] = 'movements.field.end.error';
        }

        if (
            !isset($errors[self::START_FIELD], $errors[self::END_FIELD])
            && $start !== '' && $end !== '' && !CalendarDate::notAfter($start, $end)
        ) {
            $errors[self::END_FIELD] = 'movements.field.end.order';
        }

        $notes = $submitted[self::NOTES_FIELD];

        if (
            $notes !== ''
            && (!SafeText::isCleanBlock($notes) || SafeText::length($notes) > self::NOTES_MAX)
        ) {
            $errors[self::NOTES_FIELD] = 'movements.field.notes.error';
        }

        return $errors;
    }

    /** Il verso dell'elenco letto dall'indirizzo; un valore sconosciuto vale come uscite. */
    private function viewedDirection(): string
    {
        return $this->context->query(Routes::DIRECTION) === Routes::DIRECTION_INCOMING
            ? Movement::INCOMING
            : Movement::OUTGOING;
    }

    /**
     * Il verso dichiarato dall'inserimento: un valore sconosciuto si rifiuta.
     *
     * @throws ValidationError se il verso non è fra i due previsti
     */
    private function submittedDirection(): string
    {
        $direction = $this->context->form(self::DIRECTION_FIELD) ?? '';

        if (!in_array($direction, Movement::DIRECTIONS, true)) {
            throw new ValidationError(
                [self::DIRECTION_FIELD],
                'Verso non previsto per un movimento ricorrente.',
            );
        }

        return $direction;
    }

    /**
     * La categoria da scrivere: quella scelta per un'uscita, quella predefinita per un'entrata.
     *
     * @param array<string, string> $submitted
     */
    private function categoryIn(array $submitted, string $direction): string
    {
        return $direction === Movement::INCOMING
            ? Categories::DEFAULT_CODE
            : $submitted[self::CATEGORY_FIELD];
    }

    /**
     * La necessità da scrivere: quella scelta per un'uscita, un valore neutro per un'entrata.
     *
     * @param array<string, string> $submitted
     */
    private function necessityIn(array $submitted, string $direction): int
    {
        return $direction === Movement::INCOMING
            ? Movement::OPTIONAL_FLAG
            : (int) Movement::flagOf($submitted[self::NECESSITY_FIELD]);
    }

    /**
     * L'importo in centesimi, oppure null. Un negativo si rifiuta.
     *
     * @param array<string, string> $submitted
     */
    private function amountIn(array $submitted): ?int
    {
        $cents = Money::parse($submitted[self::AMOUNT_FIELD]);

        if ($cents === null || $cents <= 0 || $cents > self::AMOUNT_MAX_CENTS) {
            return null;
        }

        return $cents;
    }

    /**
     * Il giorno di addebito, oppure null.
     *
     * @param array<string, string> $submitted
     */
    private function dayIn(array $submitted): ?int
    {
        $written = $submitted[self::DAY_FIELD];

        return $written === '' ? null : (int) $written;
    }

    /**
     * Il mese di addebito, oppure null se manca o la periodicità non lo prevede.
     *
     * @param array<string, string> $submitted
     */
    private function monthIn(array $submitted): ?int
    {
        $written = $submitted[self::MONTH_FIELD];

        if ($written === '' || !Frequency::needsMonth($submitted[self::FREQUENCY_FIELD])) {
            return null;
        }

        return (int) $written;
    }

    /**
     * Il conto associato, oppure null. L'appartenenza la verifica il deposito nella scrittura.
     *
     * @param array<string, string> $submitted
     */
    private function accountIn(array $submitted): ?int
    {
        $written = $submitted[self::ACCOUNT_FIELD];

        return $written === '' ? null : (int) $written;
    }

    /** Una data facoltativa nella forma della colonna, oppure null. */
    private function optionalDateIn(string $written): ?string
    {
        return $written === '' ? null : $written;
    }

    /**
     * Se il giorno inviato è assente o valido.
     *
     * @param array<string, string> $submitted
     */
    private function dayIsReadable(array $submitted): bool
    {
        $written = $submitted[self::DAY_FIELD];

        if ($written === '') {
            return true;
        }

        return preg_match('/^[0-9]{1,' . self::DAY_DIGITS . '}$/', $written) === 1
            && Frequency::validDay((int) $written);
    }

    /**
     * Se il mese inviato è assente o valido per la periodicità.
     *
     * @param array<string, string> $submitted
     */
    private function monthIsReadable(array $submitted): bool
    {
        $written = $submitted[self::MONTH_FIELD];

        if ($written === '') {
            return true;
        }

        if (!Frequency::needsMonth($submitted[self::FREQUENCY_FIELD])) {
            return false;
        }

        return preg_match('/^[0-9]{1,' . self::DAY_DIGITS . '}$/', $written) === 1
            && Frequency::validMonth((int) $written);
    }

    /**
     * Se il conto inviato è assente o di forma plausibile.
     *
     * @param array<string, string> $submitted
     */
    private function accountIsReadable(array $submitted): bool
    {
        $written = $submitted[self::ACCOUNT_FIELD];

        return $written === '' || preg_match(Repository::IDENTIFIER_SHAPE, $written) === 1;
    }

    /** L'identificativo di una riga arrivato dal client: un valore non valido vale come riga inesistente. */
    private function identifierIn(?string $value): int
    {
        if ($value === null || preg_match(Repository::IDENTIFIER_SHAPE, $value) !== 1) {
            throw new NotFoundError('Identificativo di movimento non utilizzabile.');
        }

        return (int) $value;
    }

    /**
     * Il movimento nominato dall'invio, oppure il rifiuto.
     *
     * @return array<string, mixed>
     */
    private function found(int $id): array
    {
        $movement = $this->store()->find($id);

        if ($movement === null) {
            throw new NotFoundError('Movimento inesistente o di un altro proprietario.');
        }

        return $movement;
    }

    /** L'identificativo dell'operazione dell'invio. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /** L'identificativo per il prossimo invio: dopo un rifiuto resta quello già inviato. */
    private function formKey(): string
    {
        return $this->context->operationKey() ?? Idempotency::newKey();
    }

    /** La valuta degli importi. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** Se il campo delle etichette ha pezzi che non diventano etichette. I pezzi vuoti non contano. */
    private function labelsLost(string $written): bool
    {
        foreach (explode(Label::SEPARATOR, $written) as $piece) {
            if (Label::tidy($piece) !== '' && !Label::valid($piece)) {
                return true;
            }
        }

        return count(Label::parse($written)) < $this->labelsWritten($written);
    }

    /** Quante etichette dichiara il campo, anche oltre il tetto. */
    private function labelsWritten(string $written): int
    {
        $keys = [];

        foreach (explode(Label::SEPARATOR, $written) as $piece) {
            $key = Label::key($piece);

            if ($key !== '' && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return count($keys);
    }

    /** Il deposito delle etichette, nello stesso spazio dei movimenti. */
    private function labels(): Labels
    {
        return new Labels($this->context->database(), $this->membership());
    }

    /** Il deposito dei movimenti. */
    private function store(): RecurringStore
    {
        return new RecurringStore($this->context->database(), $this->membership());
    }

    /** La riga della persona, con l'uscita ricordata dopo il salvataggio. */
    private function users(): Users
    {
        return new Users($this->context->database());
    }

    /** Il ricordo delle operazioni già eseguite. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** Chi sta guardando, controllato anche se la rotta lo pretende già. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata dei movimenti raggiunta senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può cambiare quello che vede. Decide solo che cosa disegnare: la difesa sta nei dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::RECURRING_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata dei movimenti raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
