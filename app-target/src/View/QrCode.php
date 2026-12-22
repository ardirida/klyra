<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * Il codice QR di un testo: la matrice dei moduli e il tracciato con cui la pagina lo disegna.
 *
 * Testo in modo a byte, correzione media, la versione più piccola che basta e la maschera con la penalità più
 * bassa. Segue lo standard passo per passo; le funzioni sono pure.
 */
final class QrCode
{
    /** La versione più piccola, ventuno moduli di lato. */
    public const MIN_VERSION = 1;

    /** La versione più grande, centosettantasette moduli di lato. */
    public const MAX_VERSION = 40;

    public const MASKS = 8;

    /** Il margine chiaro attorno al codice, in moduli: senza, i localizzatori si confondono con il fondo. */
    public const QUIET_ZONE = 4;

    /** Il lato di un modulo prima che arrivi il foglio di stile, perché il disegno non occupi tutta la pagina. */
    public const MODULE_PIXELS = 4;

    /** L'indicatore del modo a byte. */
    private const MODE_BYTE = 0b0100;

    /** La correzione media nelle informazioni di formato. */
    private const LEVEL_MEDIUM = 0b00;

    /** Il polinomio che protegge il formato. */
    private const FORMAT_GENERATOR = 0x537;

    /** La maschera fissa del formato. */
    private const FORMAT_MASK = 0x5412;

    /** Il polinomio che protegge la versione. */
    private const VERSION_GENERATOR = 0x1F25;

    /** Da questa versione la matrice porta le informazioni di versione. */
    private const VERSION_INFO_FROM = 7;

    /** Il polinomio del campo di Galois della correzione. */
    private const FIELD_POLYNOMIAL = 0x11D;

    /** I due byte che riempiono a turno lo spazio libero. */
    private const PAD_FIRST = 0xEC;
    private const PAD_SECOND = 0x11;

    /** Le penalità dello standard. */
    private const PENALTY_RUN = 3;
    private const PENALTY_BLOCK = 3;
    private const PENALTY_FINDER = 40;
    private const PENALTY_BALANCE = 10;

    /** La sequenza di un localizzatore, che altrove non deve comparire. */
    private const FINDER_LIKE = '10111010000';

    /**
     * I byte di correzione per blocco, dalla versione 1 alla 40.
     *
     * @var list<int>
     */
    private const ECC_PER_BLOCK = [
        10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
        26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28,
    ];

    /**
     * I blocchi dei dati, dalla versione 1 alla 40.
     *
     * @var list<int>
     */
    private const BLOCKS = [
        1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
        17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49,
    ];

    /**
     * La matrice del testo, vero per ogni modulo scuro, senza margine. Versione e maschera si possono imporre per
     * il confronto con altre realizzazioni. Null se il testo non entra o se versione e maschera non esistono.
     *
     * @return list<list<bool>>|null
     */
    public static function matrix(string $data, ?int $version = null, ?int $mask = null): ?array
    {
        if ($mask !== null && ($mask < 0 || $mask >= self::MASKS)) {
            return null;
        }

        $chosen = $version ?? self::smallestVersion(strlen($data));

        if ($chosen === null || $chosen < self::MIN_VERSION || $chosen > self::MAX_VERSION || !self::fits(strlen($data), $chosen)) {
            return null;
        }

        $codewords = self::interleaved(self::dataCodewords($data, $chosen), $chosen);
        [$modules, $reserved] = self::functionPatterns($chosen);
        $rows = self::binary(self::placed($modules, $reserved, $codewords), true);
        $free = self::binary($reserved, false);

        if ($mask !== null) {
            return self::booleans(self::masked($rows, $free, $mask));
        }

        $best = $rows;
        $lowest = PHP_INT_MAX;

        for ($candidate = 0; $candidate < self::MASKS; $candidate++) {
            $drawn = self::masked($rows, $free, $candidate);
            $penalty = self::penalty($drawn);

            if ($penalty < $lowest) {
                $lowest = $penalty;
                $best = $drawn;
            }
        }

        return self::booleans($best);
    }

    /**
     * Il tracciato dei moduli scuri, margine compreso; i moduli vicini sulla stessa riga diventano un rettangolo.
     *
     * @param list<list<bool>> $matrix
     */
    public static function path(array $matrix): string
    {
        $parts = [];

        foreach ($matrix as $row => $cells) {
            $column = 0;
            $width = count($cells);

            while ($column < $width) {
                if (!$cells[$column]) {
                    $column++;

                    continue;
                }

                $start = $column;

                while ($column < $width && $cells[$column]) {
                    $column++;
                }

                $run = $column - $start;
                $parts[] = 'M' . ($start + self::QUIET_ZONE) . ' ' . ($row + self::QUIET_ZONE) . 'h' . $run . 'v1h-' . $run . 'z';
            }
        }

        return implode('', $parts);
    }

    /** Il lato del disegno in moduli, margine compreso. */
    public static function side(int $modules): int
    {
        return $modules + 2 * self::QUIET_ZONE;
    }

    /** Il lato della matrice: ventuno moduli più quattro per versione. */
    public static function size(int $version): int
    {
        return 4 * $version + 17;
    }

    /** La versione più piccola che contiene tanti byte, oppure null. */
    private static function smallestVersion(int $length): ?int
    {
        for ($version = self::MIN_VERSION; $version <= self::MAX_VERSION; $version++) {
            if (self::fits($length, $version)) {
                return $version;
            }
        }

        return null;
    }

    /** Se un testo di quella lunghezza entra in un codice di quella misura. */
    private static function fits(int $length, int $version): bool
    {
        $countBits = self::countBits($version);

        return $length < (1 << $countBits) && 4 + $countBits + 8 * $length <= 8 * self::dataCapacity($version);
    }

    /** I bit del conteggio: otto fino alla versione 9, sedici dalla 10. */
    private static function countBits(int $version): int
    {
        return $version <= 9 ? 8 : 16;
    }

    /** I moduli che portano dati e correzione, cioè tutti meno i disegni fissi. */
    private static function rawModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;

        if ($version >= 2) {
            $alignments = intdiv($version, 7) + 2;
            $result -= (25 * $alignments - 10) * $alignments - 55;

            if ($version >= self::VERSION_INFO_FROM) {
                $result -= 36;
            }
        }

        return $result;
    }

    /** I byte di dati di una versione, tolta la correzione. */
    private static function dataCapacity(int $version): int
    {
        return intdiv(self::rawModules($version), 8) - self::ECC_PER_BLOCK[$version - 1] * self::BLOCKS[$version - 1];
    }

    /**
     * I byte dei dati: modo, conteggio, testo, terminatore e riempimento.
     *
     * @return list<int>
     */
    private static function dataCodewords(string $data, int $version): array
    {
        $bits = [];
        $append = static function (int $value, int $count) use (&$bits): void {
            for ($bit = $count - 1; $bit >= 0; $bit--) {
                $bits[] = ($value >> $bit) & 1;
            }
        };

        $append(self::MODE_BYTE, 4);
        $append(strlen($data), self::countBits($version));

        foreach (str_split($data) as $byte) {
            if ($byte !== '') {
                $append(ord($byte), 8);
            }
        }

        $capacity = 8 * self::dataCapacity($version);
        $append(0, min(4, $capacity - count($bits)));
        $append(0, (8 - count($bits) % 8) % 8);

        $codewords = [];

        foreach (array_chunk($bits, 8) as $octet) {
            $codewords[] = (int) bindec(implode('', $octet));
        }

        for ($pad = self::PAD_FIRST; count($codewords) < intdiv($capacity, 8); $pad ^= self::PAD_FIRST ^ self::PAD_SECOND) {
            $codewords[] = $pad;
        }

        return $codewords;
    }

    /**
     * I byte nell'ordine della matrice: blocchi con la loro correzione, intercalati.
     *
     * @param list<int> $data
     * @return list<int>
     */
    private static function interleaved(array $data, int $version): array
    {
        $blocks = self::BLOCKS[$version - 1];
        $eccLength = self::ECC_PER_BLOCK[$version - 1];
        $total = intdiv(self::rawModules($version), 8);
        $shortBlocks = $blocks - $total % $blocks;
        $shortLength = intdiv($total, $blocks);
        $field = self::field();
        $divisor = self::divisor($eccLength, $field);
        $dataBlocks = [];
        $eccBlocks = [];
        $offset = 0;

        for ($block = 0; $block < $blocks; $block++) {
            $length = $shortLength - $eccLength + ($block < $shortBlocks ? 0 : 1);
            $chunk = array_slice($data, $offset, $length);
            $offset += $length;
            $dataBlocks[] = $chunk;
            $eccBlocks[] = self::remainder($chunk, $divisor, $field);
        }

        $result = [];

        for ($index = 0; $index <= $shortLength - $eccLength; $index++) {
            foreach ($dataBlocks as $chunk) {
                if ($index < count($chunk)) {
                    $result[] = $chunk[$index];
                }
            }
        }

        for ($index = 0; $index < $eccLength; $index++) {
            foreach ($eccBlocks as $chunk) {
                $result[] = $chunk[$index];
            }
        }

        return $result;
    }

    /**
     * Il polinomio generatore di Reed e Solomon, senza il coefficiente del grado più alto.
     *
     * @param array{0: list<int>, 1: array<int, int>} $field
     * @return list<int>
     */
    private static function divisor(int $degree, array $field): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;

        for ($step = 0; $step < $degree; $step++) {
            for ($index = 0; $index < $degree; $index++) {
                $result[$index] = self::multiply($result[$index], $root, $field);

                if ($index + 1 < $degree) {
                    $result[$index] ^= $result[$index + 1];
                }
            }

            $root = self::multiply($root, 0x02, $field);
        }

        return $result;
    }

    /**
     * La correzione di un blocco: il resto della divisione per il generatore.
     *
     * @param list<int> $data
     * @param list<int> $divisor
     * @param array{0: list<int>, 1: array<int, int>} $field
     * @return list<int>
     */
    private static function remainder(array $data, array $divisor, array $field): array
    {
        [$powers, $logarithms] = $field;
        $length = count($divisor);
        $result = array_fill(0, $length, 0);

        $coefficients = array_map(static fn (int $coefficient): ?int => $coefficient === 0 ? null : $logarithms[$coefficient], $divisor);

        foreach ($data as $byte) {
            $factor = $byte ^ $result[0];

            for ($index = 0; $index < $length - 1; $index++) {
                $result[$index] = $result[$index + 1];
            }

            $result[$length - 1] = 0;

            if ($factor === 0) {
                continue;
            }

            $logarithm = $logarithms[$factor];

            for ($index = 0; $index < $length; $index++) {
                if ($coefficients[$index] !== null) {
                    $result[$index] ^= $powers[($coefficients[$index] + $logarithm) % 255];
                }
            }
        }

        return $result;
    }

    /**
     * Il prodotto di due elementi del campo, con i logaritmi.
     *
     * @param array{0: list<int>, 1: array<int, int>} $field
     */
    private static function multiply(int $left, int $right, array $field): int
    {
        if ($left === 0 || $right === 0) {
            return 0;
        }

        [$powers, $logarithms] = $field;

        return $powers[($logarithms[$left] + $logarithms[$right]) % 255];
    }

    /**
     * Potenze e logaritmi del campo, calcolati una volta per codice.
     *
     * @return array{0: list<int>, 1: array<int, int>}
     */
    private static function field(): array
    {
        $powers = [];
        $logarithms = [];
        $value = 1;

        for ($power = 0; $power < 255; $power++) {
            $powers[$power] = $value;
            $logarithms[$value] = $power;
            $value <<= 1;

            if (($value & 0x100) !== 0) {
                $value ^= self::FIELD_POLYNOMIAL;
            }
        }

        return [$powers, $logarithms];
    }

    /**
     * I disegni fissi di una versione e la mappa dei moduli riservati.
     *
     * @return array{0: list<list<bool>>, 1: list<list<bool>>}
     */
    private static function functionPatterns(int $version): array
    {
        $size = self::size($version);
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = $modules;
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$reserved): void {
            $modules[$y][$x] = $dark;
            $reserved[$y][$x] = true;
        };

        for ($index = 0; $index < $size; $index++) {
            $set(6, $index, $index % 2 === 0);
            $set($index, 6, $index % 2 === 0);
        }

        self::finderPatterns($size, $set);
        self::alignmentPatterns($version, $set);

        foreach (self::formatCells($size) as [$x, $y]) {
            $set($x, $y, false);
        }

        $set(8, $size - 8, true);

        if ($version >= self::VERSION_INFO_FROM) {
            $bits = self::versionBits($version);

            for ($index = 0; $index < 18; $index++) {
                $dark = (($bits >> $index) & 1) === 1;
                $a = $size - 11 + $index % 3;
                $b = intdiv($index, 3);
                $set($a, $b, $dark);
                $set($b, $a, $dark);
            }
        }

        return [$modules, $reserved];
    }

    /**
     * I tre localizzatori con il loro margine.
     *
     * @param \Closure(int, int, bool): void $set
     */
    private static function finderPatterns(int $size, \Closure $set): void
    {
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$centerX, $centerY]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $centerX + $dx;
                    $y = $centerY + $dy;
                    $distance = max(abs($dx), abs($dy));

                    if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                        $set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }
    }

    /**
     * I quadrati di allineamento, tranne quelli che cadrebbero sui localizzatori.
     *
     * @param \Closure(int, int, bool): void $set
     */
    private static function alignmentPatterns(int $version, \Closure $set): void
    {
        $positions = self::alignmentPositions($version);
        $last = count($positions) - 1;

        for ($i = 0; $i <= $last; $i++) {
            for ($j = 0; $j <= $last; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }

                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($positions[$i] + $dx, $positions[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
    }

    /**
     * I centri degli allineamenti su ciascun asse.
     *
     * @return list<int>
     */
    private static function alignmentPositions(int $version): array
    {
        if ($version === 1) {
            return [];
        }

        $count = intdiv($version, 7) + 2;
        $step = intdiv($version * 8 + $count * 3 + 5, $count * 4 - 4) * 2;
        $positions = [];

        for ($position = self::size($version) - 7; count($positions) < $count - 1; $position -= $step) {
            array_unshift($positions, $position);
        }

        array_unshift($positions, 6);

        return $positions;
    }

    /** I quindici bit del formato. */
    public static function formatBits(int $mask): int
    {
        $data = (self::LEVEL_MEDIUM << 3) | $mask;
        $rest = $data;

        for ($step = 0; $step < 10; $step++) {
            $rest = ($rest << 1) ^ (($rest >> 9) * self::FORMAT_GENERATOR);
        }

        return (($data << 10) | $rest) ^ self::FORMAT_MASK;
    }

    /** I diciotto bit della versione. */
    public static function versionBits(int $version): int
    {
        $rest = $version;

        for ($step = 0; $step < 12; $step++) {
            $rest = ($rest << 1) ^ (($rest >> 11) * self::VERSION_GENERATOR);
        }

        return ($version << 12) | $rest;
    }

    /**
     * I byte nei moduli liberi, a colonne di due che salgono e scendono a turno.
     *
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $reserved
     * @param list<int> $codewords
     * @return list<list<bool>>
     */
    private static function placed(array $modules, array $reserved, array $codewords): array
    {
        $size = count($modules);
        $total = count($codewords) * 8;
        $index = 0;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            $upward = (($right + 1) & 2) === 0;

            for ($vertical = 0; $vertical < $size; $vertical++) {
                $y = $upward ? $size - 1 - $vertical : $vertical;

                for ($offset = 0; $offset < 2; $offset++) {
                    $x = $right - $offset;

                    if ($reserved[$y][$x] || $index >= $total) {
                        continue;
                    }

                    $modules[$y][$x] = (($codewords[$index >> 3] >> (7 - ($index & 7))) & 1) === 1;
                    $index++;
                }
            }
        }

        return $modules;
    }

    /**
     * I moduli del formato, ciascuno con il suo bit, nelle due copie.
     *
     * @return list<array{0: int, 1: int, 2: int}>
     */
    private static function formatCells(int $size): array
    {
        $cells = [];

        for ($index = 0; $index <= 5; $index++) {
            $cells[] = [8, $index, $index];
        }

        $cells[] = [8, 7, 6];
        $cells[] = [8, 8, 7];
        $cells[] = [7, 8, 8];

        for ($index = 9; $index < 15; $index++) {
            $cells[] = [14 - $index, 8, $index];
        }

        for ($index = 0; $index < 8; $index++) {
            $cells[] = [$size - 1 - $index, 8, $index];
        }

        for ($index = 8; $index < 15; $index++) {
            $cells[] = [8, $size - 15 + $index, $index];
        }

        return $cells;
    }

    /**
     * Le righe come byte, uno per modulo: così una maschera si applica a una riga intera.
     *
     * @param list<list<bool>> $matrix
     * @return list<string>
     */
    private static function binary(array $matrix, bool $one): array
    {
        return array_map(
            static fn (array $row): string => implode('', array_map(static fn (bool $cell): string => $cell === $one ? "\x01" : "\x00", $row)),
            $matrix,
        );
    }

    /**
     * Le righe in byte tornate matrice.
     *
     * @param list<string> $rows
     * @return list<list<bool>>
     */
    private static function booleans(array $rows): array
    {
        return array_map(
            static fn (string $row): array => array_map(static fn (string $cell): bool => $cell === "\x01", str_split($row)),
            $rows,
        );
    }

    /**
     * Le righe con la maschera sui soli dati e il suo formato scritto.
     *
     * @param list<string> $rows
     * @param list<string> $free
     * @return list<string>
     */
    private static function masked(array $rows, array $free, int $mask): array
    {
        $size = count($rows);
        $patterns = [];

        foreach ($rows as $y => $row) {
            $phase = $y % 12;

            if (!isset($patterns[$phase])) {
                $period = '';

                for ($x = 0; $x < 6; $x++) {
                    $period .= self::inverts($mask, $x, $y) ? "\x01" : "\x00";
                }

                $patterns[$phase] = substr(str_repeat($period, intdiv($size, 6) + 1), 0, $size);
            }

            $rows[$y] = $row ^ ($patterns[$phase] & $free[$y]);
        }

        $bits = self::formatBits($mask);

        foreach (self::formatCells($size) as [$x, $y, $bit]) {
            $rows[$y][$x] = (($bits >> $bit) & 1) === 1 ? "\x01" : "\x00";
        }

        $rows[$size - 8][8] = "\x01";

        return $rows;
    }

    /** Se la maschera inverte il modulo in quella colonna e riga. */
    private static function inverts(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
            6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
            default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
        };
    }

    /**
     * La penalità di una matrice: più è alta, più è difficile da leggere.
     *
     * @param list<string> $rows
     */
    private static function penalty(array $rows): int
    {
        $size = count($rows);
        $lines = array_map(static fn (string $row): string => strtr($row, "\x00\x01", '01'), $rows);

        for ($x = 0; $x < $size; $x++) {
            $column = '';

            for ($y = 0; $y < $size; $y++) {
                $column .= $lines[$y][$x];
            }

            $lines[] = $column;
        }

        $score = 0;

        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            $score += count($runs[0]) * (self::PENALTY_RUN - 5) + strlen(implode('', $runs[0]));

            $score += self::PENALTY_FINDER * (substr_count($line, self::FINDER_LIKE) + substr_count($line, strrev(self::FINDER_LIKE)));
        }

        for ($y = 0; $y < $size - 1; $y++) {
            $vertical = $rows[$y] ^ $rows[$y + 1];
            $horizontal = substr($rows[$y], 0, -1) ^ substr($rows[$y], 1);
            $score += self::PENALTY_BLOCK * substr_count($horizontal | substr($vertical, 0, -1) | substr($vertical, 1), "\x00");
        }

        $total = $size * $size;
        $dark = substr_count(implode('', $rows), "\x01");
        $steps = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;

        return $score + max(0, $steps) * self::PENALTY_BALANCE;
    }
}
