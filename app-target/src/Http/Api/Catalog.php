<?php
declare(strict_types=1);

namespace Wf\Http\Api;

use Wf\Core\Routes;
use Wf\Core\RouteSwitches;
use Wf\Security\ApiToken;

/**
 * Che cosa offre l'API pubblica, ricavato dalla tabella delle rotte. Funzioni pure.
 */
final class Catalog
{
    /** La versione che questa configurazione serve. */
    public const VERSION = 'v1';

    /**
     * Le versioni dell'API con il loro stato e la data di fine.
     *
     * @return list<array{name: string, status: string, sunset: ?string}>
     */
    public static function versions(): array
    {
        return [
            ['name' => self::VERSION, 'status' => 'active', 'sunset' => null],
        ];
    }

    /**
     * Gli ambiti dichiarati, con la risorsa a cui danno accesso.
     *
     * @return list<array{name: string, grants: string}>
     */
    public static function scopes(): array
    {
        return [
            ['name' => ApiToken::ACCOUNTS_READ, 'grants' => Routes::API_ACCOUNTS],
            ['name' => ApiToken::MOVEMENTS_READ, 'grants' => Routes::API_MOVEMENTS],
            ['name' => ApiToken::GOALS_READ, 'grants' => Routes::API_GOALS],
        ];
    }

    /**
     * Gli indirizzi dell'API con metodo, ambito ed eventuale fine, nell'ordine della tabella.
     *
     * @return list<array{method: string, path: string, scope: string, sunset: ?string}>
     */
    public static function endpoints(): array
    {
        $endpoints = [];

        foreach (Routes::table(RouteSwitches::standard()) as $route) {
            if (!Routes::isApi((string) $route['permission'])) {
                continue;
            }

            $sunset = $route['sunset'] ?? null;
            $endpoints[] = [
                'method' => (string) $route['method'],
                'path' => (string) $route['path'],
                'scope' => (string) ($route['scope'] ?? ''),
                'sunset' => is_string($sunset) && $sunset !== '' ? $sunset : null,
            ];
        }

        return $endpoints;
    }

    /** Per quanti giorni una versione superata resta in servizio. */
    public static function sunsetDays(): int
    {
        return Routes::API_SUNSET_DAYS;
    }
}
