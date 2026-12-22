<?php
declare(strict_types=1);

namespace Wf\Core;

/** Il percorso di base dell'installazione, letto dalla configurazione; si toglie e si aggiunge in un punto solo. */
final class Url
{
    /** Il percorso di base in vigore, senza barra finale; vuoto è la radice. */
    private static string $base = '';

    /** Monta il percorso di base dalla parte di percorso dell'indirizzo dichiarato. */
    public static function mount(string $baseUrl): void
    {
        $path = parse_url($baseUrl, PHP_URL_PATH);

        self::$base = is_string($path) ? rtrim($path, '/') : '';
    }

    /** Il percorso di base in vigore, vuoto quando l'applicazione sta alla radice. */
    public static function base(): string
    {
        return self::$base;
    }

    /** L'indirizzo con cui si serve un percorso interno; quello esterno o già prefissato resta com'è. */
    public static function to(string $path): string
    {
        if ($path === '' || $path[0] === '#' || $path[0] === '?') {
            return $path;
        }

        if ($path[0] !== '/') {
            if (preg_match('/^(https?:\/\/|mailto:)/i', $path) !== 1) {
                throw new \InvalidArgumentException('Indirizzo con uno schema non ammesso.');
            }

            return $path;
        }

        if (self::leaves($path)) {
            throw new \InvalidArgumentException('Indirizzo relativo allo schema non ammesso.');
        }

        if (self::$base === '') {
            return $path;
        }

        if ($path === self::$base || str_starts_with($path, self::$base . '/')) {
            return $path;
        }

        return $path === '/' ? self::$base . '/' : self::$base . $path;
    }

    /** Se un percorso, per il browser, è il nome di un altro sito: due barre all'inizio, anche rovesciate. Pura. */
    public static function leaves(string $path): bool
    {
        return preg_match('~^[/\\\\]{2}~', $path) === 1;
    }

    /** L'origine dichiarata, senza percorso. Pura. */
    public static function origin(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $parts['scheme'] . '://' . $parts['host'] . $port;
    }

    /** Il percorso della richiesta senza il prefisso, oppure null se non è di questa applicazione. */
    public static function strip(string $path): ?string
    {
        if (self::$base === '') {
            return $path;
        }

        if ($path === self::$base) {
            return '/';
        }

        if (!str_starts_with($path, self::$base . '/')) {
            return null;
        }

        $rest = substr($path, strlen(self::$base));

        return $rest === '' ? '/' : $rest;
    }
}
