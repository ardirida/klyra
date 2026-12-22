<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * L'etichetta con cui una persona nomina le proprie spese.
 *
 * Si crea scrivendola, e due scritte uguali sono la stessa; il nome resta come scritto. Pura.
 */
final class Label
{
    /** Lunghezza massima di un'etichetta: quaranta lettere. */
    public const NAME_MAX = 40;

    /** Etichette massime per movimento: sei. */
    public const PER_MOVEMENT_MAX = 6;

    /** Il separatore fra etichette nello stesso campo. */
    public const SEPARATOR = ',';

    /** Le lettere accentate ricondotte a quelle semplici, solo per il confronto. */
    public const FOLDED = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];

    /** Lunghezza massima del campo con tutte le etichette, dagli altri due limiti. */
    public static function fieldMax(): int
    {
        return self::PER_MOVEMENT_MAX * (self::NAME_MAX + 2);
    }

    /** Il nome senza gli spazi in più; maiuscole e accenti restano. */
    public static function tidy(string $written): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $written));
    }

    /** La forma di confronto: minuscola, senza accenti, spazi singoli; porta il vincolo di unicità. */
    public static function key(string $written): string
    {
        return strtr(mb_strtolower(self::tidy($written), 'UTF-8'), self::FOLDED);
    }

    /** Se la parola può diventare un'etichetta: non vuota ed entro il limite in lettere. */
    public static function valid(string $written): bool
    {
        $tidy = self::tidy($written);

        return $tidy !== '' && mb_strlen($tidy, 'UTF-8') <= self::NAME_MAX && SafeText::isClean($tidy);
    }

    /**
     * Le etichette di un campo, distinte e in ordine di scrittura, tagliate al massimo.
     *
     * @return list<string>
     */
    public static function parse(string $written): array
    {
        $names = [];
        $keys = [];

        foreach (explode(self::SEPARATOR, $written) as $piece) {
            $tidy = self::tidy($piece);
            $key = self::key($piece);

            if (!self::valid($tidy) || in_array($key, $keys, true)) {
                continue;
            }

            $names[] = $tidy;
            $keys[] = $key;

            if (count($names) === self::PER_MOVEMENT_MAX) {
                break;
            }
        }

        return $names;
    }

    /**
     * Il peso mensile di ogni etichetta, per peso decrescente e poi alfabetico.
     *
     * @param list<array{label: string, frequency: string, movements: int, amount: int, share: int}> $groups
     * @return list<array{label: string, movements: int, amount: int}>
     */
    public static function monthly(array $groups): array
    {
        $totals = [];

        foreach ($groups as $group) {
            $name = $group['label'];

            $totals[$name] ??= ['label' => $name, 'movements' => 0, 'amount' => 0];

            $totals[$name]['movements'] += $group['movements'];
            $totals[$name]['amount'] += $group['share'];
        }

        $weighed = array_values($totals);

        usort($weighed, static fn(array $first, array $second): int => $second['amount'] <=> $first['amount'] ?: strcmp(self::key($first['label']), self::key($second['label'])));

        return $weighed;
    }

    /**
     * Le etichette nella forma del campo, separate da virgola e spazio.
     *
     * @param list<string> $names
     */
    public static function write(array $names): string
    {
        return implode(self::SEPARATOR . ' ', $names);
    }
}
