<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;

/**
 * Quali campi di una risorsa non arrivano a un ruolo, dichiarato in un punto solo.
 *
 * Il campo è tolto e non svuotato, così nessuna schermata lo stampa per sbaglio.
 */
final class Fields
{
    /** Le risorse con almeno un campo riservato. */
    public const MOVEMENTS = ReservedResource::Movements->value;
    public const MEMBERS = ReservedResource::Members->value;

    /** Il campo della nota di un movimento. */
    public const MOVEMENT_NOTES = 'notes';

    /** Il campo dell'indirizzo di un membro. */
    public const MEMBER_EMAIL = 'email';

    /**
     * Per risorsa e ruolo, i campi che il ruolo non riceve; chi governa lo spazio riceve tutto.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const HIDDEN = [
        self::MOVEMENTS => [
            Permissions::OWNER => [],
            Permissions::DEPUTY => [],
            Permissions::GUEST => [self::MOVEMENT_NOTES],
        ],
        self::MEMBERS => [
            Permissions::OWNER => [],
            Permissions::DEPUTY => [],
            Permissions::GUEST => [self::MEMBER_EMAIL],
        ],
    ];

    /**
     * I campi di una risorsa che un ruolo non riceve.
     *
     * @return list<string>
     * @throws RuntimeException se la risorsa non è dichiarata
     */
    public static function hidden(string $resource, string $role): array
    {
        return self::rolesOf($resource)[$role] ?? [];
    }

    /** Se un ruolo riceve un campo di una risorsa. */
    public static function visible(string $resource, string $role, string $field): bool
    {
        return !in_array($field, self::hidden($resource, $role), true);
    }

    /**
     * La riga senza i campi che il ruolo non riceve.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function strip(string $resource, string $role, array $row): array
    {
        foreach (self::hidden($resource, $role) as $field) {
            unset($row[$field]);
        }

        return $row;
    }

    /**
     * Per ogni ruolo, i campi di una risorsa che quel ruolo non vede.
     *
     * @return array<string, list<string>>
     * @throws RuntimeException se la risorsa non è dichiarata
     */
    private static function rolesOf(string $resource): array
    {
        $roles = self::HIDDEN[$resource] ?? null;

        if ($roles === null) {
            throw new RuntimeException('Risorsa senza campi dichiarati: ' . $resource . '.');
        }

        return $roles;
    }

    /**
     * Le risorse che hanno campi nascosti a qualcuno.
     *
     * @return list<string> le risorse dichiarate
     */
    public static function resources(): array
    {
        return array_keys(self::HIDDEN);
    }

    /**
     * I campi riservati di una risorsa, senza doppioni.
     *
     * @return list<string>
     */
    public static function reserved(string $resource): array
    {
        $fields = [];

        foreach (self::rolesOf($resource) as $hidden) {
            foreach ($hidden as $field) {
                $fields[$field] = true;
            }
        }

        return array_keys($fields);
    }
}
