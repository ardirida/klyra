<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

use Throwable;
use Wf\Core\Logger;

/**
 * La domanda vera al sistema dei nomi: prima i record di posta, poi l'indirizzo del dominio.
 * Dopo il primo guasto non si chiede più, e le risposte restano per il processo.
 */
final class SystemResolver implements Resolver
{
    /** Il nome con cui il risolutore muto entra nel registro. */
    public const EVENT = 'names.silent';

    /** Il bersaglio vuoto con cui un dominio dichiara di non prendere posta. */
    private const NO_MAIL = '';

    /** Le risposte già ottenute in questo processo. @var array<string, string> */
    private array $seen = [];

    /** Se il risolutore ha già smesso di rispondere almeno una volta. */
    private bool $silent = false;

    /** Quante volte il risolutore è stato interrogato in questo processo. */
    private int $asked = 0;

    /**
     * Riceve il registro, l'interruttore per i guasti e, nelle prove, una finta ricerca dei nomi.
     *
     * @param ?\Closure $lookup la funzione di sistema; un'altra solo nelle prove di contratto
     */
    public function __construct(
        private readonly ?Logger $logger = null,
        private readonly ?\Wf\Core\CircuitBreaker $breaker = null,
        private readonly ?\Closure $lookup = null,
    ) {
    }

    /** Se un dominio riceve posta; la stessa domanda si fa una volta sola per richiesta. */
    public function verdictFor(string $domain): string
    {
        return $this->seen[$domain] ??= $this->ask($domain);
    }

    /**
     * Chiede al servizio dei nomi se il dominio riceve posta. Se il servizio è lento o guasto la risposta è «non si
     * sa».
     */
    private function ask(string $domain): string
    {
        if ($this->silent) {
            return self::UNKNOWN;
        }

        if ($this->breaker !== null && $this->breaker->broken(\Wf\Core\CircuitBreaker::NAMES)) {
            return self::UNKNOWN;
        }

        $started = hrtime(true);
        ++$this->asked;

        try {
            $exchangers = $this->records($domain, DNS_MX);

            if ($exchangers !== []) {
                $this->breaker?->succeeded(\Wf\Core\CircuitBreaker::NAMES);

                return $this->verdictOf($exchangers);
            }

            $addresses = $this->records($domain, DNS_A);

            if ($addresses === []) {
                $addresses = $this->records($domain, DNS_AAAA);
            }

            $this->breaker?->succeeded(\Wf\Core\CircuitBreaker::NAMES);

            return $addresses === [] ? self::REFUSES : self::DELIVERS;
        } catch (Throwable $failure) {
            $this->silent = true;
            $this->breaker?->failed(\Wf\Core\CircuitBreaker::NAMES);

            $this->logger?->write(
                Logger::WARNING,
                self::EVENT,
                'failure',
                sprintf(
                    'Il sistema dei nomi non risponde: gli indirizzi passano senza la verifica del dominio. '
                        . 'Domanda %d di questo processo, %d ms. %s',
                    $this->asked,
                    (int) round((hrtime(true) - $started) / 1000000),
                    $failure->getMessage(),
                ),
            );

            return self::UNKNOWN;
        }
    }

    /**
     * Che cosa dicono i record di posta: un solo record vuoto è un rifiuto, altrimenti si lascia passare.
     *
     * @param list<array<string, mixed>> $exchangers
     */
    private function verdictOf(array $exchangers): string
    {
        $refused = false;

        foreach ($exchangers as $exchanger) {
            $target = $exchanger['target'] ?? null;

            if (!is_string($target)) {
                continue;
            }

            if (trim($target, '. ') !== self::NO_MAIL) {
                return self::DELIVERS;
            }

            $refused = true;
        }

        return $refused ? self::REFUSES : self::UNKNOWN;
    }

    /**
     * I record di un tipo, o l'elenco vuoto se il dominio non ne ha. Il falso della funzione è un guasto.
     *
     * @return list<array<string, mixed>>
     */
    private function records(string $domain, int $type): array
    {
        putenv('RES_OPTIONS=timeout:2 attempts:1');

        $found = $this->lookup === null ? dns_get_record($domain, $type) : ($this->lookup)($domain, $type);

        if (!is_array($found)) {
            throw new \RuntimeException('Il sistema dei nomi non ha dato una risposta per il tipo ' . $type . '.');
        }

        return array_values($found);
    }
}
