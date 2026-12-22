<?php
declare(strict_types=1);

namespace Wf\Domain;

use RuntimeException;

/**
 * Gli importi: come si scrivono per una persona e come si rileggono.
 *
 * Un importo è un intero di centesimi, mai in virgola mobile. Le forme ambigue come «1,500» si rifiutano. Pura.
 */
final class Money
{
    /** L'importo massimo in centesimi: quindici cifre intere e due decimali. */
    private const MAX_CENTS = 10 ** (self::MAX_DIGITS + self::DECIMALS) - 1;

    /**
     * Un importo come valore, in centesimi.
     *
     * @throws \InvalidArgumentException se l'importo supera le cifre intere ammesse
     */
    public function __construct(public readonly int $cents)
    {
        if ($cents > self::MAX_CENTS || $cents < -self::MAX_CENTS) {
            throw new \InvalidArgumentException('Importo oltre le cifre intere ammesse.');
        }
    }

    /** I centesimi di un'unità. */
    public const CENTS = 100;

    /** I decimali di un importo. */
    public const DECIMALS = 2;

    /** Le cifre intere ammesse: quindici. */
    public const MAX_DIGITS = 15;

    /** I caratteri che il campo accetta. */
    public const MAX_LENGTH = 24;

    /** Il separatore delle migliaia e quello dei decimali. */
    private const GROUP = '.';
    private const POINT = ',';

    /** La forma di un codice di valuta: tre lettere maiuscole. */
    public const CURRENCY_SHAPE = '/^[A-Z]{3}$/';

    /** La valuta predefinita di un conto. */
    public const DEFAULT_CURRENCY = 'EUR';

    /** Il segno della valuta predefinita, che si lascia cadere; un'altra valuta si rifiuta. */
    public const DEFAULT_CURRENCY_SIGN = '€';

    /** Il segno meno tipografico, letto come un trattino. */
    private const TYPOGRAPHIC_MINUS = "\u{2212}";

    /** Le lettere di un codice di valuta. */
    public const CURRENCY_LENGTH = 3;

    /**
     * Gli spazi invisibili che arrivano copiando da un foglio di calcolo.
     *
     * @var list<string>
     */
    private const BLANKS = [' ', "\t", "\u{00A0}", "\u{202F}", "\u{2009}"];

    /** Le cifre di un gruppo di migliaia. */
    private const GROUP_DIGITS = 3;

    /** L'importo come lo legge una persona: «1.234,56». */
    public static function write(int $value, int $decimals = self::DECIMALS): string
    {
        if ($decimals < 0) {
            throw new RuntimeException('Numero di decimali negativo: ' . $decimals . '.');
        }

        $sign = $value < 0 ? '-' : '';
        $digits = str_pad(ltrim((string) $value, '-'), $decimals + 1, '0', STR_PAD_LEFT);
        $cut = strlen($digits) - $decimals;
        $whole = substr($digits, 0, $cut);
        $fraction = substr($digits, $cut);

        $grouped = strrev(implode(self::GROUP, str_split(strrev($whole), self::GROUP_DIGITS)));

        return $sign . $grouped . ($decimals > 0 ? self::POINT . $fraction : '');
    }

    /** L'importo come lo legge un programma: «1234.56». */
    public static function plain(int $value, int $decimals = self::DECIMALS): string
    {
        if ($decimals < 0) {
            throw new RuntimeException('Numero di decimali negativo: ' . $decimals . '.');
        }

        $sign = $value < 0 ? '-' : '';
        $digits = str_pad(ltrim((string) $value, '-'), $decimals + 1, '0', STR_PAD_LEFT);
        $cut = strlen($digits) - $decimals;

        return $sign . substr($digits, 0, $cut) . ($decimals > 0 ? '.' . substr($digits, $cut) : '');
    }

    /** I centesimi di un importo scritto da una persona, o null se non è un importo. */
    public static function parse(string $written): ?int
    {
        $clean = self::withoutCurrency(str_replace(self::BLANKS, '', $written));
        $clean = str_replace(self::TYPOGRAPHIC_MINUS, '-', $clean);

        if ($clean === '' || strlen($clean) > self::MAX_LENGTH) {
            return null;
        }

        $negative = $clean[0] === '-';

        if ($negative || $clean[0] === '+') {
            $clean = substr($clean, 1);
        }

        $found = [];

        foreach (self::SHAPES as $shape) {
            if (preg_match($shape, $clean, $found) === 1) {
                break;
            }

            $found = [];
        }

        if ($found === []) {
            return null;
        }

        $whole = str_replace([self::GROUP, self::POINT], '', $found[1]);

        if (strlen($whole) > self::MAX_DIGITS) {
            return null;
        }

        $fraction = str_pad($found[2] ?? '', self::DECIMALS, '0');
        $cents = (int) $whole * self::CENTS + (int) $fraction;

        return $negative ? -$cents : $cents;
    }

    /**
     * Le tre forme che la rilettura prova, nell'ordine.
     *
     * @var list<string>
     */
    private const SHAPES = [
        '/^([0-9]{1,3}(?:\\' . self::GROUP . '[0-9]{3})+|[0-9]+)(?:\\' . self::POINT . '([0-9]{1,' . self::DECIMALS . '}))?$/',
        '/^([0-9]+)\\' . self::GROUP . '([0-9]{1,' . self::DECIMALS . '})$/',
        '/^([0-9]{1,3}(?:\\' . self::POINT . '[0-9]{3})+)\\' . self::GROUP . '([0-9]{1,' . self::DECIMALS . '})$/',
    ];

    /** Toglie il segno o il codice della valuta predefinita in testa o in coda. */
    private static function withoutCurrency(string $clean): string
    {
        foreach ([self::DEFAULT_CURRENCY_SIGN, self::DEFAULT_CURRENCY] as $mark) {
            $length = strlen($mark);

            if (strlen($clean) <= $length) {
                continue;
            }

            if (strcasecmp(substr($clean, 0, $length), $mark) === 0) {
                return substr($clean, $length);
            }

            if (strcasecmp(substr($clean, -$length), $mark) === 0) {
                return substr($clean, 0, -$length);
            }
        }

        return $clean;
    }

    /** Il codice di valuta in maiuscolo, o null se non è un codice. */
    public static function currency(string $written): ?string
    {
        $code = strtoupper(str_replace(self::BLANKS, '', $written));

        return preg_match(self::CURRENCY_SHAPE, $code) === 1 ? $code : null;
    }
}
