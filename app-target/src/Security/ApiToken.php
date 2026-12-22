<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\Routes;

/**
 * La chiave con cui un cliente chiama l'API: valore, impronta e ambiti di sola lettura.
 *
 * Il valore si mostra una volta sola; in tabella resta solo l'impronta.
 */
final class ApiToken
{
    /** Il prefisso che rende la chiave riconoscibile. */
    public const PREFIX = 'klyra_';

    /** Byte casuali del valore, oltre al prefisso. */
    public const RANDOM_BYTES = 24;

    /** Gli ambiti: un permesso di lettura per risorsa. */
    public const ACCOUNTS_READ = Routes::API_SCOPE_ACCOUNTS;
    public const MOVEMENTS_READ = Routes::API_SCOPE_MOVEMENTS;
    public const GOALS_READ = Routes::API_SCOPE_GOALS;

    /** @var list<string> */
    public const SCOPES = [self::ACCOUNTS_READ, self::MOVEMENTS_READ, self::GOALS_READ];

    /** Lunghezza massima del nome della chiave. */
    public const NAME_MAX = 80;

    /**
     * Le durate ammesse, in giorni: la scadenza è obbligatoria e al massimo di un anno.
     *
     * @var list<int>
     */
    public const LIFETIMES_DAYS = [30, 90, 180, 365];

    /** La durata proposta: tre mesi. */
    public const DEFAULT_LIFETIME_DAYS = 90;

    /** Il contesto della derivazione dell'impronta. */
    private const CONTEXT = 'api-token';

    /** Un valore nuovo: prefisso e byte casuali in base64 per indirizzi. */
    public static function newToken(): string
    {
        return self::PREFIX . rtrim(strtr(base64_encode(random_bytes(self::RANDOM_BYTES)), '+/', '-_'), '=');
    }

    /** L'impronta con chiave: senza il segreto non si confrontano valori a caso con la tabella. */
    public static function fingerprint(string $token, string $key): string
    {
        return hash_hmac('sha256', self::CONTEXT . "\0" . $token, $key);
    }

    /** Se il valore ha la forma di una chiave, prima di cercarlo in tabella. */
    public static function looksValid(string $token): bool
    {
        return str_starts_with($token, self::PREFIX)
            && preg_match('/^[A-Za-z0-9_-]{20,80}$/', substr($token, strlen(self::PREFIX))) === 1;
    }

    /** Il valore dentro «Bearer x», oppure null; lo schema non distingue le maiuscole. */
    public static function presented(?string $header): ?string
    {
        if ($header === null) {
            return null;
        }

        $header = trim($header);

        if (preg_match('/^Bearer[ ]+(\S+)$/i', $header, $found) !== 1) {
            return null;
        }

        return self::looksValid($found[1]) ? $found[1] : null;
    }

    /**
     * Gli ambiti nella forma della tabella: separati da virgola, solo quelli dichiarati, senza doppioni.
     *
     * @param list<string> $scopes
     */
    public static function write(array $scopes): string
    {
        $kept = [];

        foreach (self::SCOPES as $scope) {
            if (in_array($scope, $scopes, true)) {
                $kept[] = $scope;
            }
        }

        return implode(',', $kept);
    }

    /**
     * Gli ambiti letti dalla tabella, solo quelli dichiarati.
     *
     * @return list<string>
     */
    public static function read(string $written): array
    {
        $kept = [];

        foreach (explode(',', $written) as $scope) {
            $scope = trim($scope);

            if (in_array($scope, self::SCOPES, true) && !in_array($scope, $kept, true)) {
                $kept[] = $scope;
            }
        }

        return $kept;
    }

    /**
     * Se gli ambiti concessi coprono quello che la chiamata chiede.
     *
     * @param list<string> $granted
     */
    public static function allows(array $granted, string $required): bool
    {
        return in_array($required, $granted, true);
    }

    /** Se la parola è uno dei permessi che una chiave può avere. */
    public static function known(string $scope): bool
    {
        return in_array($scope, self::SCOPES, true);
    }
}
