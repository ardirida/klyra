<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

/**
 * Un livello di cache. Nessun metodo solleva se il livello manca o si guasta:
 * la lettura dà null, la scrittura falso, e chi chiama scende al livello dopo o ricalcola.
 */
interface Store
{
    /** Il nome del livello, per dire chi ha risposto. */
    public function name(): string;

    /**
     * La voce, oppure null se manca o non si legge.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array;

    /**
     * Mette da parte una voce e dice se ci è riuscito; la scadenza la rispetta chi sa farla scadere.
     *
     * @param array<string, mixed> $value
     */
    public function write(string $key, array $value, int $ttlSeconds): bool;

    /** Svuota il livello per tutti e dice quante voci ha tolto. Per un conto solo c'è forget(). */
    public function clear(): int;

    /**
     * Toglie le voci di alcuni proprietari e quelle senza proprietario leggibile, e dice quante sono.
     *
     * @param list<int> $ownerIds
     */
    public function forget(array $ownerIds): int;

    /** Quante voci sono più vecchie di un istante, senza toglierle; zero per i livelli che non durano. */
    public function stale(int $before): int;

    /** Toglie le voci più vecchie di un istante, e dice quante ne ha tolte. */
    public function prune(int $before): int;

    /** Quante cose estranee restano nel livello senza che una pulizia le tolga; zero se il deposito non è condiviso. */
    public function orphans(): int;

    /**
     * Prende il diritto di calcolare una voce mancante.
     * Vero: è nostro fino a release(). Falso: lo tiene un'altra richiesta. Null: il livello non coordina.
     */
    public function claim(string $key, int $seconds): ?bool;

    /** Restituisce il diritto preso con claim(); se non lo si tiene, non fa niente. */
    public function release(string $key): void;
}
