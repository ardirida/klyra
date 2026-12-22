<?php
declare(strict_types=1);

namespace Wf\Data;

use Wf\Core\Sort;
use Wf\Core\ValidationError;

/**
 * Pagine di un elenco ordinato su colonne che un indice regge, con l'identificativo in coda.
 *
 * Pura, senza connessione.
 */
final class Keyset
{
    /**
     * La sequenza dell'indice che regge l'ordinamento chiesto, o null.
     *
     * @param list<array{key: string, descending: bool}> $sort
     * @param list<array{keys: list<string>, index: string}> $sequences
     * @return ?list<string>
     */
    public static function tailFor(array $sort, array $sequences): ?array
    {
        if ($sort === []) {
            return null;
        }

        if (count(array_unique(array_column($sort, 'descending'))) > 1) {
            return null;
        }

        $keys = array_column($sort, 'key');

        foreach ($sequences as $sequence) {
            if (array_slice($sequence['keys'], 0, count($keys)) === $keys) {
                return $sequence['keys'];
            }
        }

        return null;
    }

    /**
     * Come sequence(), ma rifiuta invece di restituire null.
     *
     * @param list<array{key: string, descending: bool}> $sort
     * @param list<array{keys: list<string>, index: string}> $sequences
     * @return list<string>
     * @throws ValidationError se nessun indice regge l'ordinamento
     */
    public static function requireTail(array $sort, array $sequences): array
    {
        $tail = self::tailFor($sort, $sequences);

        if ($tail === null) {
            throw new ValidationError(['sort'], 'Ordinamento che nessun indice regge: ' . Sort::write($sort) . '.');
        }

        return $tail;
    }

    /**
     * La clausola ORDER BY della sequenza, con l'identificativo in coda.
     *
     * @param list<string> $columns le colonne, con il prefisso della tabella
     * @param string $identifier la colonna dell'identificativo
     */
    public static function order(array $columns, string $identifier, bool $descending): string
    {
        $pieces = [];

        foreach ([...$columns, $identifier] as $column) {
            $pieces[] = $column . ($descending ? ' DESC' : '');
        }

        return implode(', ', $pieces);
    }

    /**
     * La condizione che riprende dopo l'ultima riga consegnata.
     *
     * @param list<string> $columns le colonne, con il prefisso della tabella
     * @param string $identifier la colonna dell'identificativo
     * @param list<int> $after i valori dell'ultima riga, l'identificativo per ultimo
     * @param array<string, mixed> $params i parametri, a cui si aggiungono i nuovi
     */
    public static function after(
        array $columns,
        string $identifier,
        bool $descending,
        array $after,
        array &$params,
    ): string {
        $all = [...$columns, $identifier];
        $branches = [];

        foreach ($all as $depth => $column) {
            $conditions = [];

            for ($before = 0; $before < $depth; $before++) {
                $name = 'after' . $before . '_' . $depth;
                $conditions[] = $all[$before] . ' = :' . $name;
                $params[$name] = $after[$before];
            }

            $name = 'after' . $depth;
            $conditions[] = $column . ($descending ? ' < :' : ' > :') . $name;
            $params[$name] = $after[$depth];
            $branches[] = '(' . implode(' AND ', $conditions) . ')';
        }

        return '(' . implode(' OR ', $branches) . ')';
    }

    /**
     * Il segnalibro dell'ultima riga: i valori della sequenza e l'identificativo.
     *
     * @param list<string> $columns
     * @param array<string, mixed> $row
     * @return list<int>
     */
    public static function bookmark(array $columns, string $identifier, array $row): array
    {
        $values = [];

        foreach ([...$columns, $identifier] as $column) {
            $values[] = (int) $row[$column];
        }

        return $values;
    }
}
