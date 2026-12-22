<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Core\Router;
use Wf\Core\Routes;

/**
 * Le pagine che il browser può preparare in anticipo.
 *
 * Preparare è una richiesta vera: entrano solo le rotte GET senza parametri, senza tetti di frequenza e senza
 * gettoni a uso singolo.
 */
final class Speculation
{
    /** Il tipo dell'elemento delle regole: dati, non uno script da eseguire. */
    public const TYPE = 'speculationrules';

    /** Si prepara quando il puntatore entra nel collegamento o il dito lo sfiora. */
    public const EAGERNESS = 'moderate';

    /**
     * Le regole pronte da stampare, oppure null se non c'è niente o chi guarda vuole consumare meno.
     *
     * @param list<string> $paths i percorsi del menu
     * @param list<array<string, mixed>> $table
     */
    public static function rules(array $paths, array $table, bool $reduced): ?string
    {
        if ($reduced) {
            return null;
        }

        $urls = [];

        foreach ($paths as $path) {
            if (!in_array($path, $urls, true) && self::prefetchable($path, $table)) {
                $urls[] = $path;
            }
        }

        if ($urls === []) {
            return null;
        }

        return (string) json_encode(
            [
                'prefetch' => [
                    [
                        'urls' => $urls,
                        'eagerness' => self::EAGERNESS,
                    ],
                ],
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );
    }

    /**
     * Se chiedere l'indirizzo in anticipo non cambia niente.
     *
     * @param list<array<string, mixed>> $table
     */
    public static function prefetchable(string $path, array $table): bool
    {
        if (str_contains($path, Router::PARAMETER)) {
            return false;
        }

        foreach ($table as $route) {
            if (($route['path'] ?? null) !== $path || ($route['method'] ?? null) !== 'GET') {
                continue;
            }

            return ($route['budget'] ?? null) !== Routes::MUTATION
                && ($route['limit'] ?? null) !== Routes::WRITE;
        }

        return false;
    }
}
