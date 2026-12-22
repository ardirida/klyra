<?php
declare(strict_types=1);

namespace Wf\Core\Cache;

use Throwable;
use Wf\Core\Logger;

/**
 * La connessione al deposito condiviso, aperta una volta per richiesta e prestata a chi la usa.
 * Ogni guasto dà null, e il prefisso separa le installazioni.
 */
final class SharedClient
{
    /** La classe che l'estensione del client mette a disposizione. */
    public const CLIENT = 'Redis';

    /** Che cosa separa il prefisso dalla chiave nel nome di una voce. */
    public const SEPARATOR = ':';

    /** La forma ammessa per il prefisso di una installazione. */
    public const PREFIX_SHAPE = '/^[a-z0-9][a-z0-9_-]{0,31}$/';

    /** Il nome con cui i guasti di apertura entrano nel registro. */
    public const EVENT = 'cache.shared';

    /** Il client, aperto alla prima richiesta che ne ha bisogno, oppure null. */
    private ?\Redis $client = null;

    /** Se il tentativo di connessione è già avvenuto in questa richiesta. */
    private bool $tried = false;

    /** Indirizzo del servizio, oppure vuoto se non ce n'è uno. */
    private readonly string $host;

    /** Porta, oppure zero quando l'indirizzo è un socket locale. */
    private readonly int $port;

    /** Quanti secondi si aspetta la connessione prima di rinunciare. */
    private readonly int $timeoutSeconds;

    /** Vuota quando il servizio non chiede credenziali. */
    private readonly string $password;

    /**
     * Riceve l'indirizzo del servizio, il prefisso delle chiavi e l'interruttore che lo spegne quando non risponde.
     *
     * @param array{host: string, port: int, timeoutSeconds: int, password: string} $endpoint dove sta il servizio
     * @param string $prefix che cosa distingue le voci di questa installazione
     */
    public function __construct(
        array $endpoint,
        private readonly string $prefix,
        private readonly Logger $logger,
        private readonly ?\Wf\Core\CircuitBreaker $breaker = null,
    ) {
        $this->host = $endpoint['host'];
        $this->port = $endpoint['port'];
        $this->timeoutSeconds = $endpoint['timeoutSeconds'];
        $this->password = $endpoint['password'];
    }

    /** Il client, oppure null se il deposito non c'è o non si raggiunge; si prova una volta per richiesta. */
    public function open(): ?\Redis
    {
        if ($this->tried) {
            return $this->client;
        }

        $this->tried = true;

        $started = hrtime(true);

        if (!$this->usable($started)) {
            return null;
        }

        return $this->connected($started);
    }

    /** Se vale la pena provare: c'è un indirizzo, il prefisso è valido, c'è l'estensione e l'interruttore lo permette. */
    private function usable(int $started): bool
    {
        if ($this->host === '') {
            return false;
        }

        if (preg_match(self::PREFIX_SHAPE, $this->prefix) !== 1) {
            $this->note('prefix', 'Prefisso del deposito condiviso di forma non ammessa.', $started);

            return false;
        }

        if (!class_exists(self::CLIENT)) {
            $this->note('client', 'Estensione del deposito condiviso non installata.', $started);

            return false;
        }

        return !($this->breaker !== null && $this->breaker->broken(\Wf\Core\CircuitBreaker::SHARED));
    }

    /** Apre la connessione e la tiene per la richiesta, oppure registra il guasto e restituisce null. */
    private function connected(int $started): ?\Redis
    {
        try {
            $client = new \Redis();

            if (!$this->reached($client, $started)) {
                $this->breaker?->failed(\Wf\Core\CircuitBreaker::SHARED);

                return null;
            }

            $this->client = $client;
            $this->breaker?->succeeded(\Wf\Core\CircuitBreaker::SHARED);

            return $this->client;
        } catch (Throwable $failure) {
            $this->note('connect', 'Apertura del deposito condiviso fallita: ' . $failure->getMessage(), $started);
            $this->breaker?->failed(\Wf\Core\CircuitBreaker::SHARED);

            return null;
        }
    }

    /** Apre la connessione e presenta le credenziali; su un rifiuto lo registra e dice di no. */
    private function reached(\Redis $client, int $started): bool
    {
        if ($client->pconnect(
            $this->host,
            $this->port,
            (float) $this->timeoutSeconds,
            $this->prefix,
            0,
            (float) $this->timeoutSeconds,
        ) !== true) {
            $this->note('connect', 'Deposito condiviso non raggiungibile.', $started);

            return false;
        }

        if ($this->password !== '' && $client->auth($this->password) !== true) {
            $this->note('auth', 'Deposito condiviso: credenziali rifiutate.', $started);

            return false;
        }

        return true;
    }

    /** Il nome di una voce in un deposito che può servire più installazioni. */
    public function named(string $key): string
    {
        return $this->prefix . self::SEPARATOR . $key;
    }

    /** Chiude il deposito per il resto della richiesta dopo un guasto. */
    public function close(): void
    {
        $this->client = null;
    }

    /** Una riga di registro per un guasto che non ferma la richiesta. */
    private function note(string $outcome, string $detail, int $started): void
    {
        $this->logger->write(
            Logger::WARNING,
            self::EVENT,
            $outcome,
            sprintf(
                '%s Tentativo unico della richiesta, interruttore %s, %d ms.',
                $detail,
                $this->breaker?->phase(\Wf\Core\CircuitBreaker::SHARED) ?? 'assente',
                (int) round((hrtime(true) - $started) / 1000000),
            ),
        );
    }
}
