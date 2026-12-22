<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

use Wf\Core\FileCache;

/**
 * Le voci già lette in questa richiesta, tenute nell'oggetto e mai nel processo.
 * C'è un tetto sul numero di voci: oltre, esce la più vecchia.
 */
final class MemoryStore implements Store
{
    /** Il nome con cui questo livello si dichiara. */
    public const NAME = 'memory';

    /** Quante voci ci stanno prima che la più vecchia lasci il posto. */
    public const MAX_ENTRIES = 32;

    /** @var array<string, array<string, mixed>> chiave verso voce, in ordine di ingresso */
    private array $entries = [];

    /** Il nome di questo livello, per il registro e per la diagnostica. */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * Legge un valore dalla memoria di questa richiesta, oppure null se non c'è.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array
    {
        return $this->entries[$key] ?? null;
    }

    /**
     * La scadenza non serve: la voce muore con la richiesta.
     *
     * @param array<string, mixed> $value
     */
    public function write(string $key, array $value, int $ttlSeconds): bool
    {
        unset($this->entries[$key]);

        if (count($this->entries) >= self::MAX_ENTRIES) {
            $oldest = array_key_first($this->entries);

            if ($oldest !== null) {
                unset($this->entries[$oldest]);
            }
        }

        $this->entries[$key] = $value;

        return true;
    }

    /** Svuota la memoria di questa richiesta e dice quante voci ha tolto. */
    public function clear(): int
    {
        $removed = count($this->entries);
        $this->entries = [];

        return $removed;
    }

    /**
     * Toglie le voci di alcuni proprietari, e quelle che non dicono di chi sono.
     *
     * @param list<int> $ownerIds
     */
    public function forget(array $ownerIds): int
    {
        $removed = 0;

        foreach (array_keys($this->entries) as $key) {
            $owner = FileCache::ownerOf((string) $key);

            if ($owner === null || in_array($owner, $ownerIds, true)) {
                unset($this->entries[$key]);
                $removed++;
            }
        }

        return $removed;
    }

    /** Niente sopravvive alla richiesta, quindi non c'è niente di vecchio da contare. */
    public function stale(int $before): int
    {
        return 0;
    }

    /** Non c'è niente da potare: la memoria finisce con la richiesta. */
    public function prune(int $before): int
    {
        return 0;
    }

    /** Non resta niente a metà: la memoria finisce con la richiesta. */
    public function orphans(): int
    {
        return 0;
    }

    /** Un livello che non sopravvive alla richiesta non sa coordinarne due. */
    public function claim(string $key, int $seconds): ?bool
    {
        return null;
    }

    /** Nessuna prenotazione da lasciare: la memoria è di una richiesta sola. */
    public function release(string $key): void
    {
    }
}
