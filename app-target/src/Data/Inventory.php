<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Security\Membership;
use Wf\Security\Permissions;

/**
 * Tutti i dati di una persona, contati e letti in un solo posto per esportazione e chiusura del conto.
 *
 * Sessioni, codici di rientro e collegamenti restano fuori: sono segreti.
 */
final class Inventory extends WorkspaceRepository
{
    /** I conti. */
    public const ACCOUNTS = InventoryEntity::Accounts->value;

    /** I movimenti. */
    public const MOVEMENTS = InventoryEntity::Movements->value;

    /** Lo storico degli importi dei movimenti. */
    public const AMOUNTS = InventoryEntity::Amounts->value;

    /** Le etichette, come coppie movimento e parola. */
    public const LABELS = InventoryEntity::Labels->value;

    /** Gli obiettivi. */
    public const GOALS = InventoryEntity::Goals->value;

    /** Gli scenari. */
    public const SCENARIOS = InventoryEntity::Scenarios->value;

    /** I finanziamenti. */
    public const LOANS = InventoryEntity::Loans->value;

    /** Le fotografie quotidiane del patrimonio. */
    public const WEALTH = InventoryEntity::Wealth->value;

    /** Le viste salvate, che appartengono alla persona. */
    public const VIEWS = InventoryEntity::Views->value;

    /** I consensi dati. */
    public const CONSENTS = InventoryEntity::Consents->value;

    /** Le azioni registrate sul conto. */
    public const EVENTS = InventoryEntity::Events->value;

    /** Le entità in ordine di dipendenza, come nelle migrazioni. */
    public const ENTITIES = [
        self::ACCOUNTS,
        self::MOVEMENTS,
        self::LABELS,
        self::AMOUNTS,
        self::GOALS,
        self::SCENARIOS,
        self::LOANS,
        self::WEALTH,
        self::VIEWS,
        self::CONSENTS,
        self::EVENTS,
    ];

    /**
     * Le colonne di ogni entità, nell'ordine di uscita: elencate una per una, mai con l'asterisco.
     *
     * @var array<string, list<string>>
     */
    private const FIELDS = [
        self::ACCOUNTS => [
            'id', 'name', 'type', 'liquid', 'currency', 'balance_cents', 'sort_order',
            'archived_at', 'created_at',
        ],
        self::MOVEMENTS => [
            'id', 'account_id', 'loan_id', 'direction', 'name', 'amount_cents', 'frequency', 'charge_day',
            'charge_month', 'category_code', 'essential', 'status', 'starts_on', 'ends_on',
            'notes', 'deleted_at', 'created_at',
        ],
        self::LABELS => ['recurring_id', 'name'],
        self::AMOUNTS => ['id', 'recurring_id', 'amount_cents', 'valid_from', 'recorded_at'],
        self::GOALS => [
            'id', 'name', 'amount_cents', 'due_on', 'account_id', 'status', 'deleted_at', 'created_at',
        ],
        self::SCENARIOS => ['id', 'name', 'params_json', 'deleted_at', 'created_at'],
        self::LOANS => [
            'id', 'name', 'principal_cents', 'rate_bp', 'term_months', 'fees_cents',
            'starts_on', 'deleted_at', 'created_at',
        ],
        self::WEALTH => [
            'recorded_on', 'currency', 'total_cents', 'available_cents', 'net_cents', 'essential_cents',
            'needs_cents', 'recorded_at',
        ],
        self::VIEWS => ['id', 'screen', 'name', 'query', 'created_at', 'updated_at'],
        self::CONSENTS => ['id', 'purpose', 'document', 'channel', 'granted_at'],
        self::EVENTS => ['id', 'event', 'outcome', 'resource_id', 'correlation', 'created_at'],
    ];

    /**
     * L'origine di ogni entità e le chiavi del suo ordine, che fanno anche da segnalibro.
     *
     * @var array<string, array{prefix: string, from: string, keys: list<string>}>
     */
    private const SOURCES = [
        self::ACCOUNTS => [
            'prefix' => '',
            'from' => ' FROM wf_accounts_own WHERE workspace_id = :owner',
            'keys' => ['sort_order', 'id'],
        ],
        self::MOVEMENTS => [
            'prefix' => '',
            'from' => ' FROM wf_recurring_own WHERE workspace_id = :owner',
            'keys' => ['id'],
        ],
        self::LABELS => [
            'prefix' => 'x.',

            // Colonne omonime in due tabelle: si legge da una sottoquery,
            // e l'etichetta esce con il suo identificativo.
            'from' => ' FROM (SELECT rl.workspace_id, rl.recurring_id, rl.label_id, l.name'
                . ' FROM wf_recurring_labels_own rl JOIN wf_labels_own l ON l.id = rl.label_id) AS x'
                . ' WHERE x.workspace_id = :owner',
            'keys' => ['x.recurring_id', 'x.label_id'],
        ],
        self::AMOUNTS => [
            'prefix' => 'h.',
            'from' => ' FROM wf_amount_history_own h JOIN wf_recurring_own r ON r.id = h.recurring_id'
                . ' WHERE r.workspace_id = :owner',
            'keys' => ['h.recurring_id', 'h.id'],
        ],
        self::GOALS => [
            'prefix' => '',
            'from' => ' FROM wf_goals_own WHERE workspace_id = :owner',
            'keys' => ['id'],
        ],
        self::SCENARIOS => [
            'prefix' => '',
            'from' => ' FROM wf_scenarios_own WHERE workspace_id = :owner',
            'keys' => ['id'],
        ],
        self::LOANS => [
            'prefix' => '',
            'from' => ' FROM wf_loans_own WHERE workspace_id = :owner',
            'keys' => ['id'],
        ],
        self::WEALTH => [
            'prefix' => '',
            'from' => ' FROM wf_wealth_history_own WHERE workspace_id = :owner',

            // Una fotografia al giorno: il segnalibro è il giorno come numero.
            'keys' => ['TO_DAYS(recorded_on)'],
        ],
        self::VIEWS => [
            'prefix' => 'w.',
            'from' => ' FROM wf_saved_views w JOIN wf_memberships m ON m.user_id = w.user_id'
                . ' WHERE w.user_id = :person AND m.workspace_id = :owner',
            'keys' => ['w.id'],
        ],
        self::CONSENTS => [
            'prefix' => 'c.',
            'from' => ' FROM wf_consents c JOIN wf_memberships m ON m.user_id = c.user_id'
                . ' WHERE c.user_id = :person AND m.workspace_id = :owner',
            'keys' => ['c.id'],
        ],
        self::EVENTS => [
            'prefix' => 'v.',
            'from' => ' FROM wf_events v JOIN wf_memberships m ON m.user_id = v.user_id'
                . ' WHERE v.user_id = :person AND m.workspace_id = :owner',
            'keys' => ['v.id'],
        ],
    ];

    /** Il massimo di righe di un'entità in un'esportazione; il conteggio dei metadati resta quello vero. */
    public const MAX_ROWS = 100000;

    /**
     * Le istruzioni che contano ogni entità senza leggerla.
     *
     * @var array<string, string>
     */
    private const COUNTS = [
        self::ACCOUNTS => 'SELECT COUNT(*) AS total FROM wf_accounts_own WHERE workspace_id = :owner',
        self::MOVEMENTS => 'SELECT COUNT(*) AS total FROM wf_recurring_own WHERE workspace_id = :owner',
        self::AMOUNTS =>
            'SELECT COUNT(*) AS total FROM wf_amount_history_own h'
            . ' JOIN wf_recurring_own r ON r.id = h.recurring_id WHERE r.workspace_id = :owner',
        self::LABELS => 'SELECT COUNT(*) AS total FROM wf_recurring_labels_own WHERE workspace_id = :owner',
        self::GOALS => 'SELECT COUNT(*) AS total FROM wf_goals_own WHERE workspace_id = :owner',
        self::SCENARIOS => 'SELECT COUNT(*) AS total FROM wf_scenarios_own WHERE workspace_id = :owner',
        self::LOANS => 'SELECT COUNT(*) AS total FROM wf_loans_own WHERE workspace_id = :owner',
        self::WEALTH => 'SELECT COUNT(*) AS total FROM wf_wealth_history_own WHERE workspace_id = :owner',
        self::VIEWS => 'SELECT COUNT(*) AS total FROM wf_saved_views w'
            . ' JOIN wf_memberships m ON m.user_id = w.user_id'
            . ' WHERE w.user_id = :person AND m.workspace_id = :owner',
        self::CONSENTS => 'SELECT COUNT(*) AS total FROM wf_consents c'
            . ' JOIN wf_memberships m ON m.user_id = c.user_id'
            . ' WHERE c.user_id = :person AND m.workspace_id = :owner',
        self::EVENTS => 'SELECT COUNT(*) AS total FROM wf_events v'
            . ' JOIN wf_memberships m ON m.user_id = v.user_id'
            . ' WHERE v.user_id = :person AND m.workspace_id = :owner',
    ];

    /**
     * Le entità che appartengono alla persona e non allo spazio.
     *
     * @var list<string>
     */
    private const PERSONAL = [self::VIEWS, self::CONSENTS, self::EVENTS];

    /**
     * Quello che una persona si porta via in un file: tutto lo spazio se lo governa, altrimenti le cose sue.
     *
     * @return list<string>
     */
    public static function carriedBy(Membership $membership): array
    {
        return $membership->allows(Permissions::EXPORT_READ) ? self::ENTITIES : self::PERSONAL;
    }

    /**
     * Quello che sparisce quando una persona chiude il conto: tutto lo spazio se lo possiede, altrimenti le cose sue.
     *
     * @return list<string>
     */
    public static function lostBy(Membership $membership): array
    {
        return $membership->allows(Permissions::OWNERSHIP_WRITE) ? self::ENTITIES : self::PERSONAL;
    }

    /** Il permesso che serve per leggere un'entità: le cose della persona le legge lei, quelle dello spazio chi lo governa. */
    private static function permissionOf(string $entity): string
    {
        return in_array($entity, self::PERSONAL, true) ? Permissions::ACCOUNT_READ : Permissions::EXPORT_READ;
    }

    /**
     * Quante righe hanno le entità chieste.
     *
     * @param list<string> $entities
     * @return array<string, int>
     */
    public function counts(array $entities): array
    {
        $counts = [];

        foreach ($entities as $entity) {
            $this->permit(self::permissionOf($entity));

            $row = $this->first(self::COUNTS[$entity], $this->boundOf($entity));
            $counts[$entity] = $row === null ? 0 : (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Le colonne di un'entità, cioè l'intestazione. Pura.
     *
     * @return list<string>
     */
    public static function columnsOf(string $entity): array
    {
        return self::FIELDS[$entity] ?? [];
    }

    /** Quante righe si leggono per volta nell'esportazione progressiva. */
    public const CHUNK = 500;

    /**
     * Le righe di un'entità dopo il segnalibro, al più CHUNK, con il segnalibro successivo.
     *
     * @param list<int>|null $after il segnalibro precedente, null per la prima fetta
     * @return array{rows: list<array<string, mixed>>, next: list<int>|null}
     */
    public function chunk(string $entity, ?array $after): array
    {
        $this->permit(self::permissionOf($entity));

        $keys = self::SOURCES[$entity]['keys'];
        $columns = array_slice($keys, 0, -1);
        $identifier = $keys[count($keys) - 1];
        $params = $this->boundOf($entity) + ['limit' => self::CHUNK];
        $sql = 'SELECT ' . implode(', ', $this->selected($entity)) . self::SOURCES[$entity]['from'];

        if ($after !== null) {
            $sql .= ' AND ' . Keyset::after($columns, $identifier, false, $after, $params);
        }

        $rows = $this->many($sql . ' ORDER BY ' . Keyset::order($columns, $identifier, false) . ' LIMIT :limit', $params);
        $last = count($rows) === self::CHUNK ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null
                ? null
                : Keyset::bookmark(array_map(self::bare(...), $columns), self::bare($identifier), $last),
        ];
    }

    /**
     * Le colonne lette, con le chiavi del segnalibro che mancano.
     *
     * @return list<string>
     */
    private function selected(string $entity): array
    {
        $prefix = self::SOURCES[$entity]['prefix'];
        $columns = array_map(
            static fn (string $field): string => $prefix . $field,
            self::FIELDS[$entity],
        );

        foreach (self::SOURCES[$entity]['keys'] as $key) {
            if (!in_array($key, $columns, true)) {
                $columns[] = $key;
            }
        }

        return $columns;
    }

    /** Il nome della colonna senza il prefisso della tabella. */
    private static function bare(string $column): string
    {
        $dot = strrpos($column, '.');

        return $dot === false ? $column : substr($column, $dot + 1);
    }

    /**
     * I parametri in più di un'entità della persona.
     *
     * @return array<string, int>
     */
    private function boundOf(string $entity): array
    {
        return in_array($entity, self::PERSONAL, true) ? ['person' => $this->actorId()] : [];
    }

    /**
     * La riga della persona, senza password e secondo fattore.
     *
     * @return array{name: string, email: string, email_verified_at: ?string, active: int, created_at: ?string, password_changed_at: ?string, totp_confirmed_at: ?string, second_factor_waived_at: ?string}|null
     */
    public function person(): ?array
    {
        $this->permit(Permissions::ACCOUNT_READ);

        return $this->first(
            'SELECT u.name, u.email, u.email_verified_at, u.active, u.created_at,'
            . ' u.password_changed_at, u.totp_confirmed_at, u.second_factor_waived_at FROM wf_users u'
            . ' JOIN wf_memberships m ON m.user_id = u.id'
            . ' WHERE u.id = :person AND m.workspace_id = :owner LIMIT 1',
            ['person' => $this->actorId()],
        );
    }

    /**
     * Le impostazioni dello spazio e le preferenze della persona.
     *
     * @return array{net_income_cents: int, payments_per_year: int, inflation_bp: int, return_bp: int, emergency_fund_months: int, currency: string, created_at: string, updated_at: string, language: string, theme: string, max_sessions: int, after_save: string, board_order: string}|null
     */
    public function preferences(): ?array
    {
        $this->permit(Permissions::SETTINGS_READ);

        return $this->first(
            'SELECT s.net_income_cents, s.payments_per_year, s.inflation_bp, s.return_bp,'
            . ' s.emergency_fund_months, s.currency, s.created_at, s.updated_at,'
            . ' u.language, u.theme, u.max_sessions, u.after_save, u.board_order'
            . ' FROM wf_settings_own s'
            . ' JOIN wf_memberships m ON m.workspace_id = s.workspace_id'
            . ' JOIN wf_users u ON u.id = m.user_id'
            . ' WHERE s.workspace_id = :owner AND u.id = :person LIMIT 1',
            ['person' => $this->actorId()],
        );
    }
}
