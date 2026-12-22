<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOException;
use Wf\Core\DependencyError;

/**
 * L'identità che cambia lo schema, creata per il comando delle migrazioni e tolta alla fine.
 *
 * La password è casuale e resta solo in memoria; prima della revoca viste e funzioni passano a chi resta.
 */
final class SchemaCredential
{
    /** Il nome fisso dell'identità, così un giro successivo toglie i residui. */
    public const USER = 'wf_release_schema';

    /** I privilegi di una migrazione, e niente di più. */
    public const PRIVILEGES = 'SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX,'
        . ' CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, REFERENCES';

    /** Quanti byte casuali ha la password. */
    public const SECRET_BYTES = 32;

    /** Il codice del motore per un utente da togliere che non esiste. */
    private const MISSING_ACCOUNT = 1396;

    /** Le forme ammesse per utente, host, database e password: queste istruzioni non accettano parametri legati. */
    private const NAME_SHAPE = '/^[A-Za-z0-9_]{1,32}$/';
    private const HOST_SHAPE = '/^[A-Za-z0-9_.:%-]{1,255}$/';
    private const DATABASE_SHAPE = '/^[A-Za-z0-9_]{1,64}$/';
    private const SECRET_SHAPE = '/^[A-Za-z0-9_-]{22,255}$/';

    /** La clausola che nomina l'autore di una vista o di una funzione. */
    private const DEFINER_CLAUSE = '/\sDEFINER=`(?:[^`]|``)*`@`(?:[^`]|``)*`/';

    /** Una password casuale fatta di lettere, cifre, trattino e sottolineatura. */
    public static function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::SECRET_BYTES)), '+/', '-_'), '=');
    }

    /**
     * Il nome completo dell'identità, utente e host, dopo averli verificati.
     *
     * @throws DependencyError se una delle due parti non ha la forma attesa
     */
    public static function accountOf(string $user, string $host): string
    {
        if (preg_match(self::NAME_SHAPE, $user) !== 1) {
            throw new DependencyError('Nome di identità non ammesso per il database.');
        }

        if (preg_match(self::HOST_SHAPE, $host) !== 1) {
            throw new DependencyError('Nome di host non ammesso per il database.');
        }

        return "'" . $user . "'@'" . $host . "'";
    }

    /**
     * L'istruzione che crea l'identità.
     *
     * @throws DependencyError se la password non ha la forma attesa
     */
    public static function creationOf(string $account, string $secret): string
    {
        return 'CREATE USER ' . $account . ' IDENTIFIED BY \'' . self::checkedSecret($secret) . '\'';
    }

    /**
     * La password, verificata prima di entrare in un'istruzione.
     *
     * @throws DependencyError se non ha la forma attesa
     */
    public static function checkedSecret(string $secret): string
    {
        if (preg_match(self::SECRET_SHAPE, $secret) !== 1) {
            throw new DependencyError('Parola d\'accesso non ammessa per il database.');
        }

        return $secret;
    }

    /**
     * L'istruzione che concede i privilegi, solo sul database dell'applicazione.
     *
     * @throws DependencyError se il nome del database non ha la forma attesa
     */
    public static function grantOf(string $account, string $database): string
    {
        if (preg_match(self::DATABASE_SHAPE, $database) !== 1) {
            throw new DependencyError('Nome di database non ammesso.');
        }

        return 'GRANT ' . self::PRIVILEGES . ' ON `' . $database . '`.* TO ' . $account;
    }

    /** L'istruzione che toglie l'identità. */
    public static function removalOf(string $account): string
    {
        return 'DROP USER ' . $account;
    }

    /** La definizione di una vista riscritta senza autore e con CREATE OR REPLACE. */
    public static function handOverOf(string $definition): string
    {
        return (string) preg_replace('/^CREATE /', 'CREATE OR REPLACE ', self::withoutDefiner($definition), 1);
    }

    /** La definizione senza la clausola dell'autore, per la funzione. */
    public static function withoutDefiner(string $definition): string
    {
        return (string) preg_replace(self::DEFINER_CLAUSE, '', $definition, 1);
    }

    /** L'host da cui il database vede arrivare la connessione. */
    public static function hostSeenBy(PDO $minter): string
    {
        $asked = $minter->query('SELECT SUBSTRING_INDEX(USER(), \'@\', -1)');
        $seen = $asked === false ? false : $asked->fetchColumn();

        if (!is_string($seen) || $seen === '') {
            throw new DependencyError('Il database non dichiara da quale host arriva questa connessione.');
        }

        return $seen;
    }

    /**
     * Crea l'identità, dopo aver tolto i residui di un'esecuzione interrotta.
     *
     * @return array{account: string, secret: string, swept: bool}
     * @throws DependencyError se il database rifiuta di crearla
     */
    public static function mint(PDO $minter, string $database): array
    {
        $account = self::accountOf(self::USER, self::hostSeenBy($minter));
        $swept = self::sweep($minter, $account);
        $secret = self::secret();

        try {
            $minter->exec(self::creationOf($account, $secret));
            $minter->exec(self::grantOf($account, $database));
        } catch (PDOException $refused) {
            throw new DependencyError(
                'Identità di schema non coniata: ' . $refused->getMessage(),
                previous: $refused,
            );
        }

        return ['account' => $account, 'secret' => $secret, 'swept' => $swept];
    }

    /**
     * Toglie l'identità e dice se c'era.
     *
     * @throws DependencyError se il database rifiuta per un altro motivo
     */
    public static function sweep(PDO $minter, string $account): bool
    {
        try {
            $minter->exec(self::removalOf($account));

            return true;
        } catch (PDOException $refused) {
            if ((int) ($refused->errorInfo[1] ?? 0) === self::MISSING_ACCOUNT) {
                return false;
            }

            throw new DependencyError(
                'Identità di schema non tolta: ' . $refused->getMessage(),
                previous: $refused,
            );
        }
    }

    /**
     * Passa a chi conia le funzioni e le viste dell'identità effimera, in quest'ordine, e ne restituisce i nomi.
     *
     * @return list<string>
     */
    public static function handOver(PDO $minter, string $account, string $database): array
    {
        $definer = str_replace('\'', '', $account);
        $handed = [];

        foreach (self::routinesOf($minter, $database, $definer) as $routine) {
            $asked = $minter->query('SHOW CREATE ' . $routine['type'] . ' `' . self::objectOf($routine['name']) . '`');
            $shown = $asked === false ? false : $asked->fetch(PDO::FETCH_ASSOC);
            $definition = is_array($shown) ? (string) ($shown['Create ' . ucfirst(strtolower($routine['type']))] ?? '') : '';

            if ($definition === '') {
                throw new DependencyError('Definizione non leggibile per ' . $routine['name'] . '.');
            }

            $minter->exec('DROP ' . $routine['type'] . ' IF EXISTS `' . self::objectOf($routine['name']) . '`');
            $minter->exec(self::withoutDefiner($definition));
            $handed[] = $routine['name'];
        }

        foreach (self::viewsOf($minter, $database, $definer) as $view) {
            $asked = $minter->query('SHOW CREATE VIEW `' . self::objectOf($view) . '`');
            $shown = $asked === false ? false : $asked->fetch(PDO::FETCH_ASSOC);
            $definition = is_array($shown) ? (string) ($shown['Create View'] ?? '') : '';

            if ($definition === '') {
                throw new DependencyError('Definizione non leggibile per la vista ' . $view . '.');
            }

            $minter->exec(self::handOverOf($definition));
            $handed[] = $view;
        }

        return $handed;
    }

    /**
     * Il nome di un oggetto dello schema, verificato prima di entrare in un'istruzione.
     *
     * @throws DependencyError se il nome non ha la forma attesa
     */
    private static function objectOf(string $name): string
    {
        if (preg_match(self::DATABASE_SHAPE, $name) !== 1) {
            throw new DependencyError('Nome di oggetto dello schema non ammesso: ' . $name . '.');
        }

        return $name;
    }

    /**
     * Le viste create dall'identità.
     *
     * @return list<string>
     */
    private static function viewsOf(PDO $minter, string $database, string $definer): array
    {
        $ask = $minter->prepare(
            'SELECT table_name AS name FROM information_schema.views'
            . ' WHERE table_schema = ? AND definer = ? ORDER BY table_name',
        );
        $ask->execute([$database, $definer]);

        return array_map(static fn (array $row): string => (string) $row['name'], $ask->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Le funzioni e le procedure create dall'identità.
     *
     * @return list<array{name: string, type: string}>
     */
    private static function routinesOf(PDO $minter, string $database, string $definer): array
    {
        $ask = $minter->prepare(
            'SELECT routine_name AS name, routine_type AS type FROM information_schema.routines'
            . ' WHERE routine_schema = ? AND definer = ? ORDER BY routine_name',
        );
        $ask->execute([$database, $definer]);

        return array_map(
            static fn (array $row): array => [
                'name' => (string) $row['name'],
                'type' => strtoupper((string) $row['type']) === 'PROCEDURE' ? 'PROCEDURE' : 'FUNCTION',
            ],
            $ask->fetchAll(PDO::FETCH_ASSOC),
        );
    }
}
