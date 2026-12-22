<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

use Wf\Core\FileCache;

/**
 * La cache sul disco della macchina che serve la richiesta.
 * È l'ultimo livello prima del ricalcolo, l'unico presente ovunque e l'unico che fa la pulizia periodica.
 */
final class FileStore implements Store
{
    /** Il nome con cui questo livello si dichiara. */
    public const NAME = 'file';

    /** Si appoggia alla cache su file, che fa il lavoro vero. */
    public function __construct(private readonly FileCache $cache)
    {
    }

    /** Il nome di questo livello, per il registro e per la diagnostica. */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * Legge un valore dal disco, oppure null se non c'è.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array
    {
        return $this->cache->read($key);
    }

    /**
     * La scadenza non si scrive: la voce resta finché la pulizia non la toglie.
     *
     * @param array<string, mixed> $value
     */
    public function write(string $key, array $value, int $ttlSeconds): bool
    {
        return $this->cache->writeIfFirst($key, $value);
    }

    /** Svuota la cache su disco e dice quante voci ha tolto. */
    public function clear(): int
    {
        return $this->cache->clear();
    }

    /**
     * Toglie le voci di alcuni proprietari e dice quante erano.
     *
     * @param list<int> $ownerIds
     */
    public function forget(array $ownerIds): int
    {
        return $this->cache->forget($ownerIds);
    }

    /** Conta le voci più vecchie di un istante, senza toglierle. */
    public function stale(int $before): int
    {
        return $this->cache->stale($before);
    }

    /** Toglie le voci più vecchie di un istante e dice quante erano. */
    public function prune(int $before): int
    {
        return $this->cache->prune($before);
    }

    /** Conta i file della cartella che non sono voci e che nessuna pulizia toglierebbe. */
    public function orphans(): int
    {
        return $this->cache->orphans();
    }

    /** Il diritto di calcolare una voce, con il lucchetto sul disco; un lucchetto abbandonato scade da solo. */
    public function claim(string $key, int $seconds): ?bool
    {
        return $this->cache->claim($key);
    }

    /** Lascia andare la prenotazione di chi stava calcolando un valore. */
    public function release(string $key): void
    {
        $this->cache->unclaim($key);
    }
}
