<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use PDOException;
use Wf\Core\CircuitBreaker;
use Wf\Core\Config;
use Wf\Core\ConfigSchema;
use Wf\Core\DependencyError;
use Wf\Core\Logger;

/**
 * L'unico punto in cui nasce una connessione al database.
 *
 * Le opzioni stanno solo qui: una connessione con la preparazione emulata riaprirebbe l'iniezione.
 */
final class Database
{
    /** L'attesa predefinita sull'apertura, in secondi. */
    public const DEFAULT_TIMEOUT_SECONDS = 5;

    /** La destinazione delle scritture. */
    public static function writeTarget(Config $config): Destination
    {
        return new Destination(
            self::dsn($config->text(ConfigSchema::DB_HOST), $config->number(ConfigSchema::DB_PORT), $config->text(ConfigSchema::DB_NAME)),
            $config->text(ConfigSchema::DB_USER),
            $config->text(ConfigSchema::DB_PASSWORD),
            $config->number(ConfigSchema::DB_TIMEOUT_SECONDS),
            $config->number(ConfigSchema::APP_MAX_TIME_SECONDS),
        );
    }

    /** La destinazione delle letture, o null se non c'è una copia: gli altri valori sono quelli delle scritture. */
    public static function readTarget(Config $config): ?Destination
    {
        $host = $config->text(ConfigSchema::DB_READ_HOST);

        if ($host === '') {
            return null;
        }

        return new Destination(
            self::dsn($host, $config->number(ConfigSchema::DB_READ_PORT), $config->text(ConfigSchema::DB_NAME)),
            $config->text(ConfigSchema::DB_USER),
            $config->text(ConfigSchema::DB_PASSWORD),
            $config->number(ConfigSchema::DB_TIMEOUT_SECONDS),
            $config->number(ConfigSchema::APP_MAX_TIME_SECONDS),
        );
    }

    /** Il nome del database entra nel DSN: viene dalla configurazione, non da una richiesta. */
    public static function dsn(string $host, int $port, string $name): string
    {
        return 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';
    }

    /**
     * Apre una destinazione sotto il suo interruttore, senza mostrare il DSN negli errori.
     *
     * @throws DependencyError se la destinazione non risponde o l'interruttore è aperto
     */
    public static function reach(
        Destination $target,
        string $dependency,
        ?CircuitBreaker $breaker = null,
        ?Logger $logger = null,
    ): Connection {
        if ($breaker !== null && $breaker->broken($dependency)) {
            throw new DependencyError('Connessione al database non tentata: interruttore aperto.');
        }

        ini_set('mysqlnd.net_read_timeout', (string) $target->readTimeoutSeconds);

        try {
            $connection = new Connection(
                $target->dsn,
                $target->user,
                $target->password,
                self::options($target->timeoutSeconds, $target->readTimeoutSeconds),
                $logger,
            );
        } catch (PDOException $failure) {
            $breaker?->failed($dependency);

            throw new DependencyError('Connessione al database non riuscita: ' . $failure->getCode() . '.');
        }

        $breaker?->succeeded($dependency);

        return $connection;
    }

    /**
     * La destinazione delle scritture data per parti, per gli strumenti da riga di comando.
     *
     * @throws DependencyError se il database non risponde o l'interruttore è aperto
     */
    public static function open(
        string $dsn,
        string $user,
        string $password,
        int $timeoutSeconds,
        ?CircuitBreaker $breaker = null,
    ): Connection {
        return self::reach(
            new Destination($dsn, $user, $password, $timeoutSeconds),
            CircuitBreaker::DATABASE,
            $breaker,
        );
    }

    /**
     * Le opzioni della connessione: errori come eccezioni, istruzioni preparate dal server, tipi nativi.
     *
     * @param ?int $statementSeconds il tetto di una lettura sul server, null per nessuno
     * @return array<int, mixed>
     */
    public static function options(int $timeoutSeconds, ?int $statementSeconds = null): array
    {
        $session = "SET SESSION time_zone = '+00:00', transaction_isolation = 'REPEATABLE-READ'";

        if ($statementSeconds !== null && $statementSeconds > 0) {
            $session .= ', max_execution_time = ' . ($statementSeconds * 1000);
        }

        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_TIMEOUT => $timeoutSeconds,
            \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false,
            \Pdo\Mysql::ATTR_INIT_COMMAND => $session,
        ];
    }
}
