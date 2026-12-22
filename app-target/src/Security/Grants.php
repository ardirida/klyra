<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Che cosa il database lascia fare all'utente dell'applicazione.
 *
 * Legge e scrive righe, ma non altera lo schema, non legge file e non concede privilegi.
 * Il registro delle azioni si accresce soltanto: il rifiuto lo dà il database.
 */
final class Grants
{
    /** La tabella che l'applicazione può solo accrescere. */
    public const AUDIT_TABLE = 'wf_events';

    /**
     * I privilegi che cambiano o tolgono una riga già scritta, compresa la facoltà di tutto.
     *
     * @var list<string>
     */
    public const MUTATING = [
        'ALL PRIVILEGES',
        'DELETE',
        'UPDATE',
    ];

    /**
     * I privilegi che l'utente dell'applicazione non deve avere, elencati per esclusione.
     *
     * @var list<string>
     */
    public const EXCESSIVE = [
        'ALL PRIVILEGES',
        'ALTER',
        'ALTER ROUTINE',
        'CREATE',
        'CREATE ROUTINE',
        'CREATE TABLESPACE',
        'CREATE USER',
        'CREATE VIEW',
        'DROP',
        'EVENT',
        'EXECUTE',
        'FILE',
        'GRANT OPTION',
        'PROCESS',
        'RELOAD',
        'SHUTDOWN',
        'SUPER',
        'TRIGGER',
    ];

    /**
     * I privilegi eccessivi delle concessioni, ordinati e senza ripetizioni; vuoto se il minimo è rispettato.
     *
     * @param list<string> $lines le righe di risposta del database
     * @return list<string>
     */
    public static function excessive(array $lines): array
    {
        $found = [];

        foreach ($lines as $line) {
            foreach (self::privileges($line) as $privilege) {
                if (in_array($privilege, self::EXCESSIVE, true)) {
                    $found[$privilege] = true;
                }
            }
        }

        $names = array_keys($found);
        sort($names);

        return $names;
    }

    /**
     * I privilegi che cambiano una riga già scritta nel registro delle azioni; nel dubbio si dichiara modificabile.
     *
     * @param list<string> $lines le righe di risposta del database
     * @return list<string>
     */
    public static function mutations(array $lines, string $database): array
    {
        $found = [];

        foreach ($lines as $line) {
            if (!self::reaches(self::scope($line), $database)) {
                continue;
            }

            foreach (self::privileges($line) as $privilege) {
                if (in_array($privilege, self::MUTATING, true)) {
                    $found[$privilege] = true;
                }
            }
        }

        $names = array_keys($found);
        sort($names);

        return $names;
    }

    /** L'ambito di una concessione, in maiuscolo e senza apici inversi; vuoto se non ne dichiara uno. */
    public static function scope(string $line): string
    {
        $normalised = strtoupper(trim($line));
        $at = strpos($normalised, ' ON ');

        if (!str_starts_with($normalised, 'GRANT ') || $at === false) {
            return '';
        }

        $rest = substr($normalised, $at + strlen(' ON '));
        $to = strpos($rest, ' TO ');

        if ($to !== false) {
            $rest = substr($rest, 0, $to);
        }

        $rest = trim(str_replace('`', '', $rest));

        foreach (['TABLE ', 'FUNCTION ', 'PROCEDURE '] as $kind) {
            if (str_starts_with($rest, $kind)) {
                return substr($rest, strlen($kind));
            }
        }

        return $rest;
    }

    /** Se l'ambito comprende il registro delle azioni: il confronto è per uguaglianza, mai per prefisso. */
    private static function reaches(string $scope, string $database): bool
    {
        if ($scope === '') {
            return false;
        }

        $owner = strtoupper(trim($database));

        return $scope === '*.*'
            || $scope === $owner . '.*'
            || $scope === $owner . '.' . strtoupper(self::AUDIT_TABLE);
    }

    /**
     * I privilegi di una concessione, in maiuscolo: la riga si taglia al primo ON.
     *
     * @return list<string>
     */
    public static function privileges(string $line): array
    {
        $normalised = strtoupper(trim($line));

        if (!str_starts_with($normalised, 'GRANT ')) {
            return [];
        }

        $withGrantOption = str_ends_with($normalised, 'WITH GRANT OPTION');
        $scope = strpos($normalised, ' ON ');
        $list = substr(
            $normalised,
            strlen('GRANT '),
            $scope === false ? null : $scope - strlen('GRANT '),
        );

        $privileges = [];

        foreach (explode(',', $list) as $piece) {
            $name = trim((string) preg_replace('/\(.*$/', '', $piece));

            if ($name !== '') {
                $privileges[] = $name;
            }
        }

        if ($withGrantOption) {
            $privileges[] = 'GRANT OPTION';
        }

        return $privileges;
    }
}
