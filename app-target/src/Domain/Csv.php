<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Il formato a righe e colonne: come si scrive, come si rilegge, e come non diventa una formula.
 *
 * Scrittura e rilettura sono una l'inversa dell'altra; un campo che comincia con un carattere di formula riceve un apice. Pura.
 */
final class Csv
{
    /** Il marcatore UTF-8 in testa al file. */
    public const BOM = "\xEF\xBB\xBF";

    /**
     * I separatori riconosciuti, nell'ordine di preferenza a parità di ricorrenze.
     *
     * @var list<string>
     */
    public const SEPARATORS = [',', ';', "\t"];

    /** Il separatore predefinito. */
    public const SEPARATOR = ',';

    /** Il separatore dei file per un foglio di calcolo italiano, dove la virgola separa i decimali. */
    public const SPREADSHEET = ';';

    /** Il carattere che racchiude un campo, raddoppiato al suo interno. */
    public const QUOTE = '"';

    /** La fine di una riga come lo standard; in lettura basta il ritorno a capo. */
    public const NEWLINE = "\r\n";

    /**
     * I caratteri che in testa a un campo lo farebbero leggere come formula.
     *
     * @var list<string>
     */
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r", "\n"];

    /** Il carattere che rende inerte quello che segue. */
    public const INERT = "'";

    /** I tipi di contenuto che un file caricato può avere. */
    public const TYPES = ['text/plain', 'text/csv'];

    /**
     * I byte iniziali dei formati che il prodotto non apre, con il codice del loro nome nel catalogo.
     *
     * @var array<string, string>
     */
    public const SIGNATURES = [
        "PK\x03\x04" => 'zip',
        "PK\x05\x06" => 'zip',
        "PK\x07\x08" => 'zip',
        "\x1F\x8B" => 'gzip',
        "\xFD7zXZ\x00" => 'xz',
        "7z\xBC\xAF\x27\x1C" => 'sevenzip',
        "Rar!\x1A\x07" => 'rar',
        "\x04\x22\x4D\x18" => 'lz4',
        "\x28\xB5\x2F\xFD" => 'zstd',
        "\x7FELF" => 'program',
        "MZ\x90\x00" => 'program',
        "\xCA\xFE\xBA\xBE" => 'program',
        "%PDF-" => 'pdf',
        "\xD0\xCF\x11\xE0" => 'spreadsheet',
        "{\\rtf1" => 'rtf',
        "\x89PNG\x0D\x0A\x1A\x0A" => 'image',
        "\xFF\xD8\xFF" => 'image',
        "GIF87a" => 'image',
        "GIF89a" => 'image',
        "SQLite format 3\x00" => 'database',
    ];

    /** Byte da leggere per riconoscere una firma, marcatore compreso. */
    public const SIGNATURE_BYTES = 32;

    /** Il formato dichiarato dai byte iniziali, o null se non è fra quelli riconosciuti. */
    public static function binaryFormat(string $head): ?string
    {
        $head = self::withoutBom($head);

        foreach (self::SIGNATURES as $bytes => $format) {
            if (str_starts_with($head, (string) $bytes)) {
                return $format;
            }
        }

        return null;
    }

    /** Il byte che un testo non contiene mai. */
    private const NUL = "\0";

    /** Rende inerte un valore che sta per finire in un file. */
    public static function neutralise(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];

        if (!in_array($first, self::FORMULA_STARTS, true) && $first !== self::INERT) {
            return $value;
        }

        return self::INERT . $value;
    }

    /** Se chi apre il file con un altro separatore troverebbe una formula in mezzo al campo. */
    private static function hidesFormula(string $value): bool
    {
        foreach (self::SEPARATORS as $separator) {
            foreach (array_slice(explode($separator, $value), 1) as $piece) {
                if (in_array(substr(ltrim($piece, ' '), 0, 1), self::FORMULA_STARTS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Un campo pronto da scrivere, fra virgolette solo quando serve. */
    public static function field(string $value, string $separator = self::SEPARATOR): string
    {
        $inert = self::neutralise($value);

        $needsQuotes = strpbrk($inert, $separator . self::QUOTE . "\r\n") !== false || self::hidesFormula($inert);

        if (!$needsQuotes) {
            return $inert;
        }

        return self::QUOTE . str_replace(self::QUOTE, self::QUOTE . self::QUOTE, $inert) . self::QUOTE;
    }

    /**
     * Una riga pronta da scrivere, con la sua fine.
     *
     * @param list<string> $fields
     */
    public static function line(array $fields, string $separator = self::SEPARATOR): string
    {
        $written = [];

        foreach ($fields as $field) {
            $written[] = self::field($field, $separator);
        }

        return implode($separator, $written) . self::NEWLINE;
    }

    /**
     * Un file intero: il marcatore, poi le righe.
     *
     * @param list<list<string>> $rows la prima è l'intestazione
     */
    public static function document(array $rows, string $separator = self::SEPARATOR): string
    {
        $body = self::BOM;

        foreach ($rows as $row) {
            $body .= self::line($row, $separator);
        }

        return $body;
    }

    /** Toglie il marcatore dalla testa di un contenuto, se c'è. */
    public static function withoutBom(string $content): string
    {
        return str_starts_with($content, self::BOM) ? substr($content, strlen(self::BOM)) : $content;
    }

    /** Il separatore di una riga, contato fuori dalle virgolette, o null se non ne ha. */
    public static function separatorOf(string $line): ?string
    {
        $counts = self::countsOutsideQuotes(rtrim($line, "\r\n"));
        $best = null;
        $most = 0;

        foreach (self::SEPARATORS as $separator) {
            if ($counts[$separator] > $most) {
                $best = $separator;
                $most = $counts[$separator];
            }
        }

        return $best;
    }

    /**
     * Le ricorrenze di ogni separatore fuori dalle virgolette.
     *
     * @return array<string, int>
     */
    private static function countsOutsideQuotes(string $line): array
    {
        $counts = array_fill_keys(self::SEPARATORS, 0);
        $inside = false;
        $length = strlen($line);

        for ($i = 0; $i < $length; $i++) {
            $character = $line[$i];

            if ($character === self::QUOTE) {
                $inside = !$inside;

                continue;
            }

            if (!$inside && isset($counts[$character])) {
                $counts[$character]++;
            }
        }

        return $counts;
    }

    /** Se un contenuto è testo: nessun byte nullo e UTF-8 valido. */
    public static function readable(string $content): bool
    {
        return !str_contains($content, self::NUL) && mb_check_encoding($content, 'UTF-8');
    }

    /** Se il tipo riconosciuto dal contenuto è uno di quelli che si leggono. */
    public static function acceptedType(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** Toglie solo l'apice aggiunto dalla scrittura. */
    public static function restore(string $value): string
    {
        if (strlen($value) < 2 || $value[0] !== self::INERT) {
            return $value;
        }

        $second = $value[1];

        if (!in_array($second, self::FORMULA_STARTS, true) && $second !== self::INERT) {
            return $value;
        }

        return substr($value, 1);
    }

    /**
     * I campi di una riga letta, senza l'apice della scrittura.
     *
     * @return list<string>
     */
    public static function fieldsOf(string $line, string $separator = self::SEPARATOR): array
    {
        $clean = rtrim($line, "\r\n");

        $fields = str_getcsv($clean, $separator, self::QUOTE, '');

        return array_map(
            static fn (?string $field): string => self::restore((string) $field),
            $fields,
        );
    }
}
