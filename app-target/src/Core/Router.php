<?php
declare(strict_types=1);

namespace Wf\Core;

/** Risolve una richiesta contro la tabella delle rotte. Metodi puri: nessuna connessione prima di trovare la rotta. */
final class Router
{
    /** Il segno che rende variabile l'ultimo segmento di un percorso, per i collegamenti arrivati per posta. */
    public const PARAMETER = ':';

    /** La forma di un segmento variabile: niente barre, percentuali, spazi o caratteri di controllo. */
    private const SEGMENT_SHAPE = '/^[A-Za-z0-9_-]{1,190}$/D';

    /** Quanto può essere lungo un percorso che arriva in un campo di modulo. */
    public const MAX_PATH_LENGTH = 255;

    /** Il percorso da confrontare: senza ricerca, decodificato e con la barra finale normalizzata. */
    public static function path(string $uri): string
    {
        $only = parse_url($uri, PHP_URL_PATH);
        if (!is_string($only) || $only === '') {
            return '/';
        }

        $only = rawurldecode($only);

        if ($only[0] !== '/') {
            $only = '/' . $only;
        }

        if (strlen($only) > 1) {
            $only = rtrim($only, '/');
            if ($only === '') {
                $only = '/';
            }
        }

        return $only;
    }

    /**
     * La rotta per il metodo e il percorso, oppure null.
     *
     * @param list<array<string, mixed>> $table
     * @return array<string, mixed>|null
     */
    public static function resolve(array $table, string $method, string $path): ?array
    {
        foreach ($table as $route) {
            if ($route['method'] === $method && self::matches((string) $route['path'], $path)) {
                return $route;
            }
        }

        return null;
    }

    /**
     * Il valore del segmento variabile della rotta, oppure null.
     *
     * @param array<string, mixed> $route
     */
    public static function segment(array $route, string $path): ?string
    {
        $fixed = self::fixedPart((string) $route['path']);

        return $fixed === null ? null : self::valueIn($fixed, $path);
    }

    /**
     * Il percorso da cui si è arrivati alla rotta, ricostruito dalla tabella e non copiato dalla richiesta.
     *
     * @param array<string, mixed> $route
     */
    public static function link(array $route, ?string $segment): string
    {
        $declared = (string) $route['path'];
        $fixed = self::fixedPart($declared);

        if ($fixed === null || $segment === null) {
            return $declared;
        }

        return $fixed . '/' . $segment;
    }

    /**
     * I metodi dichiarati per un percorso; vuoto se il percorso non c'è.
     *
     * @param list<array<string, mixed>> $table
     * @return list<string>
     */
    public static function methods(array $table, string $path): array
    {
        $found = [];

        foreach ($table as $route) {
            if (self::matches((string) $route['path'], $path) && !in_array($route['method'], $found, true)) {
                $found[] = (string) $route['method'];
            }
        }

        return $found;
    }

    /** Se un percorso chiesto corrisponde a un percorso dichiarato. */
    private static function matches(string $declared, string $path): bool
    {
        $fixed = self::fixedPart($declared);

        return $fixed === null ? $declared === $path : self::valueIn($fixed, $path) !== null;
    }

    /** Il tratto fisso di un percorso dichiarato, oppure null se non ha un segmento variabile. */
    private static function fixedPart(string $declared): ?string
    {
        $cut = strrpos($declared, '/');

        if ($cut === false || !str_starts_with(substr($declared, $cut + 1), self::PARAMETER)) {
            return null;
        }

        return substr($declared, 0, $cut);
    }

    /** Il valore dopo il tratto fisso, oppure null se non c'è o non ha la forma ammessa. */
    private static function valueIn(string $fixed, string $path): ?string
    {
        if (!str_starts_with($path, $fixed . '/')) {
            return null;
        }

        $value = substr($path, strlen($fixed) + 1);

        return preg_match(self::SEGMENT_SHAPE, $value) === 1 ? $value : null;
    }
}
