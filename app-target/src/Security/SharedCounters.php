<?php
declare(strict_types=1);

namespace Wf\Security;

use Closure;
use Throwable;
use Wf\Core\Cache\SharedClient;
use Wf\Core\Logger;

/**
 * Il conteggio delle richieste nel deposito condiviso in memoria, con la tabella come ripiego.
 *
 * Se il deposito manca o si guasta si conta sulla tabella con le stesse soglie.
 */
final class SharedCounters implements Counters
{
    /** Il nome di questo posto. */
    public const NAME = 'shared';

    /** L'evento dei guasti di questo livello nel registro. */
    public const EVENT = 'throttle.shared';

    /** Il segmento dei conteggi, separato dalla cache che la chiusura di un conto svuota. */
    public const SPACE = 'count';

    /** Il suffisso della chiave con la fine dell'attesa. */
    public const BLOCK = 'block';

    /** Il ripiego, costruito la prima volta che serve. */
    private ?Counters $table = null;

    /**
     * Riceve il servizio condiviso, il registro e la tabella su cui ripiegare se il servizio manca.
     *
     * @param Closure(): Counters $fallback dove si conta quando il deposito non c'è
     */
    public function __construct(
        private readonly SharedClient $shared,
        private readonly Logger $logger,
        private readonly Closure $fallback,
    ) {
    }

    /** Il deposito in uso adesso: il servizio condiviso, o la tabella se non risponde. */
    public function name(): string
    {
        return $this->shared->open() === null ? $this->table()->name() : self::NAME;
    }

    /**
     * Quanti secondi di blocco restano a chi chiede, oppure zero.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function wait(string $action, array $subjects, int $now): int
    {
        $client = $this->shared->open();

        if ($client === null) {
            return $this->table()->wait($action, $subjects, $now);
        }

        try {
            $wait = 0;

            foreach ($subjects as $subject => $print) {
                $stored = $client->get($this->blockName($action, $subject, $print));

                if (!is_string($stored)) {
                    continue;
                }

                $until = (int) $stored;
                $wait = max($wait, $until > $now ? $until - $now : 0);
            }

            return $wait;
        } catch (Throwable $failure) {
            return $this->fell('wait', $failure)->wait($action, $subjects, $now);
        }
    }

    /**
     * Conta un'azione per ogni soggetto e dice a quanto è arrivato ciascuno.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     * @return array<string, int> tipo di soggetto verso il conteggio della finestra
     */
    public function spend(string $action, array $subjects, int $now, int $window): array
    {
        $client = $this->shared->open();

        if ($client === null) {
            return $this->table()->spend($action, $subjects, $now, $window);
        }

        try {
            $counts = [];

            foreach ($subjects as $subject => $print) {
                $name = $this->countName($action, $subject, $print);

                $client->multi();
                $client->incr($name);
                $client->expire($name, $window, 'NX');
                $replies = $client->exec();

                if (!is_array($replies)) {
                    throw new \RuntimeException('Il conteggio sul deposito condiviso non è stato eseguito.');
                }

                $count = (int) $replies[0];

                $counts[$subject] = min($count, RateLimit::COUNT_CAP);
            }

            return $counts;
        } catch (Throwable $failure) {
            return $this->fell('spend', $failure)->spend($action, $subjects, $now, $window);
        }
    }

    /** Impone l'attesa a un soggetto e dice se questa chiamata l'ha allungata: non si accorcia mai. */
    public function hold(string $action, string $subject, string $print, int $now, int $seconds): bool
    {
        $client = $this->shared->open();

        if ($client === null) {
            return $this->table()->hold($action, $subject, $print, $now, $seconds);
        }

        try {
            $name = $this->blockName($action, $subject, $print);
            $until = $now + $seconds;

            if ($client->set($name, (string) $until, ['NX', 'EX' => $seconds]) === true) {
                return true;
            }

            $stored = $client->get($name);

            if (is_string($stored) && (int) $stored >= $until) {
                return false;
            }

            return $client->setEx($name, $seconds, (string) $until) === true;
        } catch (Throwable $failure) {
            return $this->fell('hold', $failure)->hold($action, $subject, $print, $now, $seconds);
        }
    }

    /** La voce del conteggio di un soggetto. */
    private function countName(string $action, string $subject, string $print): string
    {
        return $this->shared->named(self::SPACE . SharedClient::SEPARATOR . RateLimit::key($action, $subject, $print));
    }

    /** La voce della fine dell'attesa di un soggetto. */
    private function blockName(string $action, string $subject, string $print): string
    {
        return $this->countName($action, $subject, $print) . SharedClient::SEPARATOR . self::BLOCK;
    }

    /** Il ripiego, costruito solo se serve: così il database non si apre per contare. */
    private function table(): Counters
    {
        return $this->table ??= ($this->fallback)();
    }

    /** Un guasto durante l'uso: si registra e si passa al ripiego per il resto della richiesta. */
    private function fell(string $outcome, Throwable $failure): Counters
    {
        $this->shared->close();
        $this->logger->write(
            Logger::WARNING,
            self::EVENT,
            $outcome,
            'Conteggio di frequenza sul deposito condiviso in avaria: ' . $failure->getMessage(),
        );

        return $this->table();
    }
}
