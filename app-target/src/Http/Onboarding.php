<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\Categories;
use Wf\Data\EventLog;
use Wf\Data\Goals as GoalStore;
use Wf\Data\Onboarding as SampleStore;
use Wf\Data\Operations;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Settings as SettingsStore;
use Wf\Domain\CalendarDate;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Domain\SafeText;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\View\Component;

/**
 * L'avvio guidato: reddito, un conto e una spesa, più i dati di esempio.
 *
 * Ogni passo si può saltare e si legge dai dati. Gli esempi sono segnati e restano fuori da ogni sintesi.
 */
final class Onboarding
{
    /** I tre passi, nell'ordine della pagina, con il nome nell'indirizzo. */
    public const STEP_INCOME = OnboardingStep::Income->value;
    public const STEP_ACCOUNT = OnboardingStep::Account->value;
    public const STEP_EXPENSE = OnboardingStep::Expense->value;
    public const STEP_NAMES = [self::STEP_INCOME, self::STEP_ACCOUNT, self::STEP_EXPENSE];

    /** Gli identificativi dei tre moduli. */
    private const INCOME_FORM = 'start-income';
    private const ACCOUNT_FORM = 'start-account';
    private const EXPENSE_FORM = 'start-expense';
    private const SAMPLES_FORM = 'start-samples';

    /** L'identificativo dell'avviso di esito. */
    private const NOTICE_ID = 'start-notice';

    /** I nomi dei gesti nel registro: i passi usano quelli delle cose che creano. */
    private const INCOME_EVENT = 'settings.save';
    private const PLANT_EVENT = 'sample.plant';
    private const UPROOT_EVENT = 'sample.uproot';

    /**
     * Gli esempi: due conti, quattro movimenti e un obiettivo. I nomi stanno nel catalogo.
     *
     * @var list<array{key: string, type: string, liquid: int, balance: int}>
     */
    private const SAMPLE_ACCOUNTS = [
        ['key' => 'checking', 'type' => 'checking', 'liquid' => 1, 'balance' => 250000],
        ['key' => 'savings', 'type' => 'savings', 'liquid' => 0, 'balance' => 800000],
    ];

    /** @var list<array{key: string, amount: int, direction: string, category: string, essential: int, account: int}> */
    private const SAMPLE_MOVEMENTS = [
        ['key' => 'rent', 'amount' => 75000, 'direction' => Movement::OUTGOING, 'category' => 'home', 'essential' => 1, 'account' => 0],
        ['key' => 'groceries', 'amount' => 32000, 'direction' => Movement::OUTGOING, 'category' => 'groceries', 'essential' => 1, 'account' => 0],
        ['key' => 'gym', 'amount' => 4500, 'direction' => Movement::OUTGOING, 'category' => 'leisure', 'essential' => 0, 'account' => 0],
        ['key' => 'salary', 'amount' => 190000, 'direction' => Movement::INCOMING, 'category' => Categories::DEFAULT_CODE, 'essential' => 0, 'account' => 0],
    ];

    /** @var array{key: string, amount: int, account: int} */
    private const SAMPLE_GOAL = ['key' => 'holiday', 'amount' => 150000, 'account' => 1];

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina: i tre passi, il passo aperto e gli esempi. */
    public function index(): Response
    {
        $this->context->streamHead();

        return Response::html(Response::STATUS_OK, $this->page($this->context->query(Routes::START_STEP), [], [], $this->outcomeNotice()));
    }

    /** Il primo passo: il reddito mensile. */
    public function income(): Response
    {
        $submitted = $this->submitted([Settings::INCOME_FIELD]);
        $income = Money::parse($submitted[Settings::INCOME_FIELD]);
        $store = $this->settings();

        if ($income === null || $income < 0 || $income > SettingsStore::MAX_INCOME_CENTS) {
            return $this->rejected(self::STEP_INCOME, $submitted, [Settings::INCOME_FIELD => 'settings.error.income']);
        }

        $plan = $store->plan();

        $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::INCOME_EVENT,
            static function () use ($store, $plan, $income): array {
                $store->savePlan($income, $plan['payments'], $plan['months'], $store->expectedReturn(), $store->currency(), $plan['version']);

                return ['saved' => true];
            },
        );

        $this->record(self::INCOME_EVENT, null, 'Reddito mensile scritto dall\'avvio guidato.');

        return $this->next(self::STEP_ACCOUNT);
    }

    /** Il secondo passo: un conto con il suo saldo. */
    public function account(): Response
    {
        $submitted = $this->submitted([Accounts::NAME_FIELD, Accounts::BALANCE_FIELD]);
        $errors = [];

        if (!$this->validName($submitted[Accounts::NAME_FIELD], Accounts::NAME_MAX)) {
            $errors[Accounts::NAME_FIELD] = 'accounts.field.name.error';
        }

        $balance = Money::parse($submitted[Accounts::BALANCE_FIELD]);

        if ($balance === null
            || $balance < -Accounts::MAX_BALANCE_CENTS
            || $balance > Accounts::MAX_BALANCE_CENTS) {
            $errors[Accounts::BALANCE_FIELD] = 'accounts.field.balance.error';
        }

        if ($errors !== []) {
            return $this->rejected(self::STEP_ACCOUNT, $submitted, $errors);
        }

        $store = new AccountStore($this->context->database(), $this->membership());
        $currency = $this->settings()->currency();
        $full = false;

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                Accounts::CREATE_EVENT,
                static function () use ($store, $submitted, $currency, &$full): array {
                    $full = $store->heldForUpdate() >= Quota::ACCOUNTS;

                    if ($full) {
                        throw new ConflictError('Apertura di un conto oltre il limite dichiarato, dall\'avvio guidato.');
                    }

                    return ['account' => $store->create(
                        [
                            'name' => $submitted[Accounts::NAME_FIELD],
                            'type' => 'checking',
                            'liquid' => 1,
                            'currency' => $currency,
                            'balanceCents' => (int) Money::parse($submitted[Accounts::BALANCE_FIELD]),
                            'position' => 0,
                        ],
                    )];
                },
            );
        } catch (ConflictError $clash) {
            if (!$full) {
                throw $clash;
            }

            $this->deny(Accounts::CREATE_EVENT, 'Apertura di un conto oltre il limite dichiarato, dall\'avvio guidato.');

            return Response::redirect(Response::STATUS_SEE_OTHER, Routes::ACCOUNTS . '?' . Routes::OUTCOME . '=' . Routes::FULL);
        }

        $this->record(Accounts::CREATE_EVENT, (int) $done['result']['account'], 'Conto aperto dall\'avvio guidato.');

        return $this->next(self::STEP_EXPENSE);
    }

    /** Il terzo passo: una spesa mensile. */
    public function expense(): Response
    {
        $submitted = $this->submitted([Recurring::NAME_FIELD, Recurring::AMOUNT_FIELD, Recurring::CATEGORY_FIELD]);
        $errors = [];
        $amount = Money::parse($submitted[Recurring::AMOUNT_FIELD]);

        if (!$this->validName($submitted[Recurring::NAME_FIELD], Recurring::NAME_MAX)) {
            $errors[Recurring::NAME_FIELD] = 'movements.field.name.error';
        }

        if ($amount === null || $amount <= 0 || $amount > Recurring::AMOUNT_MAX_CENTS) {
            $errors[Recurring::AMOUNT_FIELD] = 'movements.field.amount.error';
        }

        if (!isset($this->categories()[$submitted[Recurring::CATEGORY_FIELD]])) {
            $errors[Recurring::CATEGORY_FIELD] = 'movements.field.category.error';
        }

        if ($errors !== []) {
            return $this->rejected(self::STEP_EXPENSE, $submitted, $errors);
        }

        $store = new RecurringStore($this->context->database(), $this->membership());
        $today = CalendarDate::today($this->context->now());

        if (Quota::state(Movement::total($store->monthlyGroups($today)), Quota::RECURRING)['full']) {
            $this->deny(Recurring::CREATE_EVENT, 'Inserimento di un movimento oltre il limite dichiarato, dall\'avvio guidato.');

            return Response::redirect(Response::STATUS_SEE_OTHER, Routes::MOVEMENTS . '?' . Routes::OUTCOME . '=' . Routes::FULL);
        }

        $done = $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            Recurring::CREATE_EVENT,
            static fn (): array => ['movement' => $store->create(
                [
                    'name' => $submitted[Recurring::NAME_FIELD],
                    'amountCents' => (int) $amount,
                    'validFrom' => $today,
                    'direction' => Movement::OUTGOING,
                    'frequency' => 'monthly',
                    'categoryCode' => $submitted[Recurring::CATEGORY_FIELD],
                    'essential' => 1,
                ],
            )],
        );

        $this->record(Recurring::CREATE_EVENT, (int) $done['result']['movement'], 'Spesa scritta dall\'avvio guidato.');

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::HOME . '?' . Routes::OUTCOME . '=' . Routes::STARTED);
    }

    /** Mette gli esempi, una volta sola. */
    public function plant(): Response
    {
        $membership = $this->membership();
        $samples = new SampleStore($this->context->database(), $membership);
        $counts = $samples->counts();

        if (array_sum($counts) > 0) {
            return $this->back(Routes::PLANTED);
        }

        $accounts = new AccountStore($this->context->database(), $membership);
        $movements = new RecurringStore($this->context->database(), $membership);
        $goals = new GoalStore($this->context->database(), $membership);
        $currency = $this->settings()->currency();
        $today = CalendarDate::today($this->context->now());

        $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::PLANT_EVENT,
            fn(): array => $this->planted($accounts, $movements, $goals, $currency, $today),
        );

        $this->record(self::PLANT_EVENT, null, 'Esempi messi: due conti, quattro movimenti, un obiettivo.');

        return $this->back(Routes::PLANTED);
    }

    /**
     * Gli esempi dentro l'operazione, legati ai conti appena aperti.
     *
     * @return array{planted: int}
     */
    private function planted(AccountStore $accounts, RecurringStore $movements, GoalStore $goals, string $currency, string $today): array
    {
        $opened = [];

        foreach (self::SAMPLE_ACCOUNTS as $position => $account) {
            $opened[] = $accounts->create(
                [
                    'name' => $this->context->text('start.sample.account.' . $account['key']),
                    'type' => $account['type'],
                    'liquid' => $account['liquid'],
                    'currency' => $currency,
                    'balanceCents' => $account['balance'],
                    'position' => $position,
                ],
                true,
            );
        }

        foreach (self::SAMPLE_MOVEMENTS as $movement) {
            $movements->create(
                [
                    'name' => $this->context->text('start.sample.movement.' . $movement['key']),
                    'amountCents' => $movement['amount'],
                    'validFrom' => $today,
                    'direction' => $movement['direction'],
                    'frequency' => 'monthly',
                    'categoryCode' => $movement['category'],
                    'essential' => $movement['essential'],
                    'accountId' => $opened[$movement['account']],
                ],
                true,
            );
        }

        $goals->create(
            $this->context->text('start.sample.goal.' . self::SAMPLE_GOAL['key']),
            self::SAMPLE_GOAL['amount'],
            null,
            $opened[self::SAMPLE_GOAL['account']],
            true,
        );

        return ['planted' => count($opened)];
    }

    /** Toglie gli esempi: tutte le righe segnate e nessun'altra. */
    public function uproot(): Response
    {
        $samples = new SampleStore($this->context->database(), $this->membership());

        $done = $this->operations()->once(
            $this->context->now(),
            $this->operationKey(),
            self::UPROOT_EVENT,
            static fn (): array => $samples->uproot(),
        );

        $removed = (array) $done['result'];

        $this->record(self::UPROOT_EVENT, null, sprintf(
            'Esempi tolti: %d conti, %d movimenti, %d obiettivi; %d movimenti veri staccati da un conto di esempio.',
            (int) ($removed['accounts'] ?? 0),
            (int) ($removed['movements'] ?? 0),
            (int) ($removed['goals'] ?? 0),
            (int) ($removed['detached'] ?? 0),
        ));

        return $this->back(Routes::UPROOTED);
    }

    /**
     * La pagina intera.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function page(?string $step, array $values, array $errors, ?string $notice): string
    {
        $progress = $this->progress();
        $current = $step !== null && in_array($step, self::STEP_NAMES, true) ? $step : $this->firstMissing($progress);
        $counts = (new SampleStore($this->context->database(), $this->membership()))->counts();

        return Response::view(__DIR__ . '/../View/onboarding.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('start.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('start.intro'),
            'notice' => $notice,
            'steps' => $this->steps($progress, $current),
            'cards' => [
                $current === null ? $this->doneCard() : $this->stepCard($current, $values, $errors),
                $this->samplesCard($counts),
            ],
        ]);
    }

    /**
     * La scheda del passo aperto, con il modulo e il collegamento per saltarlo.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function stepCard(string $step, array $values, array $errors): string
    {
        return Component::render(Component::CARD, [
            'title' => $this->context->text('start.step.' . $step . '.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('start.step.' . $step . '.text'),
            'body' => $this->form($step, $values, $errors),
            'note' => null,
            'action' => $this->skipLink($step),
        ]);
    }

    /** La scheda finale, quando i tre passi sono fatti. */
    private function doneCard(): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return Component::render(Component::CARD, [
            'title' => $this->context->text('start.done.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('start.done.text'),
            'body' => '<p class="wf-panel__text"><a class="wf-button" href="' . $escape(Routes::HOME) . '">'
                . $escape($this->context->text('start.done.link')) . '</a></p>',
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * A che punto sono i tre passi, senza contare gli esempi.
     *
     * @return array<int, bool>
     */
    private function progress(): array
    {
        $rows = (new SampleStore($this->context->database(), $this->membership()))->progress();

        return [
            self::STEP_INCOME => $this->settings()->plan()['income'] > 0,
            self::STEP_ACCOUNT => $rows['account'],
            self::STEP_EXPENSE => $rows['expense'],
        ];
    }

    /**
     * Il primo passo da fare, oppure null.
     *
     * @param array<int, bool> $progress
     */
    private function firstMissing(array $progress): ?string
    {
        foreach (self::STEP_NAMES as $step) {
            if (!$progress[$step]) {
                return $step;
            }
        }

        return null;
    }

    /**
     * La fila dei passi, con stato e indirizzo.
     *
     * @param array<int, bool> $progress
     * @return list<array{number: string, label: string, state: string, stateLabel: string, path: string, current: bool}>
     */
    private function steps(array $progress, ?string $current): array
    {
        $steps = [];

        foreach (self::STEP_NAMES as $step) {
            $state = $progress[$step] ? 'done' : ($step === $current ? 'current' : 'todo');
            $steps[] = [
                'number' => $step,
                'label' => $this->context->text('start.step.' . $step . '.label'),
                'state' => $state,
                'stateLabel' => $this->context->text('start.state.' . $state),
                'path' => Routes::START . '?' . Routes::START_STEP . '=' . $step,
                'current' => $step === $current,
            ];
        }

        return $steps;
    }

    /**
     * Il modulo del passo aperto, già reso.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function form(string $step, array $values, array $errors): string
    {
        [$id, $action, $fields] = $this->stepForm($step, $values, $errors);

        return Component::render(Component::FORM, [
            'id' => $id,
            'action' => $action,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->context->operationKey() ?? Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [],
            'summary' => $this->context->formSummary($id, $errors),
            'fields' => Component::fields($fields, $this->context->text('field.optional')),
            'submit' => $this->context->text('start.step.' . $step . '.submit'),
            'submitting' => $this->context->text('start.step.' . $step . '.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => false,
            'live' => null,
        ]);
    }

    /**
     * Identificativo, indirizzo e campi del modulo del passo aperto.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return array{0: string, 1: string, 2: list<array{0: string, 1: array<string, mixed>}>}
     */
    private function stepForm(string $step, array $values, array $errors): array
    {
        $state = ['values' => $values, 'errors' => $errors];

        return match ($step) {
            self::STEP_INCOME => [self::INCOME_FORM, Routes::START_INCOME, [
                $this->field(self::INCOME_FORM, Settings::INCOME_FIELD, 'settings.field.income', $state, [
                    'maxlength' => Money::MAX_LENGTH,
                    'inputmode' => 'decimal',
                    'money' => true,
                ]),
            ]],
            self::STEP_ACCOUNT => [self::ACCOUNT_FORM, Routes::START_ACCOUNT, [
                $this->field(self::ACCOUNT_FORM, Accounts::NAME_FIELD, 'accounts.field.name', $state, [
                    'maxlength' => Accounts::NAME_MAX,
                    'autocomplete' => 'off',
                ]),
                $this->field(self::ACCOUNT_FORM, Accounts::BALANCE_FIELD, 'accounts.field.balance', $state, [
                    'maxlength' => Money::MAX_LENGTH,
                    'inputmode' => 'decimal',
                    'money' => true,
                ]),
            ]],
            default => [self::EXPENSE_FORM, Routes::START_EXPENSE, [
                $this->field(self::EXPENSE_FORM, Recurring::NAME_FIELD, 'movements.field.name.outgoing', $state, [
                    'maxlength' => Recurring::NAME_MAX,
                    'autocomplete' => 'off',
                ]),
                $this->field(self::EXPENSE_FORM, Recurring::AMOUNT_FIELD, 'movements.field.amount.outgoing', $state, [
                    'maxlength' => Money::MAX_LENGTH,
                    'inputmode' => 'decimal',
                    'money' => true,
                ]),
                $this->field(self::EXPENSE_FORM, Recurring::CATEGORY_FIELD, 'movements.field.category', $state, [
                    'type' => 'select',
                    'options' => $this->categoryOptions(),
                ]),
            ]],
        };
    }

    /**
     * Un campo di un modulo, con l'etichetta e la regola del modulo intero.
     *
     * @param array{values: array<string, string>, errors: array<string, string>} $state i valori scritti e gli errori per campo
     * @param array<string, mixed>  $extra
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function field(string $form, string $name, string $textKey, array $state, array $extra): array
    {
        $values = $state['values'];
        $error = $state['errors'][$name] ?? null;

        return [Component::FIELD, $extra + [
            'id' => $form . '-' . $name,
            'name' => $name,
            'label' => $this->context->text($textKey . '.label'),
            'type' => 'text',
            'value' => $values[$name] ?? '',
            'hint' => $this->context->text($textKey . '.hint'),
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
     * Il collegamento che salta il passo.
     *
     * @return array{label: string, path: string}
     */
    private function skipLink(string $current): array
    {
        $position = (int) array_search($current, self::STEP_NAMES, true);
        $following = self::STEP_NAMES[$position + 1] ?? null;

        return [
            'label' => $this->context->text($following === null ? 'start.skip.last' : 'start.skip'),
            'path' => $following === null
                ? Routes::HOME
                : Routes::START . '?' . Routes::START_STEP . '=' . $following,
        ];
    }

    /**
     * La scheda degli esempi, con il comando per metterli o toglierli.
     *
     * @param array{accounts: int, movements: int, goals: int} $counts
     */
    private function samplesCard(array $counts): string
    {
        $total = array_sum($counts);
        $present = $total > 0;

        return Component::render(Component::CARD, [
            'title' => $this->context->text($present ? 'start.samples.present.title' : 'start.samples.absent.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => match (true) {
                $total === 0 => $this->context->text('start.samples.absent.text'),
                $total === 1 => $this->context->text('start.samples.present.text.one'),
                default => $this->context->text('start.samples.present.text.many', ['number' => (string) $total]),
            },
            'note' => null,
            'action' => null,
            'body' => Component::render(Component::FORM, [
                'id' => self::SAMPLES_FORM,
                'action' => $present ? Routes::START_UPROOT : Routes::START_PLANT,
                'token' => $this->context->csrfToken(),
                'tokenField' => Csrf::FIELD,
                'operation' => Idempotency::newKey(),
                'operationField' => Idempotency::FIELD,
                'hidden' => [],
                'summary' => null,
                'fields' => '',
                'submit' => $this->context->text($present ? 'start.samples.uproot' : 'start.samples.plant'),
                'submitting' => $this->context->text($present ? 'start.samples.uprooting' : 'start.samples.planting'),
                'secondary' => null,
                'danger' => $present,
                'guard' => false,
                'live' => null,
            ]),
        ]);
    }

    /** L'avviso dell'esito nell'indirizzo, oppure null. */
    private function outcomeNotice(): ?string
    {
        $outcome = $this->context->query(Routes::OUTCOME);

        $text = match ($outcome) {
            Routes::SAVED => $this->context->text('start.saved'),
            Routes::PLANTED => $this->context->text('start.planted'),
            Routes::UPROOTED => $this->context->text('start.uprooted'),
            default => null,
        };

        return $text === null ? null : $this->toast(Component::TONE_SUCCESS, 'notice.done', $text);
    }

    /**
     * Il modulo rimandato con quello che era stato scritto e l'errore accanto al campo.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function rejected(string $step, array $values, array $errors): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::INCOME_EVENT,
            'denied',
            'Campi non validi in un passo dell\'avvio guidato.',
            $this->context->identity(),
        );

        return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($step, $values, $errors, $this->toast(Component::TONE_DANGER, 'notice.failed', $this->context->text('start.refused'))));
    }

    /** Il passo successivo, con l'esito nell'indirizzo. */
    private function next(string $step): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::START . '?' . Routes::START_STEP . '=' . $step . '&' . Routes::OUTCOME . '=' . Routes::SAVED);
    }

    /** Il ritorno alla pagina dell'avvio dopo un gesto sugli esempi. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::START . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Un messaggio di esito. */
    private function toast(string $tone, string $titleKey, string $text): string
    {
        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => $tone,
            'title' => $this->context->text($titleKey),
            'text' => $text,
            'dismissible' => true,
            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** Registra un gesto riuscito, nel registro delle azioni e nel log. */
    private function record(string $event, ?int $resource, string $detail): void
    {
        $identity = $this->identity();

        $this->context->events()->record($event, EventLog::SUCCESS, $identity, $resource);
        $this->context->logger()->write(Logger::INFO, $event, 'success', $detail, $identity);
    }

    /** Registra un rifiuto, nel registro delle azioni e nel log. */
    private function deny(string $event, string $detail): void
    {
        $identity = $this->identity();

        $this->context->events()->record($event, EventLog::DENIED, $identity);
        $this->context->logger()->write(Logger::WARNING, $event, 'denied', $detail, $identity);
    }

    /**
     * I campi inviati, ripuliti, con i soli nomi del passo.
     *
     * @param list<string> $names
     * @return array<string, string>
     */
    private function submitted(array $names): array
    {
        $values = [];

        foreach ($names as $name) {
            $values[$name] = trim($this->context->form($name) ?? '');
        }

        return $values;
    }

    /** Se un nome è scritto, pulito e dentro il limite. */
    private function validName(string $name, int $max): bool
    {
        return $name !== '' && SafeText::isClean($name) && SafeText::length($name) <= $max;
    }

    /**
     * Le categorie fra cui scegliere, codice verso parola.
     *
     * @return array<string, string>
     */
    private function categories(): array
    {
        $names = [];

        foreach ((new Categories($this->context->database()))->listed() as $category) {
            $names[$category['code']] = $category['label'];
        }

        return $names;
    }

    /**
     * Le categorie fra cui scegliere, con la voce vuota davanti.
     *
     * @return list<array{value: string, label: string}>
     */
    private function categoryOptions(): array
    {
        $options = [['value' => '', 'label' => $this->context->text('movements.field.choose')]];

        foreach ($this->categories() as $code => $label) {
            $options[] = ['value' => $code, 'label' => $label];
        }

        return $options;
    }

    /** Il deposito delle impostazioni dello spazio. Senza appartenenza la schermata non si apre. */
    private function settings(): SettingsStore
    {
        $settings = $this->context->settings();

        if ($settings === null) {
            throw new ForbiddenError('Avvio guidato raggiunto senza appartenenza.');
        }

        return $settings;
    }

    /** Il deposito degli invii già eseguiti, che impedisce di eseguirne uno due volte. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** Il codice dell'invio, che distingue un invio ripetuto da uno nuovo. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /** La persona che chiede. Senza sessione la schermata non si apre. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Avvio guidato raggiunto senza identità.');
        }

        return $identity;
    }

    /** L'appartenenza di chi chiede. Senza uno spazio la schermata non si apre. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Avvio guidato raggiunto senza appartenenza.');
        }

        return $membership;
    }
}
