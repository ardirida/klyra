<?php
declare(strict_types=1);

namespace Wf\Http;

use Closure;
use Throwable;
use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\NotFoundError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\EventLog;
use Wf\Data\Operations;
use Wf\Data\Recurring;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Data\WealthHistory;
use Wf\Domain\Budget;
use Wf\Domain\CalendarDate;
use Wf\Domain\Liquidity;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Domain\SafeText;
use Wf\Domain\SavedView;
use Wf\Domain\Variation;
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
 * I conti: dove stanno i soldi, quanti sono e quali si possono usare.
 * La disponibilità non ha un valore predefinito, perché chi apre un conto deve sceglierla; un conto si archivia e non
 * si cancella. Ogni invio passa dal ricordo delle operazioni, così un doppio tocco non crea due conti.
 */
final class Accounts
{
    use ListScreen;
    use SavedViewReplies;

    /** L'area dei consigli per risparmiare che le schermate dei conti portano in fondo. */
    private const ADVICE_AREA = 'bank';

    public const NAME_FIELD = 'name';
    public const TYPE_FIELD = 'type';
    public const LIQUIDITY_FIELD = 'liquidity';
    public const CURRENCY_FIELD = 'currency';
    public const BALANCE_FIELD = 'balance';
    public const POSITION_FIELD = 'position';

    /** Campo nascosto con il conto di cui parla un invio. */
    public const IDENTIFIER_FIELD = 'account';

    /**
     * I sei campi del modulo, nell'ordine in cui compaiono.
     *
     * @var list<string>
     */
    public const FIELDS = [
        self::NAME_FIELD,
        self::TYPE_FIELD,
        self::LIQUIDITY_FIELD,
        self::CURRENCY_FIELD,
        self::BALANCE_FIELD,
        self::POSITION_FIELD,
    ];

    /** Lunghezza massima dei due campi di testo. */
    public const NAME_MAX = 100;
    public const TYPE_MAX = 60;

    /** Posizione più alta che la colonna dell'ordinamento accetta. */
    public const POSITION_MAX = 65535;

    /** Cifre massime di una posizione. */
    public const POSITION_DIGITS = 5;

    /** Saldo massimo in valore assoluto: oltre, la somma di duecento conti esce dagli interi. */
    public const MAX_BALANCE_CENTS = 100000000000;

    /** Nomi dei quattro gesti nel registro delle azioni. */
    public const CREATE_EVENT = 'account.create';
    public const UPDATE_EVENT = 'account.update';
    public const ARCHIVE_EVENT = 'account.archive';
    public const RESTORE_EVENT = 'account.restore';

    /**
     * Il modulo dei saldi insieme: conti al più, e i nomi dei tre campi di ogni riga, seguiti dal numero della riga.
     */
    public const BALANCES_MAX = 50;
    public const BALANCES_AMOUNT = 'balance-';
    public const BALANCES_ACCOUNT = 'balance-account-';
    public const BALANCES_VERSION = 'balance-version-';

    /** I nomi di ordinamento dell'indirizzo e quelli del deposito, collegati qui e solo qui. */
    private const SORT_KEYS = [
        Routes::SORT_POSITION => AccountStore::SORT_POSITION,
        Routes::SORT_BALANCE => AccountStore::SORT_BALANCE,
    ];

    /** Colonne che si possono togliere. Nome e saldo restano sempre. */
    private const HIDEABLE = [Routes::COLUMN_TYPE, Routes::COLUMN_LIQUIDITY, Routes::COLUMN_POSITION];

    /** Colonne visibili quando l'indirizzo non dice niente. */
    private const DEFAULT_COLUMNS = self::HIDEABLE;

    /** Etichetta di ogni colonna nella lingua di chi guarda. */
    private const COLUMN_LABELS = [
        Routes::COLUMN_TYPE => 'accounts.column.type',
        Routes::COLUMN_LIQUIDITY => 'accounts.column.liquidity',
        Routes::COLUMN_POSITION => 'accounts.column.position',
    ];

    /** Ordinamento di partenza: la posizione scelta a mano. */
    private const DEFAULT_SORT = [['key' => Routes::SORT_POSITION, 'descending' => false]];

    /** Identificativi dei moduli e dei messaggi. */
    private const NOTICE_ID = 'accounts-notice';
    private const VIEW_NOTICE_ID = 'accounts-views-notice';
    public const CREATE_FORM = 'account-new';
    private const EDIT_FORM = 'account-edit';
    private const STATE_FORM = 'account-state';
    private const BALANCES_FORM = 'account-balances';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco dei conti, aperti oppure archiviati. */
    public function index(): Response
    {
        $this->identity();

        return Response::html(Response::STATUS_OK, $this->listPage(
            $this->blank(),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }

    /** La scheda di un conto, con il modulo che lo riscrive. */
    public function show(): Response
    {
        $this->identity();
        $account = $this->found($this->identifierIn($this->context->segment()));

        return Response::html(Response::STATUS_OK, $this->accountPage(
            $account,
            $this->valuesOf($account),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }

    /** L'apertura di un conto nuovo. */
    public function create(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $quota = Quota::state($this->countIn($store->groups()), Quota::ACCOUNTS);

        if ($quota['full']) {
            $this->deny(self::CREATE_EVENT, 'Apertura di un conto oltre il limite dichiarato.');

            return $this->backToList(Routes::FULL);
        }

        $submitted = $this->submitted();
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::CREATE_EVENT, 'Campi non validi nell\'apertura di un conto.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->listPage($submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::CREATE_EVENT,
                function () use ($store, $submitted): array {
                    if ($store->heldForUpdate() >= Quota::ACCOUNTS) {
                        throw new ConflictError('Apertura di un conto oltre il limite dichiarato.');
                    }

                    return ['account' => $store->create(
                        [
                            'name' => $submitted[self::NAME_FIELD],
                            'type' => $submitted[self::TYPE_FIELD],
                            'liquid' => (int) Liquidity::flagOf($submitted[self::LIQUIDITY_FIELD]),
                            'currency' => (string) Money::currency($submitted[self::CURRENCY_FIELD]),
                            'balanceCents' => (int) Money::parse($submitted[self::BALANCE_FIELD]),
                            'position' => (int) $this->positionIn($submitted),
                        ],
                    )];
                },
            );
        } catch (ConflictError) {
            if (Quota::state($this->countIn($store->groups()), Quota::ACCOUNTS)['full']) {
                $this->deny(self::CREATE_EVENT, 'Apertura di un conto oltre il limite dichiarato.');

                return $this->backToList(Routes::FULL);
            }

            $this->deny(self::CREATE_EVENT, 'Nome di conto già presente nello spazio.');

            return Response::html(
                Response::STATUS_UNPROCESSABLE_CONTENT,
                $this->listPage($submitted, [self::NAME_FIELD => 'accounts.field.name.taken'], $this->refusal()),
            );
        }

        $opened = (int) $done['result']['account'];

        $this->done($done, self::CREATE_EVENT, $identity, $opened, 'Conto aperto.');

        return $this->backToAccount($opened, Routes::CREATED);
    }

    /** La riscrittura di un conto che esiste già. */
    public function save(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $account = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $account['id'];

        $submitted = Conflict::resolve(
            $this->submitted(),
            $this->valuesOf($account),
            Conflict::taken(self::FIELDS, $this->context->form(...)),
        );
        $errors = $this->errorsIn($submitted);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Campi non validi nella riscrittura di un conto.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->accountPage($account, $submitted, $errors, $this->refusal()));
        }

        try {
            $done = $this->rewrite($store, $id, $revision, $submitted);
        } catch (ConflictError $clash) {
            return $this->clashed($clash, $id, $revision, $submitted);
        }

        $this->done($done, self::UPDATE_EVENT, $identity, $id, 'Conto riscritto.');

        return $this->backToAccount($id, Routes::SAVED);
    }

    /**
     * Riscrive il conto dentro l'operazione con la sua chiave, così un invio ripetuto non scrive due volte.
     *
     * @param array<string, string> $submitted
     * @return array<string, mixed>
     */
    private function rewrite(AccountStore $store, int $id, int $revision, array $submitted): array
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
                        'type' => $submitted[self::TYPE_FIELD],
                        'liquid' => (int) Liquidity::flagOf($submitted[self::LIQUIDITY_FIELD]),
                        'currency' => (string) Money::currency($submitted[self::CURRENCY_FIELD]),
                        'balanceCents' => (int) Money::parse($submitted[self::BALANCE_FIELD]),
                        'position' => (int) $this->positionIn($submitted),
                    ],
                );

                return ['account' => $id];
            },
        );
    }

    /**
     * Il conflitto di scrittura: il modulo torna con i suoi valori, la revisione attuale e il confronto campo per
     * campo.
     *
     * @param array<string, string> $submitted
     */
    private function clashed(ConflictError $clash, int $id, int $revision, array $submitted): Response
    {
        $current = $this->found($id);

        if ((int) $current['version'] === $revision) {
            $this->deny(self::UPDATE_EVENT, 'Nome di conto già presente nello spazio.');

            return Response::html(
                Response::STATUS_UNPROCESSABLE_CONTENT,
                $this->accountPage($current, $submitted, [self::NAME_FIELD => 'accounts.field.name.taken'], $this->refusal()),
            );
        }

        $this->deny(self::UPDATE_EVENT, 'Riscrittura di un conto costruita su una revisione vecchia.');

        $block = Conflict::composed(
            self::EDIT_FORM . '-conflict',
            $this->fieldsFor(self::EDIT_FORM, Routes::ACCOUNTS_SAVE, $submitted, []),
            ['submitted' => $submitted, 'current' => $this->valuesOf($current), 'veiled' => $this->context->concealed()],
            $this->context->text(...),
            $this->accountPath($id),
        );

        return Response::html(Response::STATUS_CONFLICT, $this->accountPage($current, $submitted, [], $this->toast(
            self::NOTICE_ID,
            Component::TONE_WARNING,
            'notice.attention',
            $this->context->text('accounts.conflict'),
        ), $block));
    }

    /** Un gesto costruito su una revisione vecchia: si mostra la scheda com'è adesso, con la frase che lo dice. */
    private function elsewhere(ConflictError $clash, string $event, int $id, int $revision): Response
    {
        if ((int) $this->found($id)['version'] === $revision) {
            throw $clash;
        }

        $this->deny($event, 'Gesto sullo stato costruito su una revisione vecchia.');

        return $this->backToAccount($id, Routes::ELSEWHERE);
    }

    /**
     * Aggiorna insieme i saldi dei conti aperti, tutti o nessuno.
     * Ogni conto si verifica come proprio; uno cambiato altrove ferma il gesto. Poi si riscrive la fotografia di
     * oggi.
     */
    public function saveBalances(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        [$balances, $written, $errors] = $this->balancesIn($store);

        if ($errors !== []) {
            $this->deny(self::UPDATE_EVENT, 'Saldi non validi nell\'aggiornamento insieme dei conti.');

            return Response::html(
                Response::STATUS_UNPROCESSABLE_CONTENT,
                $this->listPage($this->blank(), [], $this->refusal(), $written, $errors),
            );
        }

        if ($balances === []) {
            return $this->backToList(Routes::BALANCES_SAVED);
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::UPDATE_EVENT,
                function () use ($store, $balances): array {
                    $store->updateBalances($balances);

                    return ['accounts' => array_column($balances, 'id')];
                },
            );
        } catch (ConflictError) {
            $this->deny(self::UPDATE_EVENT, 'Aggiornamento dei saldi costruito su una revisione vecchia.');

            return $this->backToList(Routes::ELSEWHERE);
        }

        foreach ($balances as $balance) {
            $this->done($done, self::UPDATE_EVENT, $identity, $balance['id'], 'Saldo aggiornato insieme agli altri.');
        }

        $this->snapshotToday();

        return $this->backToList(Routes::BALANCES_SAVED);
    }

    /**
     * I saldi del modulo: righe da scrivere, valori scritti ed errori per campo.
     * Un conto altrui o chiuso risponde come uno che non esiste.
     *
     * @return array{0: list<array{id: int, version: int, balanceCents: int}>, 1: array<string, string>, 2: array<string, string>}
     */
    private function balancesIn(AccountStore $store): array
    {
        $balances = [];
        $written = [];
        $errors = [];

        $open = array_column($store->listed(Quota::ACCOUNTS), null, 'id');

        for ($row = 1; $row <= self::BALANCES_MAX; $row++) {
            $account = $this->context->form(self::BALANCES_ACCOUNT . $row);

            if ($account === null) {
                continue;
            }

            $found = $open[$this->identifierIn($account)] ?? null;
            $version = $this->context->form(self::BALANCES_VERSION . $row);

            if ($found === null || $version === null || !Version::valid((int) $version)) {
                throw new NotFoundError('Conto chiuso, di un altro spazio, o riga del modulo senza la sua revisione.');
            }

            $amount = trim((string) $this->context->form(self::BALANCES_AMOUNT . $row));
            $written[self::BALANCES_AMOUNT . $found['id']] = $amount;

            $cents = Money::parse($amount);

            if ($amount === '' || $cents === null || abs($cents) > self::MAX_BALANCE_CENTS) {
                $errors[self::BALANCES_AMOUNT . $found['id']] = 'accounts.field.balance.error';

                continue;
            }

            $balances[] = ['id' => (int) $found['id'], 'version' => (int) $version, 'balanceCents' => $cents];
        }

        return [$balances, $written, $errors];
    }

    /**
     * Riscrive la fotografia del patrimonio di oggi con i saldi nuovi. Un guasto qui finisce nel registro e non ferma
     * il gesto, già riuscito.
     */
    private function snapshotToday(): void
    {
        try {
            $membership = $this->membership();
            $database = $this->context->database();
            $settings = $this->context->settings();
            $plan = $settings === null ? ['income' => 0, 'payments' => 0, 'months' => 0] : $settings->plan();
            $today = CalendarDate::today($this->context->now());
            $wealth = Liquidity::wealth($this->store()->groups(), $this->currency());
            $movements = new Recurring($database, $membership);
            $monthly = Movement::monthly($movements->monthlyGroups($today));
            $needs = (int) Budget::buckets($movements->bucketGroups($today))['totals'][Budget::NEEDS];
            $snapshot = Variation::snapshot($wealth, $monthly, Budget::monthlyIncome($plan['income'], $plan['payments']), $needs);

            (new WealthHistory($database, $membership))->record($today, $this->currency(), $snapshot);
        } catch (Throwable $failure) {
            $this->context->logger()->write(
                Logger::WARNING,
                self::UPDATE_EVENT,
                'snapshot',
                'Fotografia del patrimonio non riscritta dopo i saldi: ' . $failure->getMessage(),
                $this->context->identity(),
            );
        }
    }

    /**
     * Il modulo che aggiorna insieme i saldi, una riga per conto. Chi non può scrivere non lo vede.
     *
     * @param array<string, string>|null $written
     * @param array<string, string> $errors
     */
    private function balancesCard(?array $written, array $errors): ?string
    {
        if (!$this->membership()->allows(Permissions::ACCOUNTS_WRITE)) {
            return null;
        }

        $accounts = $this->store()->listed(self::BALANCES_MAX);

        if ($accounts === []) {
            return null;
        }

        $today = CalendarDate::today($this->context->now());
        $hidden = [];
        $fields = [];

        foreach ($accounts as $index => $account) {
            $row = $index + 1;
            $name = self::BALANCES_AMOUNT . $account['id'];
            $hidden[self::BALANCES_ACCOUNT . $row] = (string) $account['id'];
            $hidden[self::BALANCES_VERSION . $row] = (string) $account['version'];
            $error = $errors[$name] ?? null;
            $fields[] = [Component::FIELD, [
                'id' => self::BALANCES_FORM . '-' . $name,
                'name' => self::BALANCES_AMOUNT . $row,
                'label' => $account['name'],
                'type' => 'text',
                'value' => $written[$name] ?? Money::write($account['balance']),
                'hint' => $this->context->text(Liquidity::stale($account['updated'], $today) ? 'accounts.balances.stale' : 'accounts.balances.updated', [
                    'date' => Formatter::date($account['updated']) ?? $account['updated'],
                    'currency' => $account['currency'],
                ]),
                'error' => $error === null ? null : $this->context->text($error),
                'required' => true,
                'disabled' => false,
                'autocomplete' => 'off',
                'inputmode' => 'decimal',
                'maxlength' => Money::MAX_LENGTH,
                'money' => true,
                'options' => [],
            ]];
        }

        $stale = count(Liquidity::staleOf($accounts, $today));

        $form = Component::render(Component::FORM, [
            'id' => self::BALANCES_FORM,
            'action' => Routes::ACCOUNTS_BALANCES,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $written === null ? Idempotency::newKey() : $this->formKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => $hidden,
            'summary' => $this->context->formSummary(self::BALANCES_FORM, $errors),
            'fields' => Component::fields($fields, $this->context->text('field.optional')),
            'submit' => $this->context->text('accounts.balances.submit'),
            'submitting' => $this->context->text('accounts.balances.submitting'),
            'secondary' => null,
            'danger' => false,
            'guard' => true,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.balances.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $stale === 0
                ? $this->context->text('accounts.balances.lead')
                : $this->context->plural('accounts.balances.lead.stale', $stale, ['days' => (string) Liquidity::STALE_DAYS]),
            'body' => $form,
            'note' => $this->context->text('accounts.balances.note'),
            'action' => null,
        ]);
    }

    /** Toglie un conto dagli elenchi, senza toccare chi vi si appoggia. */
    public function archive(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $account = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $account['id'];
        $now = $this->context->now();

        try {
            $done = $this->operations()->once(
                $now,
                $this->operationKey(),
                self::ARCHIVE_EVENT,
                function () use ($store, $id, $revision, $now, $identity): array {
                    $store->archive($id, $revision, Session::stamp($now));
                    $this->context->events()->recordOrFail(self::ARCHIVE_EVENT, EventLog::SUCCESS, $identity, $id);

                    return ['account' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::ARCHIVE_EVENT, $id, $revision);
        }

        if ($done['replayed']) {
            $this->context->logger()->write(
                Logger::INFO,
                self::ARCHIVE_EVENT,
                'repeated',
                'Invio ripetuto: restituito l\'esito del primo, nessun secondo effetto.',
                $identity,
            );
        } else {
            $this->context->logger()->write(Logger::INFO, self::ARCHIVE_EVENT, 'success', 'Conto archiviato.', $identity);
        }

        return $this->backToAccount($id, Routes::ARCHIVED);
    }

    /** Riporta negli elenchi un conto archiviato. */
    public function restore(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $account = $this->found($this->identifierIn($this->context->form(self::IDENTIFIER_FIELD)));
        $revision = $this->revision();
        $id = (int) $account['id'];

        if (Quota::state($this->countIn($store->groups()), Quota::ACCOUNTS)['full']) {
            $this->deny(self::RESTORE_EVENT, 'Ripristino di un conto oltre il limite dichiarato.');

            return $this->backToAccount($id, Routes::FULL);
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::RESTORE_EVENT,
                function () use ($store, $id, $revision): array {
                    $store->restore($id, $revision);

                    return ['account' => $id];
                },
            );
        } catch (ConflictError $clash) {
            return $this->elsewhere($clash, self::RESTORE_EVENT, $id, $revision);
        }

        $this->done($done, self::RESTORE_EVENT, $identity, $id, 'Conto ripristinato.');

        return $this->backToAccount($id, Routes::RESTORED);
    }

    /** Salva con un nome la vista dell'elenco. */
    public function saveView(): Response
    {
        $identity = $this->identity();

        return $this->viewDone($this->savedViews()->save(), $identity);
    }

    /** Toglie una vista salvata dell'elenco. */
    public function forgetView(): Response
    {
        $identity = $this->identity();

        return $this->viewDone($this->savedViews()->forget(), $identity);
    }

    /**
     * La pagina dell'elenco. Riceve valori ed errori perché dopo un rifiuto il modulo mostri quello che era scritto.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string>|null $balances
     * @param array<string, string> $balanceErrors
     */
    private function listPage(array $values, array $errors, ?string $notice, ?array $balances = null, array $balanceErrors = []): string
    {
        $shape = $this->shape();
        $view = $this->viewFrom($this->context->query(...));

        $this->context->streamHead();

        $store = $this->store();
        $archived = $view['archived'];
        $page = $store->page(
            $this->context->query(Routes::CURSOR),
            $view['rows'],
            $archived,
            $shape->storeSort($view['sort']),
        );
        $groups = $store->groups();
        $wealth = Liquidity::wealth($groups, $this->currency());

        $quota = Quota::state($this->countIn($groups), Quota::ACCOUNTS);

        return Response::view(__DIR__ . '/../View/accounts.php', $this->frame('accounts.title') + [
            'intro' => $this->context->text('accounts.intro'),
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'notices' => $this->noticesOf($notice, $quota),
            'wealth' => $this->wealthCard($wealth),
            'others' => $this->othersCard($wealth),
            'quotaText' => $this->limitText('accounts.quota', $quota),
            'filters' => $this->filterPanel($view),
            'views' => $this->savedViews()->panel($this->pathOf($view), $this->viewNoticeFor($this->context->query(Routes::OUTCOME))),
            'shape' => $shape->rows($view, $this->sortable($shape->shown($view)), $page['size'], $this->pathOf(...), 'accounts'),
            'list' => $this->listCard($page, $store->totals($archived), $view, $quota['used']),
            'more' => $page['next'] === null ? null : [
                'label' => $this->context->text('accounts.more'),
                'path' => $this->listPath($view, $page['next']),
            ],
            'balances' => $archived ? null : $this->balancesCard($balances, $balanceErrors),
            'form' => $this->createSlot($archived, $quota, $values, $errors),
        ]);
    }

    /**
     * Gli avvisi in testa all'elenco: l'esito, poi il limite quando si avvicina.
     *
     * @param array<string, mixed> $quota
     * @return list<string>
     */
    private function noticesOf(?string $notice, array $quota): array
    {
        $notices = [];

        if ($notice !== null) {
            $notices[] = $notice;
        }

        $limitNotice = $this->limitNotice($quota);

        if ($limitNotice !== null) {
            $notices[] = $limitNotice;
        }

        return $notices;
    }

    /**
     * Il pannello dei filtri, con i due modi di guardare l'elenco.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function filterPanel(array $view): string
    {
        return Component::render(Component::FILTERS, [
            'name' => null,
            'id' => null,
            'page' => true,
            'sort' => false,
            'choices' => $this->filters($view),
        ]);
    }

    /**
     * Il posto del modulo che apre un conto: il modulo, il rifiuto per chi non può scrivere, oppure niente.
     *
     * @param array<string, mixed> $quota
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function createSlot(bool $archived, array $quota, array $values, array $errors): ?string
    {
        return $archived || $quota['full']
            ? null
            : ($this->writes()
                ? $this->createCard($values, $errors)
                : $this->context->denied(Permissions::ACCOUNTS_WRITE, 'accounts.create.title'));
    }

    /**
     * La pagina di un conto: riepilogo, modulo e gesto che lo archivia o lo riporta.
     *
     * @param array<string, mixed> $account
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function accountPage(array $account, array $values, array $errors, ?string $notice, ?string $conflict = null): string
    {
        $archived = $account['archived_at'] !== null;
        $view = $this->viewFrom($this->context->query(...));

        if ($this->pathOf($view) === Routes::ACCOUNTS) {
            $view = $this->plainView($archived);
        }

        $this->context->streamHead();

        $id = (int) $account['id'];

        return Response::view(__DIR__ . '/../View/account.php', $this->frame('accounts.one.title') + [
            'advice' => $this->context->advice(self::ADVICE_AREA),
            'companion' => $this->companion($view, $id),
            'heading' => (string) $account['name'],
            'continuity' => Continuity::name(Continuity::ACCOUNT, $id),
            'notices' => $notice === null ? [] : [$notice],
            'summary' => $this->summaryCard($account),
            'form' => $this->writes()
                ? $this->editCard($account, $values, $errors, $conflict)
                : $this->context->denied(Permissions::ACCOUNTS_WRITE, 'accounts.edit.title'),
            'state' => $this->writes() ? $this->stateCard($account, $archived, $id) : null,
            'backLabel' => $this->context->text('accounts.back'),
            'backPath' => $this->listPath($this->plainView($archived), null),
        ]);
    }

    /**
     * L'elenco accanto alla scheda, ridotto a nome e saldo.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function companion(array $view, int $current): string
    {
        $page = $this->store()->page(null, Companion::ROWS_MAX, $view['archived'], $this->shape()->storeSort($view['sort']));
        $rows = [];

        foreach ($page['rows'] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'value' => $this->context->amount((int) $row['balance_cents'], (string) $row['currency']),
                'path' => $this->accountPath((int) $row['id'], $view),
            ];
        }

        return Companion::panel(
            [
                'id' => 'companion-accounts',
                'title' => $this->context->text('accounts.title'),
                'subject' => Continuity::ACCOUNT,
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
     * Il patrimonio, diviso fra quello che si può usare adesso e quello che no, con la nota che dice da dove viene.
     *
     * @param array<string, mixed> $wealth
     */
    private function wealthCard(array $wealth): string
    {
        $base = (string) $wealth['base'];

        $rows = [
            [$this->context->text('accounts.wealth.available'), $wealth['available'], $wealth['availableCount']],
            [$this->context->text('accounts.wealth.locked'), $wealth['locked'], $wealth['lockedCount']],
            [$this->context->text('accounts.wealth.total'), $wealth['total'], $wealth['count']],
        ];

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('accounts.wealth.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('accounts.wealth.column.kind'), 'numeric' => false],
                ['label' => $this->context->text('accounts.wealth.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('accounts.wealth.column.accounts'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $row): array => [
                    'cells' => [$row[0], $this->context->amount((int) $row[1], $base), (string) $row[2]],
                    'current' => false,
                ],
                $rows,
            ),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.wealth.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text('accounts.wealth.note', [
                'available' => (string) $wealth['availableCount'],
                'locked' => (string) $wealth['lockedCount'],
            ]),
            'action' => null,
        ]);
    }

    /**
     * I conti in un'altra valuta, a parte: senza il cambio non si sommano.
     *
     * @param array<string, mixed> $wealth
     */
    private function othersCard(array $wealth): ?string
    {
        if ($wealth['others'] === []) {
            return null;
        }

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('accounts.others.caption'),
            'captionHidden' => true,
            'numeric' => true,
            'columns' => [
                ['label' => $this->context->text('accounts.others.column.currency'), 'numeric' => false, 'sort' => ['path' => null, 'descending' => false]],
                ['label' => $this->context->text('accounts.wealth.column.amount'), 'numeric' => true],
                ['label' => $this->context->text('accounts.wealth.column.accounts'), 'numeric' => true],
            ],
            'rows' => array_map(
                fn (array $group): array => [
                    'cells' => [
                        $group['currency'],
                        $this->context->amount($group['balance'], $group['currency']),
                        (string) $group['accounts'],
                    ],
                    'current' => false,
                ],
                $wealth['others'],
            ),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.others.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text('accounts.others.note'),
            'action' => null,
        ]);
    }

    /**
     * L'elenco, oppure il perché è vuoto.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @param int $open
     */
    private function listCard(array $page, array $totals, array $view, int $open): string
    {
        $archived = $view['archived'];

        if ($page['rows'] === []) {
            return $this->emptyList($view);
        }

        $shape = $this->shape();
        $shown = $shape->shown($view);
        $currency = $this->currency();
        $rows = $this->rowsOf($page, $view, $shown);
        $columns = $this->columnsOf($shape, $view, $shown);

        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text($archived ? 'accounts.list.archived' : 'accounts.list.open'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => $columns,
            'rows' => $rows,
            'footer' => $this->footerCells($columns, $totals, $currency),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text($archived ? 'accounts.list.archived' : 'accounts.list.open'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $archived ? null : $this->context->text('accounts.list.note', ['number' => (string) $open]),
            'action' => null,
        ]);
    }

    /**
     * Lo stato vuoto, con il ritorno ai conti aperti se è vuoto l'archivio.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function emptyList(array $view): string
    {
        $archived = $view['archived'];

        return Component::render(Component::EMPTY_STATE, [
            'filtered' => $archived,
            'title' => $this->context->text($archived ? 'accounts.empty.archived.title' : 'accounts.empty.title'),
            'text' => $this->context->text($archived ? 'accounts.empty.archived.text' : 'accounts.empty.text'),
            'action' => $archived ? [
                'label' => $this->context->text('accounts.filter.open'),
                'path' => $this->listPath(['archived' => false] + $view, null),
            ] : [
                'label' => $this->context->text('accounts.empty.action'),
                'path' => '#' . self::CREATE_FORM,
            ],
        ]);
    }

    /**
     * Le righe della tabella, con le colonne che la vista mostra.
     *
     * @param array{rows: list<array<string, mixed>>, next: string|null, size: int, reduced: bool} $page
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param list<string> $shown
     * @return list<array{cells: list<mixed>, current: bool}>
     */
    private function rowsOf(array $page, array $view, array $shown): array
    {
        $rows = [];

        foreach ($page['rows'] as $row) {
            $own = (string) $row['currency'];
            $type = trim((string) $row['type']);
            $cells = [[
                'text' => (string) $row['name'],
                'path' => $this->accountPath((int) $row['id'], $view),
                'continuity' => Continuity::name(Continuity::ACCOUNT, (int) $row['id']),
            ]];

            if (in_array(Routes::COLUMN_TYPE, $shown, true)) {
                $cells[] = $type === '' ? $this->context->text('accounts.type.unset') : $type;
            }

            if (in_array(Routes::COLUMN_LIQUIDITY, $shown, true)) {
                $cells[] = $this->context->text('accounts.liquidity.' . Liquidity::choiceOf((int) $row['liquid']));
            }

            $cells[] = $this->context->amount((int) $row['balance_cents'], $own);

            if (in_array(Routes::COLUMN_POSITION, $shown, true)) {
                $cells[] = (string) (int) $row['sort_order'];
            }

            $rows[] = ['cells' => $cells, 'current' => false];
        }

        return $rows;
    }

    /**
     * Le colonne della tabella, con i collegamenti di ordinamento.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     * @param list<string> $shown
     * @return list<array<string, mixed>>
     */
    private function columnsOf(ListView $shape, array $view, array $shown): array
    {
        $columns = [['label' => $this->context->text('accounts.column.name'), 'numeric' => false]];

        if (in_array(Routes::COLUMN_TYPE, $shown, true)) {
            $columns[] = ['label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_TYPE]), 'numeric' => false];
        }

        if (in_array(Routes::COLUMN_LIQUIDITY, $shown, true)) {
            $columns[] = ['label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_LIQUIDITY]), 'numeric' => false];
        }

        $columns[] = [
            'label' => $this->context->text('accounts.column.balance'),
            'numeric' => true,
            'sort' => $shape->sortLink($view, Routes::SORT_BALANCE, true, $this->pathOf(...)),
        ];

        if (in_array(Routes::COLUMN_POSITION, $shown, true)) {
            $columns[] = [
                'label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_POSITION]),
                'numeric' => true,
                'sort' => $shape->sortLink($view, Routes::SORT_POSITION, false, $this->pathOf(...)),
            ];
        }

        return $columns;
    }

    /**
     * Il piè della tabella: quanti conti e quanto fanno, sul filtro e non sulla pagina.
     * I conti in un'altra valuta si contano ma non si sommano.
     *
     * @param list<array{label: string, numeric: bool, sort?: array{path: string, descending: ?bool}}> $columns
     * @param list<array{currency: string, accounts: int, balance: int}> $totals
     * @return list<string>
     */
    private function footerCells(array $columns, array $totals, string $currency): array
    {
        $selected = 0;
        $sum = 0;

        foreach ($totals as $total) {
            $selected += $total['accounts'];

            if ($total['currency'] === $currency) {
                $sum += $total['balance'];
            }
        }

        $cells = [];
        $balanceLabel = $this->context->text('accounts.column.balance');

        foreach ($columns as $position => $column) {
            if ($position === 0) {
                $cells[] = $this->context->plural('accounts.total', $selected, ['number' => (string) $selected]);

                continue;
            }

            $cells[] = $column['label'] === $balanceLabel ? $this->context->amount($sum, $currency) : '';
        }

        return $cells;
    }

    /**
     * La scheda con il modulo che apre un conto nuovo.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function createCard(array $values, array $errors): string
    {
        $form = $this->formFor(
            [
                'id' => self::CREATE_FORM,
                'action' => Routes::ACCOUNTS,
                'submit' => $this->context->text('accounts.create.submit'),
                'submitting' => $this->context->text('accounts.create.submitting'),
                'secondary' => null,
                'hidden' => [],
            ],
            $values,
            $errors,
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.create.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('accounts.create.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il modulo che riscrive un conto, con il conto e la revisione nascosti: due schede aperte non si cancellano a
     * vicenda.
     *
     * @param array<string, mixed> $account
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editCard(array $account, array $values, array $errors, ?string $conflict = null): string
    {
        $form = $this->formFor(
            [
                'id' => self::EDIT_FORM,
                'action' => Routes::ACCOUNTS_SAVE,
                'submit' => $this->context->text('accounts.edit.submit'),
                'submitting' => $this->context->text('accounts.edit.submitting'),
                'secondary' => [
                    'label' => $this->context->text('accounts.back'),
                    'path' => $this->listPath($this->plainView((bool) $account['archived_at']), null),
                ],
                'hidden' => [
                    self::IDENTIFIER_FIELD => (string) (int) $account['id'],
                    Version::FIELD => (string) (int) $account['version'],
                ],
            ],
            $values,
            $errors,
            $conflict ?? '',
        );

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.edit.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->context->text('accounts.edit.lead'),
            'body' => $form,
            'note' => null,
            'action' => null,
        ]);
    }

    /**
     * Il riepilogo del conto com'è adesso.
     *
     * @param array<string, mixed> $account
     */
    private function summaryCard(array $account): string
    {
        $table = Component::render(Component::TABLE, [
            'caption' => $this->context->text('accounts.summary.caption'),
            'captionHidden' => true,
            'numeric' => false,
            'columns' => [
                ['label' => $this->context->text('accounts.summary.column.field'), 'numeric' => false],
                ['label' => $this->context->text('accounts.summary.column.value'), 'numeric' => false],
            ],
            'rows' => $this->summaryRows($account),
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text('accounts.summary.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => null,
            'body' => $table,
            'note' => $this->context->text(
                (int) $account['liquid'] === Liquidity::AVAILABLE_FLAG
                    ? 'accounts.summary.available'
                    : 'accounts.summary.locked',
            ),
            'action' => null,
        ]);
    }

    /**
     * Le tre righe del riepilogo: tipo, liquidità e saldo.
     *
     * @param array<string, mixed> $account
     * @return list<array{cells: list<string>, current: bool}>
     */
    private function summaryRows(array $account): array
    {
        $currency = (string) $account['currency'];
        $type = trim((string) $account['type']);

        return [
            [
                'cells' => [
                    $this->context->text('accounts.column.type'),
                    $type === '' ? $this->context->text('accounts.type.unset') : $type,
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->context->text('accounts.column.liquidity'),
                    $this->context->text('accounts.liquidity.' . Liquidity::choiceOf((int) $account['liquid'])),
                ],
                'current' => false,
            ],
            [
                'cells' => [
                    $this->context->text('accounts.column.balance'),
                    $this->context->amount((int) $account['balance_cents'], $currency),
                ],
                'current' => false,
            ],
        ];
    }

    /**
     * Il gesto che archivia il conto o lo riporta. Niente conferma: il gesto si disfa.
     *
     * @param array<string, mixed> $account
     */
    private function stateCard(array $account, bool $archived, int $id): string
    {
        $attached = (new Recurring(
            $this->context->database(),
            $this->membership(),
        ))->attachedTo($id);

        $form = Component::render(Component::FORM, [
            'id' => self::STATE_FORM,
            'action' => $archived ? Routes::ACCOUNTS_RESTORE : Routes::ACCOUNTS_ARCHIVE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => [
                self::IDENTIFIER_FIELD => (string) $id,
                Version::FIELD => (string) (int) $account['version'],
            ],
            'summary' => null,
            'fields' => '',
            'submit' => $this->context->text($archived ? 'accounts.restore.submit' : 'accounts.archive.submit'),
            'submitting' => $this->context->text($archived ? 'accounts.restore.submitting' : 'accounts.archive.submitting'),
            'secondary' => null,

            'danger' => !$archived,
            'guard' => false,
            'live' => null,
        ]);

        return Component::render(Component::CARD, [
            'title' => $this->context->text($archived ? 'accounts.restore.title' : 'accounts.archive.title'),
            'level' => 2,
            'hidden' => false,
            'lead' => $this->archiveLead($archived, $attached),
            'body' => $form,
            'note' => $this->context->text($archived ? 'accounts.restore.note' : 'accounts.archive.note'),
            'action' => null,
        ]);
    }

    /** La frase che spiega l'archiviazione, secondo quanti movimenti si appoggiano al conto. */
    private function archiveLead(bool $archived, int $attached): string
    {
        if ($archived) {
            return $this->context->text('accounts.restore.lead');
        }

        if ($attached === 0) {
            return $this->context->text('accounts.archive.lead.none');
        }

        return $this->context->plural('accounts.archive.lead', $attached);
    }

    /**
     * Il modulo dei sei campi, uguale per creare e riscrivere.
     *
     * @param array{id: string, action: string, submit: string, submitting: string, secondary: array{label: string, path: string}|null, hidden: array<string, string>} $form
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function formFor(array $form, array $values, array $errors, string $prelude = ''): string
    {
        $id = $form['id'];
        $action = $form['action'];

        return Component::render(Component::FORM, [
            'id' => $id,
            'action' => $action,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->formKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => $form['hidden'],
            'summary' => $this->context->formSummary($id, $errors),

            'fields' => $prelude . Component::fields($this->fieldsFor($id, $action, $values, $errors), $this->context->text('field.optional')),
            'submit' => $form['submit'],
            'submitting' => $form['submitting'],
            'secondary' => $form['secondary'],
            'danger' => false,

            'guard' => true,
            'live' => null,
        ]);
    }

    /**
     * I sei campi con valore ed errore. Tipo, tastiera e limite vengono dallo schema dell'invio.
     *
     * @param string $path
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fieldsFor(string $form, string $path, array $values, array $errors): array
    {
        $field = function (string $name, array $extra = []) use ($form, $path, $values, $errors): array {
            $error = $errors[$name] ?? null;

            return [Component::FIELD, $extra + $this->context->attributesFor($path, $name) + [
                'id' => $form . '-' . $name,
                'name' => $name,
                'label' => $this->context->text('accounts.field.' . $name . '.label'),
                'value' => $values[$name] ?? '',
                'hint' => $this->context->text('accounts.field.' . $name . '.hint'),
                'error' => $error === null ? null : $this->context->text($error),
                'required' => true,
                'disabled' => false,
                'options' => [],
            ]];
        };

        return [
            $field(self::NAME_FIELD),
            $field(self::BALANCE_FIELD, ['money' => true]),
            $field(self::CURRENCY_FIELD),
            $field(self::LIQUIDITY_FIELD, [
                'options' => array_merge(
                    [['value' => '', 'label' => $this->context->text('accounts.field.liquidity.choose')]],
                    array_map(
                        fn (string $choice): array => [
                            'value' => $choice,
                            'label' => $this->context->text('accounts.liquidity.' . $choice),
                        ],
                        Liquidity::CHOICES,
                    ),
                ),
            ]),
            $this->context->glossary('liquidAccount'),
            $field(self::TYPE_FIELD, [
                'required' => false,
            ]),
            $field(self::POSITION_FIELD),
        ];
    }

    /**
     * I due modi di guardare l'elenco e quello attivo.
     *
     * @return list<array{label: string, path: string, current: bool}>
     */
    private function filters(array $view): array
    {
        return [
            [
                'label' => $this->context->text('accounts.filter.open'),
                'path' => $this->listPath(['archived' => false] + $view, null),
                'current' => !$view['archived'],
            ],
            [
                'label' => $this->context->text('accounts.filter.archived'),
                'path' => $this->listPath(['archived' => true] + $view, null),
                'current' => $view['archived'],
            ],
        ];
    }

    /**
     * La vista dell'elenco letta da una stringa di ricerca.
     *
     * @param Closure(string): ?string $query
     * @return array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>}
     */
    private function viewFrom(Closure $query): array
    {
        return $this->shape($query)->read() + ['archived' => $query(Routes::FILTER) === Routes::FILTER_ARCHIVED];
    }

    /** Le viste salvate di questo elenco. */
    private function savedViews(): SavedViewForms
    {
        return new SavedViewForms(
            $this->context,
            SavedView::SCREEN_ACCOUNTS,
            Routes::ACCOUNTS,
            fn (Closure $query): string => $this->listPath($this->viewFrom($query), null),
        );
    }

    /** La forma della vista: nomi di ordinamento, ordine di partenza e colonne facoltative. */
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
            AccountStore::serves(...),
        );
    }

    /**
     * La vista di partenza di una metà dell'elenco.
     *
     * @return array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>}
     */
    private function plainView(bool $archived): array
    {
        return ['archived' => $archived, 'sort' => self::DEFAULT_SORT, 'rows' => null, 'columns' => null];
    }

    /**
     * Le colonne su cui si ordina, con l'etichetta e il verso di partenza.
     *
     * @param list<string> $shown
     * @return array<string, array{label: string, descendingFirst: bool}>
     */
    private function sortable(array $shown): array
    {
        $sortable = [
            Routes::SORT_BALANCE => ['label' => $this->context->text('accounts.column.balance'), 'descendingFirst' => true],
        ];

        if (in_array(Routes::COLUMN_POSITION, $shown, true)) {
            $sortable[Routes::SORT_POSITION] = [
                'label' => $this->context->text(self::COLUMN_LABELS[Routes::COLUMN_POSITION]),
                'descendingFirst' => false,
            ];
        }

        return $sortable;
    }

    /**
     * L'indirizzo della prima pagina di una vista.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function pathOf(array $view): string
    {
        return $this->listPath($view, null);
    }

    /**
     * L'indirizzo di una vista. Quello che vale come partenza non si scrive.
     *
     * @param array{archived: bool, sort: list<array{key: string, descending: bool}>, rows: ?int, columns: ?list<string>} $view
     */
    private function listPath(array $view, ?string $cursor): string
    {
        $query = [];

        if ($view['archived']) {
            $query[Routes::FILTER] = Routes::FILTER_ARCHIVED;
        }

        $query += $this->shape()->query($view);

        if ($cursor !== null) {
            $query[Routes::CURSOR] = $cursor;
        }

        return $query === [] ? Routes::ACCOUNTS : Routes::ACCOUNTS . '?' . http_build_query($query);
    }

    /** L'indirizzo della scheda di un conto, composto dalla tabella delle rotte. */
    private function accountPath(int $id, ?array $view = null): string
    {
        $path = Routes::ACCOUNTS . '/' . $id;

        if ($view === null) {
            return $path;
        }

        $list = $this->pathOf($view);
        $query = SavedView::queryOf($list);

        return $query === '' ? $path : $path . '?' . $query;
    }

    /** Il ritorno all'elenco dopo un invio, con l'esito. */
    private function backToList(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::ACCOUNTS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il ritorno alla scheda di un conto dopo un invio. */
    private function backToAccount(int $id, string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, $this->accountPath($id) . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il messaggio con l'esito di un invio, nel tono che l'esito richiede. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::CREATED => [Component::TONE_SUCCESS, 'notice.done', 'accounts.created'],
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'accounts.saved'],
            Routes::BALANCES_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'accounts.balances.saved'],
            Routes::ARCHIVED => [Component::TONE_SUCCESS, 'notice.done', 'accounts.archived'],
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'accounts.restored'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'accounts.full'],
            Routes::ELSEWHERE => [Component::TONE_WARNING, 'notice.attention', 'accounts.elsewhere'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return $this->toast(self::NOTICE_ID, $tone, $title, $this->context->text($text));
    }

    /** Il messaggio di un invio rifiutato per i campi. */
    private function refusal(): string
    {
        return $this->toast(
            self::NOTICE_ID,
            'danger',
            'notice.failed',
            $this->context->text('accounts.invalid'),
        );
    }

    /**
     * L'avviso sul limite, solo quando si avvicina o è finito.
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
                $this->limitText('accounts.limit.reached', $quota),
            );
        }

        if (!$quota['near']) {
            return null;
        }

        return $this->toast(
            null,
            'warning',
            'notice.attention',
            $this->limitText('accounts.limit.near', $quota),
        );
    }

    /** Un messaggio, reso dal componente. */
    private function toast(?string $id, string $tone, string $titleKey, string $text): string
    {
        return Component::render(Component::TOAST, [
            'id' => $id,
            'tone' => $tone,
            'title' => $this->context->text($titleKey),
            'text' => $text,
            'dismissible' => true,

            'transient' => $tone === 'success',
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /**
     * I valori del modulo vuoto. La valuta è già scritta, la disponibilità no.
     *
     * @return array<string, string>
     */
    private function blank(): array
    {
        return [
            self::NAME_FIELD => '',
            self::TYPE_FIELD => '',
            self::LIQUIDITY_FIELD => '',
            self::CURRENCY_FIELD => $this->currency(),
            self::BALANCE_FIELD => Money::write(0),
            self::POSITION_FIELD => '0',
        ];
    }

    /**
     * I valori di un conto, come li mostra il modulo.
     *
     * @param array<string, mixed> $account
     * @return array<string, string>
     */
    private function valuesOf(array $account): array
    {
        return [
            self::NAME_FIELD => (string) $account['name'],
            self::TYPE_FIELD => (string) $account['type'],
            self::LIQUIDITY_FIELD => Liquidity::choiceOf((int) $account['liquid']),
            self::CURRENCY_FIELD => (string) $account['currency'],
            self::BALANCE_FIELD => Money::write((int) $account['balance_cents']),
            self::POSITION_FIELD => (string) (int) $account['sort_order'],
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

        foreach (self::FIELDS as $name) {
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
            $errors[self::NAME_FIELD] = 'accounts.field.name.error';
        }

        $type = $submitted[self::TYPE_FIELD];

        if (!SafeText::isClean($type) || SafeText::length($type) > self::TYPE_MAX) {
            $errors[self::TYPE_FIELD] = 'accounts.field.type.error';
        }

        if (Liquidity::flagOf($submitted[self::LIQUIDITY_FIELD]) === null) {
            $errors[self::LIQUIDITY_FIELD] = 'accounts.field.liquidity.error';
        }
        if (Money::currency($submitted[self::CURRENCY_FIELD]) === null) {
            $errors[self::CURRENCY_FIELD] = 'accounts.field.currency.error';
        }

        $balance = Money::parse($submitted[self::BALANCE_FIELD]);

        if ($balance === null || $balance < -self::MAX_BALANCE_CENTS || $balance > self::MAX_BALANCE_CENTS) {
            $errors[self::BALANCE_FIELD] = 'accounts.field.balance.error';
        }

        if ($this->positionIn($submitted) === null) {
            $errors[self::POSITION_FIELD] = 'accounts.field.position.error';
        }

        return $errors;
    }

    /**
     * La posizione inviata, oppure null se la colonna non la accetta.
     *
     * @param array<string, string> $submitted
     */
    private function positionIn(array $submitted): ?int
    {
        $written = $submitted[self::POSITION_FIELD];

        if (preg_match('/^[0-9]{1,' . self::POSITION_DIGITS . '}$/', $written) !== 1) {
            return null;
        }

        $position = (int) $written;

        return $position <= self::POSITION_MAX ? $position : null;
    }

    /** L'identificativo di un conto dal client. Uno non valido risponde come un conto che non esiste. */
    private function identifierIn(?string $value): int
    {
        if ($value === null || preg_match(Repository::IDENTIFIER_SHAPE, $value) !== 1) {
            throw new NotFoundError('Identificativo di conto non utilizzabile.');
        }

        return (int) $value;
    }

    /**
     * Il conto nominato dall'invio, oppure il rifiuto.
     *
     * @return array<string, mixed>
     */
    private function found(int $id): array
    {
        $account = $this->store()->find($id);

        if ($account === null) {
            throw new NotFoundError('Conto inesistente o di un altro proprietario.');
        }

        return $account;
    }

    /** L'identificativo dell'operazione dell'invio. Se manca o è deforme lo rifiuta il ricordo delle operazioni. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /** L'identificativo per il prossimo invio: dopo un rifiuto resta lo stesso, perché è lo stesso gesto. */
    private function formKey(): string
    {
        return $this->context->operationKey() ?? Idempotency::newKey();
    }

    /**
     * Quanti conti aperti stanno nei gruppi già letti.
     *
     * @param list<array{currency: string, liquid: int, accounts: int, balance: int}> $groups
     */
    private function countIn(array $groups): int
    {
        $counted = 0;

        foreach ($groups as $group) {
            $counted += (int) $group['accounts'];
        }

        return $counted;
    }

    /** La valuta scelta nelle impostazioni, oppure quella predefinita. */
    private function currency(): string
    {
        $settings = $this->context->settings();

        return $settings === null ? Money::DEFAULT_CURRENCY : $settings->currency();
    }

    /** Il deposito dei conti, legato allo spazio di chi chiede. */
    private function store(): AccountStore
    {
        return new AccountStore($this->context->database(), $this->membership());
    }

    /** Il deposito degli invii già eseguiti, che impedisce di eseguirne uno due volte. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** Chi sta guardando. Il controllo resta contro una rotta dichiarata male. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata dei conti raggiunta senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può cambiare quello che vede. Decide che cosa mostrare; la difesa sta nello strato dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::ACCOUNTS_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda. Senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata dei conti raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
