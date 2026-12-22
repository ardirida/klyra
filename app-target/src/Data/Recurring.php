<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Core\ConflictError;
use Wf\Core\NotFoundError;
use Wf\Core\ValidationError;
use Wf\Domain\Budget;
use Wf\Domain\Frequency;
use Wf\Domain\Import;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Security\Fields;
use Wf\Security\Permissions;

/**
 * I movimenti che tornano a ogni periodo, in entrata e in uscita.
 *
 * Un movimento che smette di valere si sospende; la cancellazione serve per gli errori di inserimento.
 */
final class Recurring extends WorkspaceRepository
{
    /** Le colonne lette, con il prefisso della tabella; la nota cifrata resta fuori. */
    public const COLUMNS = 'r.id, r.public_id, r.account_id, r.direction, r.name, r.amount_cents,'
        . ' r.frequency, r.charge_day, r.charge_month, r.category_code, r.essential, r.status,'
        . ' r.starts_on, r.ends_on, r.created_at, r.updated_at, r.version';

    /** Le colonne dell'elenco, con quelle che servono al segnalibro. */
    public const LIST_COLUMNS = 'r.id, r.name, r.amount_cents, r.monthly_cents, r.frequency,'
        . ' r.charge_day, r.charge_month, r.category_code';

    /** Le colonne del totale della selezione, per periodicità. */
    public const TOTAL_COLUMNS = 'r.frequency, COUNT(*) AS movements, SUM(r.amount_cents) AS amount,'
        . ' SUM(r.monthly_cents) AS share';

    /** La tabella con il conto legato; un conto di un altro spazio dà un nome vuoto. */
    private const SOURCE = ' FROM wf_recurring_own r'
        . ' LEFT JOIN wf_accounts_own a ON a.id = r.account_id AND a.workspace_id = r.workspace_id';

    /** Gli stati di un movimento: attivo o sospeso. */
    public const ACTIVE = RecurringStatus::Active->value;
    public const PAUSED = RecurringStatus::Paused->value;

    /** @var list<string> */
    public const STATUSES = [self::ACTIVE, self::PAUSED];

    /**
     * Le chiavi di ordinamento dell'elenco e le loro colonne indicizzate.
     *
     * @var array<string, string>
     */
    public const SORTS = [
        self::SORT_AMOUNT => 'amount_cents',
        self::SORT_SHARE => 'monthly_cents',
    ];

    public const SORT_AMOUNT = RecurringSortKey::Amount->value;
    public const SORT_SHARE = RecurringSortKey::Share->value;

    /**
     * Le sequenze di ordinamento che un indice regge, con il nome dell'indice.
     *
     * @var list<array{keys: list<string>, index: string}>
     */
    public const SORT_SEQUENCES = [
        ['keys' => [self::SORT_AMOUNT], 'index' => 'idx_recurring_sort_amount'],
        ['keys' => [self::SORT_SHARE, self::SORT_AMOUNT], 'index' => 'idx_recurring_sort_share'],
    ];

    /** L'ordinamento predefinito: dal più caro. */
    public const SORT_DEFAULT = [['key' => self::SORT_AMOUNT, 'descending' => true]];

    /** I valori del segnalibro dello storico di un importo. */
    public const HISTORY_CURSOR_PARTS = 1;

    /** Quanti importi passati si leggono per giudicare l'ultimo. */
    public const RECENT_AMOUNTS = 12;

    /** Quante variazioni si leggono al massimo per la spesa mese per mese. */
    public const HISTORY_CAP = 10000;

    /**
     * L'elenco dei movimenti, una pagina per volta, nell'ordine chiesto.
     *
     * @param array{status?: ?string, direction?: ?string, label?: ?string} $filter una chiave assente o null non filtra
     * @param list<array{key: string, descending: bool}> $sort l'ordinamento, vuoto per il predefinito
     * @return array{rows: list<array{id: int, name: string, amount_cents: int, monthly_cents: ?int, frequency: string, charge_day: ?int, charge_month: ?int, category_code: string}>, next: string|null, size: int, reduced: bool}
     * @throws ValidationError se stato, direzione o ordinamento non esistono
     */
    public function page(?string $cursor, ?int $size, array $filter = [], array $sort = []): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $sort = $sort === [] ? self::SORT_DEFAULT : $sort;
        $descending = $sort[0]['descending'];
        $plain = array_map(
            static fn (string $key): string => self::SORTS[$key],
            Keyset::requireTail($sort, self::SORT_SEQUENCES),
        );
        $tail = array_map(static fn (string $column): string => 'r.' . $column, $plain);

        $limit = Page::size($size);
        $after = Page::decode($cursor, count($tail) + 1);
        $params = ['limit' => $limit + 1];

        $sql = 'SELECT ' . self::LIST_COLUMNS . ' FROM wf_recurring_own r'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL'
            . self::filterClause($filter['status'] ?? null, $filter['direction'] ?? null, $filter['label'] ?? null, $params);

        if ($after !== null) {
            $sql .= ' AND ' . Keyset::after($tail, 'r.id', $descending, $after, $params);
        }

        $sql .= ' ORDER BY ' . Keyset::order($tail, 'r.id', $descending) . ' LIMIT :limit';

        $rows = $this->many($sql, $params);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $last = $more ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null ? null : Page::encode(Keyset::bookmark($plain, 'id', $last)),
            'size' => $limit,
            'reduced' => Page::reduced($size),
        ];
    }

    /**
     * Quanti movimenti seleziona il filtro e il loro totale, per periodicità.
     *
     * Con un giorno conta solo quelli in vigore e non di esempio, come il quadro.
     *
     * @param ?string $today il giorno, nella forma del database, o null per tutti
     * @return list<array{frequency: string, movements: int, amount: int, share: int}>
     */
    public function totals(?string $status = null, ?string $direction = null, ?string $label = null, ?string $today = null): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $params = [];
        $current = '';

        if ($today !== null) {
            $current = ' AND r.sample = 0 AND ' . self::CURRENT;
            $params['current_from'] = $today;
            $params['current_to'] = $today;
        }

        $sql = 'SELECT ' . self::TOTAL_COLUMNS . ' FROM wf_recurring_own r'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL'
            . $current
            . self::filterClause($status, $direction, $label, $params)
            . ' GROUP BY r.frequency';
        $rows = $this->many($sql, $params);

        $totals = [];

        foreach ($rows as $row) {
            $totals[] = [
                'frequency' => (string) $row['frequency'],
                'movements' => (int) $row['movements'],
                'amount' => self::wholeCents($row['amount']),

                'share' => (int) $row['share'],
            ];
        }

        return $totals;
    }

    /**
     * Se un indice regge questo ordinamento. Pura.
     *
     * @param list<array{key: string, descending: bool}> $sort
     */
    public static function serves(array $sort): bool
    {
        return Keyset::tailFor($sort, self::SORT_SEQUENCES) !== null;
    }

    /**
     * I filtri dell'elenco da aggiungere alla condizione, gli stessi per elenco e totale.
     *
     * @param array<string, mixed> $params i parametri, a cui si aggiungono i nuovi
     * @throws ValidationError se lo stato o la direzione non esistono
     */
    private static function filterClause(
        ?string $status,
        ?string $direction,
        ?string $label,
        array &$params,
    ): string {
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            throw new ValidationError(['status'], 'Stato non previsto per un movimento ricorrente.');
        }

        if ($direction !== null && !in_array($direction, Movement::DIRECTIONS, true)) {
            throw new ValidationError(['direction'], 'Direzione non prevista per un movimento ricorrente.');
        }

        $sql = '';

        if ($status !== null) {
            $sql .= ' AND r.status = :status';
            $params['status'] = $status;
        }

        if ($direction !== null) {
            $sql .= ' AND r.direction = :direction';
            $params['direction'] = $direction;
        }

        if ($label !== null) {
            $sql .= ' AND EXISTS (SELECT 1 FROM wf_recurring_labels_own rl'
                . ' JOIN wf_labels_own l ON l.id = rl.label_id'
                . ' WHERE rl.workspace_id = r.workspace_id'
                . ' AND rl.recurring_id = r.id AND l.slug = :label)';
            $params['label'] = $label;
        }

        return $sql;
    }

    /** La condizione di un movimento in vigore nel giorno dato; i due segnaposto portano lo stesso giorno. */
    private const CURRENT = '(starts_on IS NULL OR starts_on <= :current_from) AND (ends_on IS NULL OR ends_on >= :current_to)';

    /**
     * I movimenti contati e sommati per direzione, stato, necessità, periodicità e vigenza.
     *
     * @param string $today il giorno, nella forma del database
     * @return list<array{outgoing: bool, active: bool, current: bool, essential: bool, frequency: string, movements: int, amount: int, share: int}>
     */
    public function monthlyGroups(string $today): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT direction, status, essential, frequency, ' . self::CURRENT . ' AS current, COUNT(*) AS movements,'
            . ' COALESCE(SUM(amount_cents), 0) AS amount,'
            . ' COALESCE(SUM(monthly_cents), 0) AS share FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL AND sample = 0'
            . ' GROUP BY direction, status, essential, frequency, current',
            ['current_from' => $today, 'current_to' => $today],
        );

        return array_map(
            static fn (array $row): array => [
                'outgoing' => (string) $row['direction'] === Movement::OUTGOING,
                'active' => (string) $row['status'] === self::ACTIVE,
                'current' => (int) $row['current'] === 1,
                'essential' => (int) $row['essential'] === 1,
                'frequency' => (string) $row['frequency'],
                'movements' => (int) $row['movements'],

                'amount' => self::wholeCents($row['amount']),

                'share' => (int) $row['share'],
            ],
            $rows,
        );
    }

    /**
     * Le uscite raggruppate per fascia, categoria, rinuncia, stato e periodicità.
     *
     * @param string $today il giorno, nella forma del database
     * @return list<array{bucket: string, category: string, essential: bool, active: bool, current: bool, frequency: string, movements: int, amount: int, share: int}>
     */
    public function bucketGroups(string $today): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT c.bucket, r.category_code, r.essential, r.status, r.frequency, ' . self::CURRENT . ' AS current,'
            . ' COUNT(*) AS movements, COALESCE(SUM(r.amount_cents), 0) AS amount,'
            . ' COALESCE(SUM(r.monthly_cents), 0) AS share FROM wf_recurring_own r'
            . ' JOIN wf_categories c ON c.code = r.category_code'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND r.sample = 0 AND r.direction = :outgoing'
            . ' GROUP BY c.bucket, r.category_code, r.essential, r.status, r.frequency, current',
            ['outgoing' => Movement::OUTGOING, 'current_from' => $today, 'current_to' => $today],
        );

        return array_map(
            static fn (array $row): array => [
                'bucket' => (string) $row['bucket'],
                'category' => (string) $row['category_code'],
                'essential' => (int) $row['essential'] === 1,
                'active' => (string) $row['status'] === self::ACTIVE,
                'current' => (int) $row['current'] === 1,
                'frequency' => (string) $row['frequency'],
                'movements' => (int) $row['movements'],
                'amount' => self::wholeCents($row['amount']),

                'share' => (int) $row['share'],
            ],
            $rows,
        );
    }

    /**
     * Le entrate attive e in vigore scritte dalla persona, per riconoscere un doppione dello stipendio.
     *
     * @param string $today il giorno, nella forma del database
     * @return list<array{id: int, name: string, amount: int, frequency: string}>
     */
    public function currentIncoming(string $today): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT id, name, amount_cents, frequency, distinct_from_salary FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL AND sample = 0 AND status = :active'
            . ' AND direction = :incoming AND ' . self::CURRENT
            . ' ORDER BY id LIMIT :limit',
            [
                'active' => self::ACTIVE,
                'incoming' => Movement::INCOMING,
                'current_from' => $today,
                'current_to' => $today,
                'limit' => 2 * Quota::RECURRING,
            ],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'amount' => (int) $row['amount_cents'],
                'frequency' => (string) $row['frequency'],
                'distinct' => (int) $row['distinct_from_salary'] === 1,
            ],
            $rows,
        );
    }

    /**
     * I movimenti attivi che cominciano o finiscono nei mesi a venire, che la proiezione guarda uno per uno.
     *
     * @param string $today il giorno, nella forma del database
     * @return list<array{outgoing: bool, share: int, startsOn: ?string, endsOn: ?string, category: string, bucket: string}>
     */
    public function changing(string $today): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT r.direction, r.monthly_cents, r.starts_on, r.ends_on, r.category_code, c.bucket'
            . ' FROM wf_recurring_own r JOIN wf_categories c ON c.code = r.category_code'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND r.sample = 0 AND r.status = :active'
            . ' AND (r.starts_on > :after OR r.ends_on >= :until)'
            . ' ORDER BY r.id LIMIT :limit',
            ['active' => self::ACTIVE, 'after' => $today, 'until' => $today, 'limit' => 2 * Quota::RECURRING],
        );

        return array_map(
            static fn (array $row): array => [
                'outgoing' => (string) $row['direction'] === Movement::OUTGOING,
                'share' => (int) $row['monthly_cents'],
                'startsOn' => $row['starts_on'] === null ? null : (string) $row['starts_on'],
                'endsOn' => $row['ends_on'] === null ? null : (string) $row['ends_on'],
                'category' => (string) $row['category_code'],
                'bucket' => (string) $row['bucket'],
            ],
            $rows,
        );
    }

    /**
     * I movimenti attivi di cui si sa calcolare la prossima data, e quanti restano fuori.
     *
     * @return array{rows: list<array{id: int, name: string, outgoing: bool, amount: int, frequency: string, day: int, month: ?int, category: string, startsOn: ?string, endsOn: ?string}>, unknown: int}
     */
    public function scheduled(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $datable = 'r.charge_day IS NOT NULL AND (r.frequency = :monthly OR r.charge_month IS NOT NULL)';

        $rows = $this->many(
            'SELECT r.id, r.name, r.direction, r.amount_cents, r.frequency, r.charge_day, r.charge_month,'
            . ' c.label AS category, r.starts_on, r.ends_on, (' . $datable . ') AS datable'
            . ' FROM wf_recurring_own r LEFT JOIN wf_categories c ON c.code = r.category_code'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND r.sample = 0'
            . ' AND r.status = :active'
            . ' LIMIT :limit',
            ['active' => self::ACTIVE, 'monthly' => Frequency::MONTHLY, 'limit' => 2 * Quota::RECURRING],
        );

        $dated = array_values(array_filter(
            $rows,
            static fn (array $row): bool => (int) $row['datable'] === 1
                && (!Frequency::needsYear((string) $row['frequency']) || $row['starts_on'] !== null),
        ));

        return [
            'rows' => array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'outgoing' => (string) $row['direction'] === Movement::OUTGOING,
                    'amount' => (int) $row['amount_cents'],
                    'frequency' => (string) $row['frequency'],
                    'day' => (int) $row['charge_day'],
                    'month' => $row['charge_month'] === null ? null : (int) $row['charge_month'],
                    'category' => (string) ($row['category'] ?? ''),
                    'startsOn' => $row['starts_on'] === null ? null : (string) $row['starts_on'],
                    'endsOn' => $row['ends_on'] === null ? null : (string) $row['ends_on'],
                ],
                $dated,
            ),
            'unknown' => count($rows) - count($dated),
        ];
    }

    /**
     * Le uscite attive e in vigore che tornano meno di una volta al mese, dalla quota più pesante.
     *
     * @param string $today il giorno, nella forma del database
     * @return list<array{id: int, name: string, amount: int, frequency: string, day: ?int, month: ?int, startsOn: ?string, endsOn: ?string}>
     */
    public function nonMonthlyOutgoing(string $today): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT id, name, amount_cents, frequency, charge_day, charge_month, starts_on, ends_on FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL AND sample = 0 AND status = :active'
            . ' AND direction = :outgoing AND frequency <> :monthly AND ' . self::CURRENT
            . ' ORDER BY monthly_cents DESC, id LIMIT :limit',
            [
                'active' => self::ACTIVE,
                'outgoing' => Movement::OUTGOING,
                'monthly' => Frequency::MONTHLY,
                'current_from' => $today,
                'current_to' => $today,
                'limit' => Quota::RECURRING,
            ],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'amount' => (int) $row['amount_cents'],
                'frequency' => (string) $row['frequency'],
                'day' => $row['charge_day'] === null ? null : (int) $row['charge_day'],
                'month' => $row['charge_month'] === null ? null : (int) $row['charge_month'],
                'startsOn' => $row['starts_on'] === null ? null : (string) $row['starts_on'],
                'endsOn' => $row['ends_on'] === null ? null : (string) $row['ends_on'],
            ],
            $rows,
        );
    }

    /**
     * I movimenti per l'interfaccia di programmazione, senza esempi e cestino.
     *
     * @return list<array{public_id: string, name: string, direction: string, amount_cents: int, frequency: string, category_code: string, essential: int}>
     */
    public function apiList(int $limit, ?string $direction = null): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $params = ['limit' => $limit];
        $clause = '';

        if ($direction !== null) {
            $clause = ' AND direction = :direction';
            $params['direction'] = $direction;
        }

        return $this->many(
            'SELECT public_id, name, direction, amount_cents, frequency, category_code, essential'
            . ' FROM wf_recurring_own WHERE workspace_id = :owner AND deleted_at IS NULL AND sample = 0' . $clause
            . ' ORDER BY created_at DESC, id DESC LIMIT :limit',
            $params,
        );
    }

    /**
     * I movimenti il cui nome comincia con il testo cercato, escluso il cestino.
     *
     * @param string $prefix il testo già pronto per il confronto, con il jolly in coda
     * @return list<array{id: int, name: string, amount_cents: int, direction: string, status: string}>
     */
    public function search(string $prefix, int $limit): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT id, name, amount_cents, direction, status FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL AND name LIKE :prefix ESCAPE CHAR(92)'
            . ' ORDER BY name, id LIMIT :limit',
            ['prefix' => $prefix, 'limit' => $limit],
        );

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'amount_cents' => (int) $row['amount_cents'],
                'direction' => (string) $row['direction'],
                'status' => (string) $row['status'],
            ],
            $rows,
        );
    }

    /**
     * Un movimento in qualunque stato, con la nota cifrata, o null; agli ospiti la nota non arriva.
     *
     * @return array{id: int, public_id: string, account_id: ?int, direction: string, name: string, amount_cents: int, frequency: string, charge_day: ?int, charge_month: ?int, category_code: string, essential: int, status: string, starts_on: ?string, ends_on: ?string, created_at: string, updated_at: string, version: int, notes?: ?string, account_name: ?string}|null
     */
    public function find(int $id): ?array
    {
        $this->permit(Permissions::RECURRING_READ);

        return $this->delivered(Fields::MOVEMENTS, $this->first(
            'SELECT ' . self::COLUMNS . ', r.notes, r.distinct_from_salary, a.name AS account_name' . self::SOURCE
            . ' WHERE r.workspace_id = :owner AND r.id = :id AND r.deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        ));
    }

    /** Quanti movimenti usano un conto, da dire prima di archiviarlo. */
    public function attachedTo(int $accountId): int
    {
        $this->permit(Permissions::RECURRING_READ);

        $row = $this->first(
            'SELECT COUNT(*) AS attached FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND account_id = :account AND deleted_at IS NULL',
            ['account' => $accountId],
        );

        return $row === null ? 0 : (int) $row['attached'];
    }

    /**
     * Lo storico degli importi di un movimento, dal più recente; per un movimento altrui è vuoto.
     *
     * @return array{rows: list<array{id: int, amount_cents: int, valid_from: string, recorded_at: string}>, next: string|null, size: int, reduced: bool}
     */
    public function history(int $id, ?string $cursor = null, ?int $size = null): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $limit = Page::size($size);
        $after = Page::decode($cursor, self::HISTORY_CURSOR_PARTS);
        $params = ['id' => $id, 'limit' => $limit + 1];

        $sql = 'SELECT h.id, h.amount_cents, h.valid_from, h.recorded_at'
            . ' FROM wf_amount_history_own h'
            . ' JOIN wf_recurring_own r ON r.id = h.recurring_id'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND h.recurring_id = :id';

        if ($after !== null) {
            $sql .= ' AND h.id < :afterId';
            $params['afterId'] = $after[0];
        }

        $sql .= ' ORDER BY h.id DESC LIMIT :limit';

        $rows = $this->many($sql, $params);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $last = $more ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null ? null : Page::encode([(int) $last['id']]),
            'size' => $limit,
            'reduced' => Page::reduced($size),
        ];
    }

    /**
     * Gli ultimi importi di un movimento, dal più vecchio.
     *
     * @return list<array{amount: int, from: string}>
     */
    public function recentAmounts(int $id): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT h.amount_cents, h.valid_from FROM wf_amount_history_own h'
            . ' JOIN wf_recurring_own r ON r.id = h.recurring_id'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND h.recurring_id = :id'
            . ' ORDER BY h.id DESC LIMIT :limit',
            ['id' => $id, 'limit' => self::RECENT_AMOUNTS],
        );

        return array_map(
            static fn (array $row): array => [
                'amount' => (int) $row['amount_cents'],
                'from' => (string) $row['valid_from'],
            ],
            array_reverse($rows),
        );
    }

    /**
     * La spesa delle uscite attive mese per mese, sommata dal database, senza i risparmi.
     *
     * Un movimento smette di pesare dal mese dopo la sua fine.
     *
     * @return array{rows: list<array{recurring: int, frequency: string, amount: int, from: string}>, complete: bool}
     */
    public function amountHistory(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $params = [
            'outgoing' => Movement::OUTGOING,
            'active' => self::ACTIVE,
            'savings' => Budget::SAVINGS,
            'endOwner' => $this->ownerId(),
            'endOutgoing' => Movement::OUTGOING,
            'endActive' => self::ACTIVE,
            'endSavings' => Budget::SAVINGS,
            'limit' => self::HISTORY_CAP + 1,
        ];
        $steps = '';
        $endSteps = '';

        foreach (array_keys(Frequency::STEP_MONTHS) as $index => $frequency) {
            $steps .= ' WHEN :frequency' . $index . ' THEN ' . Frequency::STEP_MONTHS[$frequency];
            $endSteps .= ' WHEN :endFrequency' . $index . ' THEN ' . Frequency::STEP_MONTHS[$frequency];
            $params['frequency' . $index] = $frequency;
            $params['endFrequency' . $index] = $frequency;
        }

        $rows = $this->many(self::amountHistorySql($steps, $endSteps), $params);

        return [
            'rows' => array_map(
                static fn (array $row): array => [
                    'recurring' => 0,
                    'frequency' => Frequency::MONTHLY,
                    'amount' => (int) $row['amount'],
                    'from' => (string) $row['valid_from'],
                ],
                array_slice($rows, 0, self::HISTORY_CAP),
            ),
            'complete' => count($rows) <= self::HISTORY_CAP,
        ];
    }

    /**
     * L'istruzione della spesa mese per mese. Pura.
     *
     * Ogni movimento con una fine porta una riga a zero dopo l'ultimo mese, che toglie la sua quota.
     *
     * @param string $steps i rami CASE della prima parte, con i segnaposto `:frequencyN`
     * @param string $endSteps i rami CASE della seconda parte, con i segnaposto `:endFrequencyN`
     */
    private static function amountHistorySql(string $steps, string $endSteps): string
    {
        return 'SELECT m.valid_from, m.amount FROM ('
            . ' SELECT c.month, MIN(c.valid_from) AS valid_from, SUM(SUM(c.delta)) OVER (ORDER BY c.month) AS amount'
            . ' FROM (SELECT YEAR(s.valid_from) * ' . Frequency::MONTHS . ' + MONTH(s.valid_from) - ' . Frequency::FIRST_MONTH . ' AS month,'
            . ' s.valid_from, s.share - COALESCE(LAG(s.share) OVER (PARTITION BY s.recurring_id ORDER BY s.valid_from, s.id), 0) AS delta'
            . ' FROM (SELECT t.recurring_id, t.valid_from, t.id,'
            . ' CAST((2 * t.amount_cents + t.step) DIV (2 * t.step) AS SIGNED) AS share'
            . ' FROM (SELECT h.recurring_id, GREATEST(h.valid_from, COALESCE(r.starts_on, h.valid_from)) AS valid_from, h.id,'
            . ' h.amount_cents, CASE r.frequency' . $steps . ' END AS step'
            . ' FROM wf_amount_history_own h'
            . ' JOIN wf_recurring_own r ON r.id = h.recurring_id'
            . ' LEFT JOIN wf_categories g ON g.code = r.category_code'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND r.sample = 0'
            . ' AND r.direction = :outgoing AND r.status = :active AND (g.bucket IS NULL OR g.bucket <> :savings)'
            . ' AND (r.ends_on IS NULL OR h.valid_from <= r.ends_on)'
            . ' UNION ALL SELECT r.id, DATE_ADD(LAST_DAY(r.ends_on), INTERVAL 1 DAY), 0, 0, CASE r.frequency' . $endSteps . ' END'
            . ' FROM wf_recurring_own r'
            . ' LEFT JOIN wf_categories g ON g.code = r.category_code'
            . ' WHERE r.workspace_id = :endOwner AND r.deleted_at IS NULL AND r.sample = 0'
            . ' AND r.direction = :endOutgoing AND r.status = :endActive AND (g.bucket IS NULL OR g.bucket <> :endSavings)'
            . ' AND r.ends_on IS NOT NULL) t) s) c'
            . ' GROUP BY c.month) m ORDER BY m.month LIMIT :limit';
    }

    /** L'importo di una riga dello storico del movimento, o null. */
    public function amountAt(int $id, int $historyId): ?int
    {
        $this->permit(Permissions::RECURRING_READ);

        $row = $this->first(
            'SELECT h.amount_cents FROM wf_amount_history_own h'
            . ' JOIN wf_recurring_own r ON r.id = h.recurring_id'
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL'
            . ' AND h.recurring_id = :id AND h.id = :history LIMIT 1',
            ['id' => $id, 'history' => $historyId],
        );

        return $row === null ? null : (int) $row['amount_cents'];
    }

    /** I valori dei campi facoltativi non dati. */
    private const FIELD_DEFAULTS = [
        'direction' => Movement::OUTGOING,
        'frequency' => 'monthly',
        'categoryCode' => Categories::DEFAULT_CODE,
        'essential' => 0,
        'distinctFromSalary' => 0,
        'accountId' => null,
        'loanId' => null,
        'chargeDay' => null,
        'chargeMonth' => null,
        'startsOn' => null,
        'endsOn' => null,
        'sealedNotes' => null,
    ];

    /**
     * Registra un movimento con la prima riga dello storico e ne restituisce l'identificativo.
     *
     * @param array{name: string, amountCents: int, validFrom: string, direction?: string, frequency?: string, categoryCode?: string, essential?: int, distinctFromSalary?: int, accountId?: ?int, loanId?: ?int, chargeDay?: ?int, chargeMonth?: ?int, startsOn?: ?string, endsOn?: ?string, sealedNotes?: ?string} $fields
     *        i campi mancanti valgono come in FIELD_DEFAULTS; `sealedNotes` è la nota già cifrata
     * @throws NotFoundError se il conto o il finanziamento non sono dello spazio
     * @throws ConflictError se il finanziamento ha già la sua rata
     */
    public function create(array $fields, bool $sample = false): int
    {
        $fields += self::FIELD_DEFAULTS;
        $this->permit(Permissions::RECURRING_WRITE);
        $this->requireKnownDirection($fields['direction']);
        $this->requireOwnedAccount($fields['accountId']);
        $this->requireOwnedLoan($fields['loanId']);
        $row = [
            'account' => $fields['accountId'],
            'loan' => $fields['loanId'],
            'direction' => $fields['direction'],
            'name' => $fields['name'],
            'amount' => $fields['amountCents'],
            'frequency' => $fields['frequency'],
            'day' => $fields['chargeDay'],
            'month' => $fields['chargeMonth'],
            'category' => $fields['categoryCode'],
            'essential' => $fields['essential'],
            'distinct' => $fields['distinctFromSalary'] === 1 ? 1 : 0,
            'startsOn' => $fields['startsOn'],
            'endsOn' => $fields['endsOn'],
            'notes' => $fields['sealedNotes'],
            'sample' => $sample ? 1 : 0,
        ];

        return $this->atomic(fn (): int => $this->inserted($row, $fields['amountCents'], $fields['validFrom']), true);
    }

    /**
     * L'uscita nata dalla rata di un finanziamento, cestino compreso, o null.
     *
     * @return array{id: int, name: string, deleted: bool, amount: int, frequency: string, endsOn: ?string}|null
     */
    public function forLoan(int $loanId): ?array
    {
        $this->permit(Permissions::RECURRING_READ);

        $row = $this->first(
            'SELECT id, name, deleted_at, amount_cents, frequency, ends_on FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND loan_id = :loan LIMIT 1',
            ['loan' => $loanId],
        );

        return $row === null ? null : [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'deleted' => $row['deleted_at'] !== null,
            'amount' => (int) $row['amount_cents'],
            'frequency' => (string) $row['frequency'],
            'endsOn' => $row['ends_on'] === null ? null : (string) $row['ends_on'],
        ];
    }

    /**
     * Rifiuta un finanziamento che non è dello spazio.
     *
     * @throws NotFoundError se il finanziamento non c'è, è nel cestino o è di un altro spazio
     */
    private function requireOwnedLoan(?int $loanId): void
    {
        if ($loanId === null) {
            return;
        }

        $loan = $this->first(
            'SELECT id FROM wf_loans_own WHERE workspace_id = :owner AND id = :loan AND deleted_at IS NULL LIMIT 1',
            ['loan' => $loanId],
        );

        if ($loan === null) {
            throw new NotFoundError('Finanziamento assente o di un altro proprietario.');
        }
    }

    /**
     * Inserisce un movimento e la prima riga del suo storico degli importi.
     *
     * @param array<string, int|string|null> $row i valori già controllati
     */
    private function inserted(array $row, int $amountCents, string $validFrom): int
    {
        $id = $this->add(
            'INSERT INTO wf_recurring_own (workspace_id, public_id, account_id, loan_id, direction, name,'
            . ' amount_cents, frequency, charge_day, charge_month, category_code, essential, distinct_from_salary,'
            . ' starts_on, ends_on, notes, sample)'
            . ' VALUES (:owner, :public, :account, :loan, :direction, :name, :amount, :frequency, :day,'
            . ' :month, :category, :essential, :distinct, :startsOn, :endsOn, :notes, :sample)',
            ['public' => $this->ids->next()] + $row,
        );

        $this->recordAmount($id, $amountCents, $validFrom);

        return $id;
    }

    /**
     * Riscrive un movimento e, se l'importo cambia, lo annota nello storico.
     *
     * @param array{name: string, amountCents: int, validFrom: string, direction?: string, frequency?: string, categoryCode?: string, essential?: int, accountId?: ?int, chargeDay?: ?int, chargeMonth?: ?int, startsOn?: ?string, endsOn?: ?string, sealedNotes?: ?string} $fields
     *        senza `sealedNotes` la nota resta, con null si toglie
     * @throws NotFoundError se il movimento o il conto non sono dello spazio
     * @throws ConflictError se il movimento è cambiato dopo la lettura
     */
    public function update(int $id, int $version, array $fields): void
    {
        $keepNotes = !array_key_exists('sealedNotes', $fields);
        $fields += self::FIELD_DEFAULTS;
        $this->permit(Permissions::RECURRING_WRITE);
        $this->requireKnownDirection($fields['direction']);
        $this->requireOwnedAccount($fields['accountId']);
        $row = [
            'id' => $id,
            'account' => $fields['accountId'],
            'direction' => $fields['direction'],
            'name' => $fields['name'],
            'amount' => $fields['amountCents'],
            'frequency' => $fields['frequency'],
            'day' => $fields['chargeDay'],
            'month' => $fields['chargeMonth'],
            'category' => $fields['categoryCode'],
            'essential' => $fields['essential'],
            'startsOn' => $fields['startsOn'],
            'endsOn' => $fields['endsOn'],
            'keepNotes' => $keepNotes ? 1 : 0,
            'notes' => $fields['sealedNotes'],
        ];
        $amountCents = $fields['amountCents'];
        $validFrom = $fields['validFrom'];

        $this->atomic(function () use ($row, $version, $amountCents, $validFrom): void {
            $this->revised($row, $version, $amountCents, $validFrom);
        }, true);
    }

    /**
     * Aggiorna un movimento e, se l'importo è cambiato, aggiunge una riga allo storico.
     *
     * @param array<string, int|string|null> $row i valori della riga, con l'identificativo
     * @throws NotFoundError se il movimento non è dello spazio
     * @throws ConflictError se il movimento è cambiato dopo la lettura
     */
    private function revised(array $row, int $version, int $amountCents, string $validFrom): void
    {
        $before = $this->first(
            'SELECT amount_cents FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL FOR UPDATE',
            ['id' => $row['id']],
        );

        if ($before === null) {
            throw new NotFoundError('Movimento assente o di un altro proprietario.');
        }

        $this->revise(
            'UPDATE wf_recurring_own SET account_id = :account, direction = :direction, name = :name,'
            . ' amount_cents = :amount, frequency = :frequency, charge_day = :day,'
            . ' charge_month = :month, category_code = :category, essential = :essential,'
            . ' starts_on = :startsOn, ends_on = :endsOn, notes = IF(:keepNotes = 1, notes, :notes),'
            . ' version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            $row,
            $version,
            fn (): ?int => $this->versionOf($row['id']),
        );

        if ((int) $before['amount_cents'] !== $amountCents) {
            $this->recordAmount($row['id'], $amountCents, $validFrom);
        }
    }

    /**
     * Sospende un movimento o lo rimette in vigore.
     *
     * @throws ValidationError se lo stato non esiste
     * @throws NotFoundError se il movimento non è dello spazio
     * @throws ConflictError se il movimento è cambiato o è già in quello stato
     */
    public function setStatus(int $id, int $version, string $status): void
    {
        $this->permit(Permissions::RECURRING_WRITE);

        if (!in_array($status, self::STATUSES, true)) {
            throw new ValidationError(['status'], 'Stato non previsto per un movimento ricorrente.');
        }

        $this->revise(
            'UPDATE wf_recurring_own SET status = :status, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version'
            . ' AND deleted_at IS NULL AND status <> :current',
            ['id' => $id, 'status' => $status, 'current' => $status],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Dichiara una spesa essenziale o rinunciabile.
     *
     * @param int $essential 1 se non si può togliere, 0 se si può
     * @throws ValidationError se il valore non è 0 o 1
     * @throws NotFoundError se il movimento non è dello spazio
     * @throws ConflictError se il movimento è cambiato o è già così
     */
    public function setEssential(int $id, int $version, int $essential): void
    {
        $this->permit(Permissions::RECURRING_WRITE);

        if ($essential !== 0 && $essential !== 1) {
            throw new ValidationError(['essential'], 'Valore non previsto per una spesa essenziale.');
        }

        $this->revise(
            'UPDATE wf_recurring_own SET essential = :essential, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version'
            . ' AND deleted_at IS NULL AND essential <> :current',
            ['id' => $id, 'essential' => $essential, 'current' => $essential],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Ricorda che un'entrata non è lo stipendio delle impostazioni.
     *
     * @throws NotFoundError se il movimento non è dello spazio o non è un'entrata
     * @throws ConflictError se il movimento è cambiato dopo la lettura
     */
    public function setDistinctFromSalary(int $id, int $version): void
    {
        $this->permit(Permissions::RECURRING_WRITE);

        $this->revise(
            'UPDATE wf_recurring_own SET distinct_from_salary = 1, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version'
            . ' AND deleted_at IS NULL AND direction = :incoming AND distinct_from_salary = 0',
            ['id' => $id, 'incoming' => Movement::INCOMING],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * Manda un movimento nel cestino; lo storico resta attaccato.
     *
     * @param string $moment l'istante di cancellazione, in UTC
     * @throws NotFoundError se il movimento non è dello spazio
     * @throws ConflictError se il movimento è cambiato dopo la lettura
     */
    public function delete(int $id, int $version, string $moment): void
    {
        $this->permit(Permissions::RECURRING_WRITE);

        $this->revise(
            'UPDATE wf_recurring_own SET deleted_at = :moment, version = version + 1'
            . ' WHERE workspace_id = :owner AND id = :id AND version = :version AND deleted_at IS NULL',
            ['id' => $id, 'moment' => $moment],
            $version,
            fn (): ?int => $this->versionOf($id),
        );
    }

    /**
     * I movimenti attivi con il nome del conto, per il file da scaricare, senza pagine.
     *
     * @return list<array{id: int, public_id: string, account_id: ?int, direction: string, name: string, amount_cents: int, frequency: string, charge_day: ?int, charge_month: ?int, category_code: string, essential: int, status: string, starts_on: ?string, ends_on: ?string, created_at: string, updated_at: string, version: int, account_name: ?string}>
     */
    public function forExport(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        return $this->many(
            'SELECT ' . self::COLUMNS . ', a.name AS account_name' . self::SOURCE
            . ' WHERE r.workspace_id = :owner AND r.deleted_at IS NULL AND r.status = :active'
            . ' ORDER BY r.id LIMIT :limit',
            ['active' => self::ACTIVE, 'limit' => Quota::RECURRING],
        );
    }

    /**
     * I nomi dei movimenti, senza maiuscole, con il movimento e quanti lo portano: serve all'importazione.
     *
     * @return array<string, array{id: int, version: int, total: int}>
     */
    public function takenNames(): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT id, name, version FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND deleted_at IS NULL ORDER BY id LIMIT :limit',
            ['limit' => 2 * Quota::RECURRING],
        );

        $taken = [];

        foreach ($rows as $row) {
            $key = mb_strtolower(trim((string) $row['name']));

            if (isset($taken[$key])) {
                $taken[$key]['total']++;

                continue;
            }

            $taken[$key] = [
                'id' => (int) $row['id'],
                'version' => (int) $row['version'],
                'total' => 1,
            ];
        }

        return $taken;
    }

    /**
     * I movimenti dello stesso verso, con le colonne su cui si misura la somiglianza, in ordine di inserimento.
     *
     * @return list<array{id: int, name: string, amount: int, account: ?int, frequency: string, direction: string}>
     */
    public function comparable(string $direction): array
    {
        $this->permit(Permissions::RECURRING_READ);

        $rows = $this->many(
            'SELECT id, name, amount_cents, account_id, frequency FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND direction = :side AND deleted_at IS NULL'
            . ' ORDER BY id LIMIT :limit',
            ['side' => $direction, 'limit' => 2 * Quota::RECURRING],
        );

        $movements = [];

        foreach ($rows as $row) {
            $movements[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'amount' => (int) $row['amount_cents'],
                'account' => $row['account_id'] === null ? null : (int) $row['account_id'],
                'frequency' => (string) $row['frequency'],
                'direction' => $direction,
            ];
        }

        return $movements;
    }

    /**
     * Scrive le righe di un'importazione in una transazione: tutte o nessuna.
     *
     * @param list<array{id: int|null, version: int|null, values: array<string, mixed>}> $operations
     * @param string $validFrom la data da cui valgono gli importi
     * @return array{added: int, updated: int}
     */
    public function importAll(array $operations, string $validFrom): array
    {
        $this->permit(Permissions::RECURRING_WRITE);

        return $this->atomic(function () use ($operations, $validFrom): array {
            $added = 0;
            $updated = 0;

            foreach ($operations as $operation) {
                if ($this->importRow($operation, $validFrom)) {
                    $added++;
                } else {
                    $updated++;
                }
            }

            return ['added' => $added, 'updated' => $updated];
        }, true);
    }

    /**
     * Una riga dell'importazione: crea o riscrive il movimento; vero se l'ha creato.
     *
     * @param array{id: int|null, version: int|null, values: array<string, mixed>} $operation
     */
    private function importRow(array $operation, string $validFrom): bool
    {
        $values = $operation['values'];
        $id = $operation['id'];

        if ($id === null) {
            $this->create(
                [
                    'name' => (string) $values[Import::NAME],
                    'amountCents' => (int) $values[Import::AMOUNT],
                    'validFrom' => $validFrom,
                    'direction' => (string) $values[Import::DIRECTION],
                    'frequency' => (string) $values[Import::FREQUENCY],
                    'categoryCode' => (string) $values[Import::CATEGORY],
                    'essential' => (int) $values[Import::ESSENTIAL],
                    'accountId' => $values[Import::ACCOUNT],
                    'chargeDay' => $values[Import::CHARGE_DAY],
                    'chargeMonth' => $values[Import::CHARGE_MONTH],
                    'startsOn' => $values[Import::STARTS_ON],
                    'endsOn' => $values[Import::ENDS_ON],
                ],
            );

            return true;
        }

        $this->update(
            $id,
            (int) $operation['version'],
            [
                'name' => (string) $values[Import::NAME],
                'amountCents' => (int) $values[Import::AMOUNT],
                'validFrom' => $validFrom,
                'direction' => (string) $values[Import::DIRECTION],
                'frequency' => (string) $values[Import::FREQUENCY],
                'categoryCode' => (string) $values[Import::CATEGORY],
                'essential' => (int) $values[Import::ESSENTIAL],
                'accountId' => $values[Import::ACCOUNT],
                'chargeDay' => $values[Import::CHARGE_DAY],
                'chargeMonth' => $values[Import::CHARGE_MONTH],
                'startsOn' => $values[Import::STARTS_ON],
                'endsOn' => $values[Import::ENDS_ON],
            ],
        );

        return false;
    }

    /** La revisione attuale del movimento, o null se non c'è. */
    private function versionOf(int $id): ?int
    {
        $row = $this->first(
            'SELECT version FROM wf_recurring_own'
            . ' WHERE workspace_id = :owner AND id = :id AND deleted_at IS NULL LIMIT 1',
            ['id' => $id],
        );

        return $row === null ? null : (int) $row['version'];
    }

    /**
     * Annota un importo nello storico; lo spazio viene dalla riga del movimento.
     *
     * @throws NotFoundError se il movimento non è dello spazio
     */
    private function recordAmount(int $id, int $amountCents, string $validFrom): void
    {
        $this->change(
            'INSERT INTO wf_amount_history_own (recurring_id, amount_cents, valid_from, workspace_id)'
            . ' SELECT r.id, :amount, :validFrom, r.workspace_id FROM wf_recurring_own r'
            . ' WHERE r.workspace_id = :owner AND r.id = :id AND r.deleted_at IS NULL',
            ['id' => $id, 'amount' => $amountCents, 'validFrom' => $validFrom],
        );
    }

    /**
     * Verifica che la direzione sia una delle due ammesse.
     *
     * @throws ValidationError se la direzione non è ammessa
     */
    private function requireKnownDirection(string $direction): void
    {
        if (!in_array($direction, Movement::DIRECTIONS, true)) {
            throw new ValidationError(['direction'], 'Direzione non prevista per un movimento ricorrente.');
        }
    }

    /**
     * Un movimento cercato per identificativo pubblico, o null.
     *
     * @return array{id: int, public_id: string, account_id: ?int, direction: string, name: string, amount_cents: int, frequency: string, charge_day: ?int, charge_month: ?int, category_code: string, essential: int, status: string, starts_on: ?string, ends_on: ?string, created_at: string, updated_at: string, version: int, notes?: ?string, account_name: ?string}|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        $this->permit(Permissions::RECURRING_READ);

        if (!PublicId::valid($publicId)) {
            return null;
        }

        return $this->delivered(Fields::MOVEMENTS, $this->first(
            'SELECT ' . self::COLUMNS . ', r.notes, a.name AS account_name' . self::SOURCE
            . ' WHERE r.workspace_id = :owner AND r.public_id = :public AND r.deleted_at IS NULL LIMIT 1',
            ['public' => $publicId],
        ));
    }
}
