<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * La vista salvata: un nome dato a filtri, ordinamento, colonne e righe di un elenco.
 *
 * Si conserva la stringa di ricerca dell'elenco; una stringa da fuori vale solo dopo essere riletta. Pura.
 */
final class SavedView
{
    /** Lunghezza massima del nome: sessanta lettere. */
    public const NAME_MAX = 60;

    /** Lunghezza massima della stringa di ricerca. */
    public const QUERY_MAX = 500;

    /** Viste massime per elenco: venti. */
    public const PER_SCREEN_MAX = 20;

    /** Gli elenchi che hanno una vista da salvare. */
    public const SCREEN_ACCOUNTS = SavedViewScreen::Accounts->value;
    public const SCREEN_MOVEMENTS = SavedViewScreen::Movements->value;

    /** @var list<string> */
    public const SCREENS = [self::SCREEN_ACCOUNTS, self::SCREEN_MOVEMENTS];

    /** I soli caratteri di una stringa di ricerca conservabile. */
    public const QUERY_SHAPE = '/^[A-Za-z0-9_.,%=&+-]*$/';

    /** Il nome senza gli spazi in più. */
    public static function tidy(string $written): string
    {
        return Label::tidy($written);
    }

    /** La forma di confronto dei nomi, la stessa delle etichette. */
    public static function key(string $written): string
    {
        return Label::key($written);
    }

    /** Se la frase può essere il nome di una vista. */
    public static function validName(string $written): bool
    {
        $tidy = self::tidy($written);

        return $tidy !== '' && mb_strlen($tidy, 'UTF-8') <= self::NAME_MAX && SafeText::isClean($tidy);
    }

    /** Se la stringa di ricerca ha la forma che un elenco compone. */
    public static function validQuery(string $query): bool
    {
        return strlen($query) <= self::QUERY_MAX && preg_match(self::QUERY_SHAPE, $query) === 1;
    }

    /** L'indirizzo che riapre una vista. */
    public static function pathOf(string $listPath, string $query): string
    {
        return $query === '' ? $listPath : $listPath . '?' . $query;
    }

    /** La stringa di ricerca di un indirizzo, o vuota. */
    public static function queryOf(string $path): string
    {
        $cut = strpos($path, '?');

        return $cut === false ? '' : substr($path, $cut + 1);
    }
}
