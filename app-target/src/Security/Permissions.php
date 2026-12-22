<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;

/**
 * Chi può fare che cosa, dichiarato in un punto solo.
 *
 * Il resto dell'applicazione chiede se un permesso è concesso e non confronta mai il nome di un ruolo.
 */
final class Permissions
{
    /** Chi possiede i dati, li può cambiare e decide chi altro li possiede. */
    public const OWNER = Role::Owner->value;

    /** Chi ha la proprietà per un tempo: fa tutto, tranne decidere di chi è lo spazio. */
    public const DEPUTY = Role::Deputy->value;

    /** Chi li vede e non li tocca. */
    public const GUEST = Role::Guest->value;

    public const ACCOUNTS_READ = Permission::AccountsRead->value;
    public const ACCOUNTS_WRITE = Permission::AccountsWrite->value;
    public const RECURRING_READ = Permission::RecurringRead->value;
    public const RECURRING_WRITE = Permission::RecurringWrite->value;
    public const GOALS_READ = Permission::GoalsRead->value;
    public const GOALS_WRITE = Permission::GoalsWrite->value;
    public const SCENARIOS_READ = Permission::ScenariosRead->value;
    public const SCENARIOS_WRITE = Permission::ScenariosWrite->value;
    public const LOANS_READ = Permission::LoansRead->value;
    public const LOANS_WRITE = Permission::LoansWrite->value;

    /** I parametri del calcolo dello spazio: li legge anche l'ospite, li scrive solo il proprietario. */
    public const SETTINGS_READ = Permission::SettingsRead->value;
    public const SETTINGS_WRITE = Permission::SettingsWrite->value;

    /** L'esportazione di tutto lo spazio: solo per il proprietario. */
    public const EXPORT_READ = Permission::ExportRead->value;

    /** Il proprio conto: indirizzo, dispositivi e chiusura, per entrambi i ruoli. */
    public const ACCOUNT_READ = Permission::AccountRead->value;
    public const ACCOUNT_WRITE = Permission::AccountWrite->value;

    /** Chi sta nello spazio: lo vedono tutti, lo decide il proprietario. */
    public const MEMBERS_READ = Permission::MembersRead->value;
    public const MEMBERS_WRITE = Permission::MembersWrite->value;

    /** Le decisioni che restano a chi possiede lo spazio: dare e togliere la proprietà, e dare il secondo consenso. */
    public const OWNERSHIP_WRITE = Permission::OwnershipWrite->value;

    /** Le richieste che aspettano il consenso di un secondo proprietario. */
    public const APPROVALS_READ = Permission::ApprovalsRead->value;
    public const APPROVALS_WRITE = Permission::ApprovalsWrite->value;

    /** I ruoli che si danno a mano: il proprietario a tempo è un proprietario con una scadenza. */
    public const ASSIGNABLE = [self::OWNER, self::GUEST];

    /** Quello che fa chiunque governi lo spazio, con o senza una scadenza. */
    private const GOVERNING = [
        self::ACCOUNTS_READ,
        self::ACCOUNTS_WRITE,
        self::RECURRING_READ,
        self::RECURRING_WRITE,
        self::GOALS_READ,
        self::GOALS_WRITE,
        self::SCENARIOS_READ,
        self::SCENARIOS_WRITE,
        self::LOANS_READ,
        self::LOANS_WRITE,
        self::SETTINGS_READ,
        self::SETTINGS_WRITE,
        self::EXPORT_READ,
        self::ACCOUNT_READ,
        self::ACCOUNT_WRITE,
        self::MEMBERS_READ,
        self::MEMBERS_WRITE,
        self::APPROVALS_READ,
        self::APPROVALS_WRITE,
    ];

    /**
     * Il modello: ruolo verso permessi, in nessun'altra copia.
     *
     * @var array<string, list<string>>
     */
    public const MODEL = [
        self::OWNER => [...self::GOVERNING, self::OWNERSHIP_WRITE],
        self::DEPUTY => self::GOVERNING,
        self::GUEST => [
            self::ACCOUNTS_READ,
            self::RECURRING_READ,
            self::GOALS_READ,
            self::SCENARIOS_READ,
            self::LOANS_READ,
            self::SETTINGS_READ,
            self::ACCOUNT_READ,
            self::ACCOUNT_WRITE,
            self::MEMBERS_READ,
        ],
    ];

    /**
     * I ruoli che esistono.
     *
     * @return list<string>
     */
    public static function roles(): array
    {
        return array_keys(self::MODEL);
    }

    /**
     * I permessi di un ruolo; un ruolo sconosciuto è un difetto del codice.
     *
     * @return list<string>
     * @throws RuntimeException se il ruolo non è nel modello
     */
    public static function of(string $role): array
    {
        $granted = self::MODEL[$role] ?? null;

        if ($granted === null) {
            throw new RuntimeException('Ruolo non dichiarato nel modello dei permessi: ' . $role . '.');
        }

        return $granted;
    }

    /**
     * Se un ruolo concede un permesso.
     *
     * @throws RuntimeException se il ruolo non è nel modello
     */
    public static function allows(string $role, string $permission): bool
    {
        return in_array($permission, self::of($role), true);
    }

    /**
     * I ruoli che portano un permesso, nell'ordine del modello.
     *
     * @return list<string>
     */
    public static function holders(string $permission): array
    {
        $holders = [];

        foreach (self::MODEL as $role => $granted) {
            if (in_array($permission, $granted, true)) {
                $holders[] = $role;
            }
        }

        return $holders;
    }
}
