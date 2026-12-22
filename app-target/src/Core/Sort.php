<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * L'ordinamento di un elenco, letto dall'indirizzo e riscritto uguale: `-importo,nome`.
 * Le colonne ammesse le dichiara chi legge i dati. Pura.
 */
final class Sort
{
    /** Il segno che mette una colonna in discesa. */
    public const DESCENDING = '-';

    /** Come si separano due colonne dentro il valore. */
    public const SEPARATOR = ',';

    /** La forma del valore nell'indirizzo: una fila di nomi con il segno davanti. */
    public const SHAPE = '/^-?[a-z]{1,20}(,-?[a-z]{1,20})*$/';

    /** Al massimo due colonne: la terza allungherebbe la condizione della pagina successiva. */
    public const MAX_COLUMNS = 2;

    /**
     * L'ordinamento dell'indirizzo, oppure quello di partenza.
     *
     * @param list<string> $allowed
     * @param list<array{key: string, descending: bool}> $fallback
     * @return list<array{key: string, descending: bool}>
     * @throws ValidationError se un nome non è ammesso, se sono troppi o se uno si ripete
     */
    public static function read(?string $written, array $allowed, array $fallback): array
    {
        if ($written === null || trim($written) === '') {
            return $fallback;
        }

        $pieces = explode(self::SEPARATOR, $written);

        if (count($pieces) > self::MAX_COLUMNS) {
            throw new ValidationError(['sort'], 'Più colonne di ordinamento di quante se ne possano nominare insieme.');
        }

        $sort = [];
        $seen = [];

        foreach ($pieces as $piece) {
            $piece = trim($piece);
            $descending = str_starts_with($piece, self::DESCENDING);
            $key = $descending ? substr($piece, strlen(self::DESCENDING)) : $piece;

            if (!in_array($key, $allowed, true)) {
                throw new ValidationError(['sort'], 'Colonna di ordinamento non fra quelle che un indice regge: ' . $key . '.');
            }

            if (isset($seen[$key])) {
                throw new ValidationError(['sort'], 'Colonna di ordinamento ripetuta: ' . $key . '.');
            }

            $seen[$key] = true;
            $sort[] = ['key' => $key, 'descending' => $descending];
        }

        return $sort;
    }

    /**
     * L'ordinamento come si scrive nell'indirizzo.
     *
     * @param list<array{key: string, descending: bool}> $sort
     */
    public static function write(array $sort): string
    {
        $pieces = [];

        foreach ($sort as $column) {
            $pieces[] = ($column['descending'] ? self::DESCENDING : '') . $column['key'];
        }

        return implode(self::SEPARATOR, $pieces);
    }

    /**
     * L'ordinamento dopo un colpo sull'intestazione di una colonna: quella colonna va in testa.
     *
     * @param list<array{key: string, descending: bool}> $current
     * @return list<array{key: string, descending: bool}>
     */
    public static function toggled(array $current, string $key, bool $descendingFirst): array
    {
        $first = $current[0] ?? null;

        if ($first !== null && $first['key'] === $key) {
            $descending = !$first['descending'];
        } else {
            $descending = $descendingFirst;
        }

        $sort = [['key' => $key, 'descending' => $descending]];

        foreach ($current as $column) {
            if ($column['key'] !== $key && count($sort) < self::MAX_COLUMNS) {
                $sort[] = $column;
            }
        }

        return $sort;
    }

    /**
     * Il verso attuale di una colonna, oppure null se non è nell'ordinamento.
     *
     * @param list<array{key: string, descending: bool}> $sort
     */
    public static function directionOf(array $sort, string $key): ?bool
    {
        foreach ($sort as $column) {
            if ($column['key'] === $key) {
                return $column['descending'];
            }
        }

        return null;
    }
}
