<?php
declare(strict_types=1);

namespace Wf\View;

use Wf\Domain\CalendarDate;
use Wf\Domain\Money;

/**
 * Come si scrivono importi, date e numeri per chi legge.
 *
 * Sono convenzioni di un paese e stanno solo qui; non usano l'estensione di internazionalizzazione, che può
 * mancare.
 */
final class Formatter
{
    /** Al posto di una data che non si legge. */
    public const NO_DATE = null;

    /** Al posto di un importo nascosto: sempre quattro punti, per non dirne la grandezza. */
    public const VEIL = "\u{2022}\u{2022}\u{2022}\u{2022}";

    /** Lo spazio che tiene la cifra unita alla valuta. */
    public const TIED_SPACE = "\u{00A0}";

    /** Pavimento, tetto e passo della lunghezza di un numero; ogni passo ha la sua regola nel foglio. */
    public const GLYPH_FLOOR = 8;
    public const GLYPH_CEILING = 22;
    public const GLYPH_STEP = 2;

    /** La misura dei decimali e dell'unità rispetto alla parte intera. */
    public const MINOR_SCALE = 0.4;

    /** Un importo con la sua valuta, che non è facoltativa: il prodotto non converte niente. */
    public static function amount(int $cents, string $currency): string
    {
        return self::withCurrency(Money::write($cents), $currency);
    }

    /** Il velo al posto di un importo, con la valuta e senza segno. */
    public static function veil(string $currency): string
    {
        return self::withCurrency(self::VEIL, $currency);
    }

    /** La valuta accanto a una cifra già scritta, nello stesso posto per server e browser. */
    public static function withCurrency(string $written, string $currency): string
    {
        return $written . self::TIED_SPACE . $currency;
    }

    /** Le celle che un numero occupa, a passi di due. */
    public static function glyphs(string $written): int
    {
        $count = (int) ceil(mb_strlen($written) / self::GLYPH_STEP) * self::GLYPH_STEP;

        return max(self::GLYPH_FLOOR, min(self::GLYPH_CEILING, $count));
    }

    /** Le celle di un numero con i decimali ridotti accanto. */
    public static function splitGlyphs(string $major, string $minor): int
    {
        $cells = mb_strlen($major) + ($minor === '' ? 0 : (int) ceil(mb_strlen($minor) * self::MINOR_SCALE) + 1);
        $count = (int) ceil($cells / self::GLYPH_STEP) * self::GLYPH_STEP;

        return max(self::GLYPH_FLOOR, min(self::GLYPH_CEILING, $count));
    }

    /** Le cifre di una frase già codificata, avvolte nel carattere dei numeri. */
    public static function numerals(string $escaped): string
    {
        return (string) preg_replace(
            '/(?<![\p{L}\p{N}&#])[+\-\x{2212}]?[0-9](?:[0-9.,]*[0-9])?(?:[\x{00A0} ]?(?:%|[A-Z]{3}\b))?/u',
            '<span class="k-num">$0</span>',
            $escaped,
        );
    }

    /** I soli importi di una frase già codificata, avvolti nel carattere dei numeri. */
    public static function amounts(string $escaped): string
    {
        return (string) preg_replace(
            '/(?<![\p{L}\p{N}&#])[+\-\x{2212}]?[0-9](?:[0-9.,]*[0-9])?[\x{00A0} ][A-Z]{3}\b/u',
            '<span class="k-num">$0</span>',
            $escaped,
        );
    }

    /** Un numero con le migliaia raggruppate e i decimali dopo la virgola: 350 con due decimali è "3,50". */
    public static function number(int $value, int $decimals = 0): string
    {
        return Money::write($value, $decimals);
    }

    /** Una data come giorno, mese e anno con la barra; null se non si legge. */
    public static function date(string $written): ?string
    {
        return CalendarDate::write(
            strlen($written) > CalendarDate::LENGTH ? CalendarDate::fromMoment($written) : $written,
        );
    }
}
