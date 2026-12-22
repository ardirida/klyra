<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\Router;

/** Dove si va dopo l'accesso: solo un percorso interno servito in lettura, altrimenti la pagina iniziale. */
final class Destination
{
    /** La destinazione quando nessuna pagina è chiesta o ammessa. */
    public const FALLBACK = '/';

    /** Lunghezza massima di un percorso. */
    public const MAX_LENGTH = 255;

    /** I caratteri ammessi in un percorso; l'appartenenza la decide la tabella delle rotte. */
    public const SHAPE = '/^[A-Za-z0-9\/\-._~]+$/D';

    /**
     * La destinazione ammessa, o null: chi chiama distingue la pagina non chiesta da quella non ammessa.
     *
     * @param list<array<string, mixed>> $table la tabella delle rotte
     */
    public static function internal(mixed $requested, array $table): ?string
    {
        if (!is_string($requested) || $requested === '' || strlen($requested) > self::MAX_LENGTH) {
            return null;
        }

        if (!self::wellShaped($requested)) {
            return null;
        }

        $path = Router::path($requested);

        return Router::resolve($table, 'GET', $path) === null ? null : $path;
    }

    /**
     * Solo un percorso interno: niente barra doppia iniziale, due punti, barra rovesciata, spazi, controlli o percentuali.
     */
    private static function wellShaped(string $requested): bool
    {
        if ($requested[0] !== '/' || str_starts_with($requested, '//')) {
            return false;
        }

        return preg_match(self::SHAPE, $requested) === 1;
    }
}
