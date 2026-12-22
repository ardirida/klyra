<?php
declare(strict_types=1);

namespace Wf\Data;

use PDOException;
use Wf\Core\DependencyError;

/**
 * Cambia la password del database senza far cadere richieste.
 *
 * La nuova affianca la vecchia, si verifica con una connessione vera e solo dopo si toglie la vecchia.
 */
final class CredentialRotation
{
    /** I codici con cui il motore rifiuta le credenziali, diversi da un guasto. */
    public const REFUSED_STATE = '28000';
    public const REFUSED_CODE = '1045';

    /**
     * L'istruzione che aggiunge la password nuova tenendo valida la corrente.
     *
     * @throws DependencyError se la password non ha la forma attesa
     */
    public static function additionOf(string $account, string $secret): string
    {
        return 'ALTER USER ' . $account
            . ' IDENTIFIED BY \'' . SchemaCredential::checkedSecret($secret) . '\''
            . ' RETAIN CURRENT PASSWORD';
    }

    /** L'istruzione che toglie la password precedente. */
    public static function discardOf(string $account): string
    {
        return 'ALTER USER ' . $account . ' DISCARD OLD PASSWORD';
    }

    /**
     * Se queste credenziali vengono rifiutate, distinguendo il rifiuto da un database spento.
     *
     * @throws DependencyError se il database non risponde per un altro motivo
     */
    public static function refuses(string $dsn, string $user, string $secret, int $timeoutSeconds): bool
    {
        try {
            new Connection($dsn, $user, $secret, Database::options($timeoutSeconds));
        } catch (PDOException $failure) {
            $said = [(string) $failure->getCode(), (string) ($failure->errorInfo[1] ?? '')];

            if (in_array(self::REFUSED_STATE, $said, true) || in_array(self::REFUSED_CODE, $said, true)) {
                return true;
            }

            throw new DependencyError(
                'Il database non risponde: ' . $failure->getCode() . '.',
                previous: $failure,
            );
        }

        return false;
    }
}
