<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Quanto un movimento somiglia a un altro, per avvisare di un doppione mentre nasce.
 *
 * Dà un punteggio da zero a cento che chi chiama confronta con la soglia. Pura.
 */
final class Resemblance
{
    /** I pesi di nome, importo, conto e periodicità; sommano cento. */
    public const NAME_WEIGHT = 50;
    public const AMOUNT_WEIGHT = 25;
    public const ACCOUNT_WEIGHT = 15;
    public const FREQUENCY_WEIGHT = 10;

    /** La soglia dell'avviso: ottanta su cento. */
    public const THRESHOLD = 80;

    /** Lo scarto entro cui due importi sono vicini: cinque per cento. */
    public const AMOUNT_TOLERANCE_PERCENT = 5;

    /** Il punteggio di un importo vicino ma non uguale: metà. */
    public const NEAR_AMOUNT_LIKENESS = 50;

    /** Lettere minime di una parola che conta. */
    public const WORD_MIN = 3;

    /** Il tetto oltre cui la distanza di modifica non si calcola. */
    public const EDIT_MAX_BYTES = 255;

    /** Le lettere accentate ricondotte a quelle semplici. */
    private const FOLDED = Label::FOLDED;

    /** Il nome nella forma di confronto: minuscolo, senza accenti e punteggiatura, spazi singoli. */
    public static function normalise(string $name): string
    {
        $folded = strtr(mb_strtolower(trim($name), 'UTF-8'), self::FOLDED);
        $letters = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded) ?? '';

        return trim($letters);
    }

    /** Quanto due nomi si somigliano: il più alto fra distanza di modifica e parole in comune. */
    public static function nameLikeness(string $left, string $right): int
    {
        $first = self::normalise($left);
        $second = self::normalise($right);

        if ($first === '' || $second === '') {
            return 0;
        }

        if ($first === $second) {
            return 100;
        }

        return max(self::editLikeness($first, $second), self::wordLikeness($first, $second));
    }

    /** Quanto due importi si somigliano: uguali, vicini o lontani. */
    public static function amountLikeness(int $left, int $right): int
    {
        if ($left === $right) {
            return 100;
        }

        $largest = max(abs($left), abs($right));

        if ($largest === 0) {
            return 0;
        }

        return abs($left - $right) * 100 <= self::AMOUNT_TOLERANCE_PERCENT * $largest
            ? self::NEAR_AMOUNT_LIKENESS
            : 0;
    }

    /**
     * Quanto due movimenti si somigliano; con verso diverso mai.
     *
     * @param array{name: string, amount: int, account: ?int, frequency: string, direction: string} $left
     * @param array{name: string, amount: int, account: ?int, frequency: string, direction: string} $right
     */
    public static function between(array $left, array $right): int
    {
        if ($left['direction'] !== $right['direction']) {
            return 0;
        }

        return intdiv(self::nameLikeness($left['name'], $right['name']) * self::NAME_WEIGHT, 100)
            + intdiv(self::amountLikeness($left['amount'], $right['amount']) * self::AMOUNT_WEIGHT, 100)
            + ($left['account'] === $right['account'] ? self::ACCOUNT_WEIGHT : 0)
            + ($left['frequency'] === $right['frequency'] ? self::FREQUENCY_WEIGHT : 0);
    }

    /**
     * Il movimento più somigliante oltre la soglia, o null; a parità vince il più vecchio.
     *
     * @param array{name: string, amount: int, account: ?int, frequency: string, direction: string} $candidate
     * @param list<array{id: int, name: string, amount: int, account: ?int, frequency: string, direction: string}> $existing
     * @return array{id: int, name: string, score: int}|null
     */
    public static function closest(array $candidate, array $existing): ?array
    {
        $best = null;

        foreach ($existing as $row) {
            $score = self::between($candidate, $row);

            if ($score < self::THRESHOLD || ($best !== null && $score <= $best['score'])) {
                continue;
            }

            $best = ['id' => $row['id'], 'name' => $row['name'], 'score' => $score];
        }

        return $best;
    }

    /** La somiglianza per distanza di modifica, rispetto al nome più lungo. */
    private static function editLikeness(string $first, string $second): int
    {
        $longest = max(strlen($first), strlen($second));

        if ($longest === 0 || $longest > self::EDIT_MAX_BYTES) {
            return 0;
        }

        $distance = levenshtein($first, $second);

        return max(0, 100 - intdiv($distance * 100, $longest));
    }

    /** La somiglianza per parole in comune, rispetto all'elenco più corto. */
    private static function wordLikeness(string $first, string $second): int
    {
        $left = self::wordsOf($first);
        $right = self::wordsOf($second);

        if ($left === [] || $right === []) {
            return 0;
        }

        $shared = count(array_intersect($left, $right));

        return intdiv($shared * 100, min(count($left), count($right)));
    }

    /**
     * Le parole che contano, una volta sola.
     *
     * @return list<string>
     */
    private static function wordsOf(string $name): array
    {
        $words = [];

        foreach (explode(' ', $name) as $word) {
            if ($word !== '' && mb_strlen($word, 'UTF-8') >= self::WORD_MIN && !in_array($word, $words, true)) {
                $words[] = $word;
            }
        }

        return $words;
    }
}
