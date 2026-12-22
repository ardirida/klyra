<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

/**
 * La cache vista da chi la usa: i livelli dal più vicino al più lontano, poi il ricalcolo.
 * Una voce trovata lontano risale nei livelli vicini.
 */
final class Chain
{
    /** Come si dichiara una risposta che non viene da nessun livello. */
    public const COMPUTED = 'computed';

    /** Validità del diritto di calcolare una voce: più del calcolo, meno del tetto di una richiesta. */
    public const CLAIM_SECONDS = 30;

    /** Quanto aspetta, in millisecondi, chi trova la voce già in calcolo; poi calcola da sé. */
    public const WAIT_MILLISECONDS = 2000;

    /** Ogni quanti millisecondi chi aspetta torna a cercare la voce. */
    public const POLL_MILLISECONDS = 50;

    /**
     * Risposte di ogni livello in questa richiesta, più `computed` per i ricalcoli.
     *
     * @var array<string, int>
     */
    private array $answers = [];

    /**
     * Riceve i livelli della cache, dal più veloce al più lento.
     *
     * @param list<Store> $levels dal più vicino al più lontano
     */
    public function __construct(private readonly array $levels)
    {
    }

    /**
     * La voce dal primo livello che ce l'ha, altrimenti calcolata e messa da parte ovunque.
     * Se manca la calcola una sola richiesta per chiave; le altre aspettano poco e poi calcolano.
     *
     * @param callable(): array<string, mixed> $compute
     * @return array{value: array<string, mixed>, cached: bool, level: string}
     */
    public function remember(string $key, callable $compute, int $ttlSeconds): array
    {
        $found = $this->found($key, $ttlSeconds);

        if ($found !== null) {
            return $found;
        }

        [$holder, $busy] = $this->claim($key);

        if ($busy) {
            $deadline = hrtime(true) + self::WAIT_MILLISECONDS * 1000000;

            while (hrtime(true) < $deadline) {
                usleep(self::POLL_MILLISECONDS * 1000);

                $found = $this->found($key, $ttlSeconds);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        try {
            if ($holder !== null) {
                $found = $this->found($key, $ttlSeconds);

                if ($found !== null) {
                    return $found;
                }
            }

            $value = $compute();

            foreach ($this->levels as $level) {
                $level->write($key, $value, $ttlSeconds);
            }
        } finally {
            $holder?->release($key);
        }

        $this->answers[self::COMPUTED] = ($this->answers[self::COMPUTED] ?? 0) + 1;

        return ['value' => $value, 'cached' => false, 'level' => self::COMPUTED];
    }

    /**
     * La voce dal primo livello che ce l'ha, riscritta nei livelli vicini, oppure null.
     *
     * @return array{value: array<string, mixed>, cached: bool, level: string}|null
     */
    private function found(string $key, int $ttlSeconds): ?array
    {
        foreach ($this->levels as $depth => $level) {
            $stored = $level->read($key);

            if ($stored === null) {
                continue;
            }

            for ($nearer = 0; $nearer < $depth; $nearer++) {
                $this->levels[$nearer]->write($key, $stored, $ttlSeconds);
            }

            $this->answers[$level->name()] = ($this->answers[$level->name()] ?? 0) + 1;

            return ['value' => $stored, 'cached' => true, 'level' => $level->name()];
        }

        return null;
    }

    /**
     * Il livello che dà il diritto di calcolare la voce, e se un'altra richiesta lo tiene già.
     *
     * @return array{0: ?Store, 1: bool}
     */
    private function claim(string $key): array
    {
        foreach ($this->levels as $level) {
            $answer = $level->claim($key, self::CLAIM_SECONDS);

            if ($answer === null) {
                continue;
            }

            return $answer ? [$level, false] : [null, true];
        }

        return [null, false];
    }

    /**
     * Risposte di ogni livello e ricalcoli; vuoto se la richiesta non ha usato la catena.
     *
     * @return array<string, int>
     */
    public function answers(): array
    {
        return $this->answers;
    }

    /** Svuota tutti i livelli e dice quante voci ha tolto. Per un conto solo c'è forget(). */
    public function clear(): int
    {
        $removed = 0;

        foreach ($this->levels as $level) {
            $removed += $level->clear();
        }

        return $removed;
    }

    /**
     * Toglie da tutti i livelli le voci di alcuni proprietari e quelle non attribuibili, e dice quante sono.
     *
     * @param list<int> $ownerIds
     */
    public function forget(array $ownerIds): int
    {
        $removed = 0;

        foreach ($this->levels as $level) {
            $removed += $level->forget($ownerIds);
        }

        return $removed;
    }

    /** Quante voci sono più vecchie di un istante, nei livelli che non sfrattano da soli. */
    public function stale(int $before): int
    {
        $count = 0;

        foreach ($this->levels as $level) {
            $count += $level->stale($before);
        }

        return $count;
    }

    /** Toglie le voci più vecchie di un istante, e dice quante ne ha tolte. */
    public function prune(int $before): int
    {
        $removed = 0;

        foreach ($this->levels as $level) {
            $removed += $level->prune($before);
        }

        return $removed;
    }

    /** Quante cose estranee restano nei livelli condivisi, che nessuna pulizia toglierà. */
    public function orphans(): int
    {
        $count = 0;

        foreach ($this->levels as $level) {
            $count += $level->orphans();
        }

        return $count;
    }

    /**
     * La voce dal primo livello che ce l'ha, oppure null, senza mai calcolarla.
     *
     * @return array<string, mixed>|null
     */
    public function peek(string $key, int $ttlSeconds): ?array
    {
        $found = $this->found($key, $ttlSeconds);

        return $found === null ? null : $found['value'];
    }
}
