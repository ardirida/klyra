<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * La ricerca unica su conti, movimenti e obiettivi, per l'inizio del nome.
 *
 * Solo l'inizio del nome usa l'indice; i jolly del database si proteggono. Pura.
 */
final class Search
{
    /** Lunghezza massima del testo cercato: sessanta lettere. */
    public const TERM_MAX = 60;

    /** Lettere minime per cercare. */
    public const TERM_MIN = 2;

    /** Righe mostrate per ogni gruppo: venti. */
    public const PER_KIND_MAX = 20;

    /** Il carattere che protegge i jolly. */
    private const ESCAPE = '\\';

    /** I jolly del database. */
    private const WILDCARDS = ['%', '_'];

    /** Il testo senza gli spazi in più. */
    public static function tidy(string $written): string
    {
        return Label::tidy($written);
    }

    /** Se il testo è abbastanza lungo da cercare. */
    public static function searchable(string $term): bool
    {
        $length = mb_strlen($term, 'UTF-8');

        return $length >= self::TERM_MIN && $length <= self::TERM_MAX;
    }

    /** Il testo per il confronto con l'inizio del nome: jolly protetti e uno solo in coda. */
    public static function prefix(string $term): string
    {
        $protected = str_replace(self::ESCAPE, self::ESCAPE . self::ESCAPE, $term);

        foreach (self::WILDCARDS as $wildcard) {
            $protected = str_replace($wildcard, self::ESCAPE . $wildcard, $protected);
        }

        return $protected . '%';
    }
}
