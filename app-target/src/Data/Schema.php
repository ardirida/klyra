<?php
declare(strict_types=1);

namespace Wf\Data;

/** Controlla che lo schema del database sia quello che il codice si aspetta. */
final class Schema
{
    /**
     * Le migrazioni presenti nel codice e non applicate al database. Pura.
     *
     * Un database più avanti del codice non è un errore: è un ritorno indietro.
     *
     * @param list<int> $present le migrazioni della cartella
     * @param list<int> $applied le migrazioni registrate nel database
     * @return list<int> in ordine crescente
     */
    public static function missing(array $present, array $applied): array
    {
        $missing = array_values(array_diff($present, $applied));
        sort($missing);

        return $missing;
    }

    /**
     * Le migrazioni non ancora applicate, rilette ogni volta dalla cartella.
     *
     * @return list<int> vuoto se lo schema è aggiornato
     */
    public static function pending(Cluster $database, string $folder): array
    {
        $rows = $database->query('SELECT number FROM wf_migrations');

        if ($rows === false) {
            throw new \RuntimeException('Registro delle migrazioni non leggibile.');
        }

        return self::missing(
            array_map(
                static fn (array $migration): int => $migration['number'],
                Migrator::files($folder),
            ),
            array_map(
                static fn (array $row): int => (int) $row['number'],
                $rows->fetchAll(),
            ),
        );
    }
}
