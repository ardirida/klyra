<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

use Throwable;
use Wf\Core\FileCache;
use Wf\Core\Logger;

/**
 * La cache nel deposito in memoria condiviso fra i processi, solo per dati che si possono perdere.
 * Nessun guasto esce come eccezione, e le voci scadono da sé.
 */
final class SharedStore implements Store
{
    /** Il nome con cui questo livello si dichiara. */
    public const NAME = 'shared';

    /** Il nome con cui i guasti di questo livello entrano nel registro. */
    public const EVENT = 'cache.shared';

    /** Il segmento che separa queste voci dai contatori di frequenza nello stesso deposito. */
    public const SPACE = 'cache';

    /** Il tetto in byte di una voce, in scrittura e in lettura. */
    public const MAX_BYTES = 4194304;

    /** Livelli di annidamento massimi di una voce letta, perché altri processi possono scrivere nel deposito. */
    public const MAX_DEPTH = 8;

    /** Quante voci si chiedono per giro quando si percorre il deposito. */
    public const SCAN_SIZE = 200;

    /** Giri massimi di percorrenza durante lo svuotamento; le voci rimaste scadono da sé. */
    public const MAX_ROUNDS = 1000;

    /** Che cosa distingue il nome del lucchetto di calcolo dal nome della voce. */
    public const CLAIM_SUFFIX = '.claim';

    /**
     * Riceve il collegamento al servizio, la durata delle voci e il registro.
     *
     * @param int $ttlSeconds la scadenza massima di una voce qui
     */
    public function __construct(
        private readonly SharedClient $shared,
        private readonly int $ttlSeconds,
        private readonly Logger $logger,
    ) {
    }

    /** Il nome di questo livello, per il registro e per la diagnostica. */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * Legge un valore dalla cache condivisa. Se il servizio non risponde vale come assente.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array
    {
        $client = $this->client();

        if ($client === null) {
            return null;
        }

        try {
            $body = $client->get($this->named($key));

            if (!is_string($body)) {
                return null;
            }

            if (strlen($body) > self::MAX_BYTES) {
                $this->note('oversize', 'Voce del deposito condiviso oltre il tetto di lettura.');

                return null;
            }

            $decoded = json_decode($body, true, self::MAX_DEPTH);

            if (!is_array($decoded)) {
                $this->note('corrupt', 'Voce del deposito condiviso non decodificabile.');

                return null;
            }

            return $decoded;
        } catch (Throwable $failure) {
            $this->fell('read', $failure);

            return null;
        }
    }

    /**
     * Mette da parte una voce con la scadenza chiesta, mai oltre il tetto di questo livello.
     *
     * @param array<string, mixed> $value
     */
    public function write(string $key, array $value, int $ttlSeconds): bool
    {
        $client = $this->client();

        if ($client === null) {
            return false;
        }

        try {
            $body = json_encode($value, JSON_UNESCAPED_UNICODE);

            if ($body === false) {
                $this->note('encode', 'Voce del deposito condiviso non codificabile.');

                return false;
            }

            if (strlen($body) > self::MAX_BYTES) {
                $this->note('oversize', 'Voce del deposito condiviso oltre il tetto di scrittura.');

                return false;
            }

            return $client->setEx($this->named($key), max(1, min($ttlSeconds, $this->ttlSeconds)), $body) === true;
        } catch (Throwable $failure) {
            $this->fell('write', $failure);

            return false;
        }
    }

    /** Toglie tutte le voci di questa installazione, a giri per prefisso, e dice quante. */
    public function clear(): int
    {
        $client = $this->client();

        if ($client === null) {
            return 0;
        }

        try {
            $pattern = $this->named('*');
            $removed = 0;
            $rounds = 0;
            $cursor = null;

            do {
                $found = $client->scan($cursor, $pattern, self::SCAN_SIZE);
                $rounds++;

                if (is_array($found)) {
                    foreach ($found as $name) {
                        $removed += (int) $client->del($name);
                    }
                }
            } while ((int) $cursor !== 0 && $rounds < self::MAX_ROUNDS);

            if ($rounds >= self::MAX_ROUNDS) {
                $this->note('rounds', 'Percorrenza del deposito condiviso interrotta al tetto dei giri.');
            }

            return $removed;
        } catch (Throwable $failure) {
            $this->fell('clear', $failure);

            return 0;
        }
    }

    /**
     * Toglie le voci di alcuni proprietari e quelle non attribuibili, a giri come lo svuotamento.
     *
     * @param list<int> $ownerIds
     */
    public function forget(array $ownerIds): int
    {
        $client = $this->client();

        if ($client === null) {
            return 0;
        }

        try {
            $space = $this->named('');
            $removed = 0;
            $rounds = 0;
            $cursor = null;

            do {
                $found = $client->scan($cursor, $this->named('*'), self::SCAN_SIZE);
                $rounds++;

                if (is_array($found)) {
                    foreach ($found as $name) {
                        $key = str_replace(SharedClient::SEPARATOR, '.', substr((string) $name, strlen($space)));
                        $owner = FileCache::ownerOf($key);

                        if ($owner === null || in_array($owner, $ownerIds, true)) {
                            $removed += (int) $client->del($name);
                        }
                    }
                }
            } while ((int) $cursor !== 0 && $rounds < self::MAX_ROUNDS);

            if ($rounds >= self::MAX_ROUNDS) {
                $this->note('rounds', 'Percorrenza del deposito condiviso interrotta al tetto dei giri.');
            }

            return $removed;
        } catch (Throwable $failure) {
            $this->fell('forget', $failure);

            return 0;
        }
    }

    /** Niente da contare per età: qui le voci scadono da sé. */
    public function stale(int $before): int
    {
        return 0;
    }

    /** Le scadenze le applica il servizio da sé, quindi qui non c'è niente da potare. */
    public function prune(int $before): int
    {
        return 0;
    }

    /** Il servizio scrive una voce tutta insieme, quindi non ne lascia a metà. */
    public function orphans(): int
    {
        return 0;
    }

    /** Il diritto di calcolare una voce: una scrittura che riesce solo se il nome non esiste, e scade da sé. */
    public function claim(string $key, int $seconds): ?bool
    {
        $client = $this->client();

        if ($client === null) {
            return null;
        }

        try {
            return $client->set($this->named($key . self::CLAIM_SUFFIX), '1', ['nx', 'ex' => max(1, $seconds)]) === true;
        } catch (Throwable $failure) {
            $this->fell('claim', $failure);

            return null;
        }
    }

    /** Lascia andare la prenotazione di chi stava calcolando un valore. */
    public function release(string $key): void
    {
        $client = $this->client();

        if ($client === null) {
            return;
        }

        try {
            $client->del($this->named($key . self::CLAIM_SUFFIX));
        } catch (Throwable $failure) {
            $this->fell('release', $failure);
        }
    }

    /** Il nome di una voce: prefisso:cache:tipo:proprietario:impronta. */
    private function named(string $key): string
    {
        return $this->shared->named(
            self::SPACE . SharedClient::SEPARATOR . str_replace('.', SharedClient::SEPARATOR, $key),
        );
    }

    /** Il client, oppure null se il deposito non c'è o non risponde; si chiede solo quando serve. */
    private function client(): ?\Redis
    {
        return $this->shared->open();
    }

    /** Un guasto durante l'uso: si registra e si chiude il deposito per il resto della richiesta. */
    private function fell(string $outcome, Throwable $failure): void
    {
        $this->shared->close();

        $this->note($outcome, 'Deposito condiviso in avaria: ' . $failure->getMessage());
    }

    /** Una riga di registro per un guasto che non ferma la richiesta. */
    private function note(string $outcome, string $detail): void
    {
        $this->logger->write(Logger::WARNING, self::EVENT, $outcome, $detail);
    }
}
