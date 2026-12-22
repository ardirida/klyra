<?php
declare(strict_types=1);

namespace Wf\Security;

use RuntimeException;
use Wf\Core\Routes;
use Wf\Core\AuditTrail;

/**
 * Quante richieste sono troppe, per chi le manda e su che cosa.
 *
 * Conta le richieste per classe di rotta su origine, identità e rete; l'attesa raddoppia fino al tetto.
 */
final class Throttle
{
    /** La finestra del conteggio, in secondi. */
    public const WINDOW_SECONDS = 300;

    /** Quante richieste concede una finestra, per classe di rotta. */
    public const ALLOWANCES = [
        Routes::READ => 200,
        Routes::LISTING => 60,
        Routes::LOOKUP => 100,
        Routes::WRITE => 50,
        Routes::BULK => 10,
        Routes::REPORT => 25,
    ];

    /** Quanto il tetto di una rete è più largo di quello di un indirizzo: otto volte. */
    public const NETWORK_FACTOR = 8;

    /** La prima attesa e il suo tetto, in secondi. */
    public const FIRST_BLOCK_SECONDS = 60;
    public const MAX_BLOCK_SECONDS = RateLimit::BLOCK_SECONDS;

    /** Oltre questi sforamenti la durata non raddoppia più. */
    public const MAX_DOUBLINGS = 20;

    /** Il prefisso del conteggio delle richieste nella tabella, separato dalle azioni di accesso. */
    public const PREFIX = 'rate.';

    /** Gli eventi del conteggio nel registro delle azioni. */
    public const BLOCK_EVENT = 'throttle.block';
    public const DENY_EVENT = 'throttle.deny';

    /** Il prefisso delle frasi dell'attesa. */
    public const WAIT_TEXT = 'throttle.blocked.';

    /** Il segnaposto del numero nella frase dell'attesa. */
    public const NUMBER = 'number';

    /** Riceve il deposito dei conteggi e il registro delle azioni. */
    public function __construct(
        private readonly Counters $counters,
        private readonly AuditTrail $events,
    ) {
    }

    /**
     * I soggetti della richiesta: origine sempre, identità con una sessione, rete se l'indirizzo lo permette. Pura.
     *
     * @return array<string, string> tipo di soggetto verso l'impronta
     */
    public static function subjects(?string $userPrint, string $originPrint, string $networkPrint = ''): array
    {
        $subjects = [RateLimit::ORIGIN => $originPrint];

        if ($networkPrint !== '') {
            $subjects[RateLimit::NETWORK] = $networkPrint;
        }

        if ($userPrint !== null) {
            $subjects[RateLimit::IDENTITY] = $userPrint;
        }

        return $subjects;
    }

    /** Quante richieste concede la classe di una rotta; una classe sconosciuta solleva. Pura. */
    public static function allowanceOf(string $limit, string $subject = RateLimit::ORIGIN): int
    {
        if (!isset(self::ALLOWANCES[$limit])) {
            throw new RuntimeException('Classe di frequenza sconosciuta: ' . $limit . '.');
        }

        return self::ALLOWANCES[$limit] * ($subject === RateLimit::NETWORK ? self::NETWORK_FACTOR : 1);
    }

    /** L'attesa dopo l'ennesima richiesta di una classe, zero dentro il tetto. Pura. */
    public static function waitAfter(string $limit, int $used, string $subject = RateLimit::ORIGIN): int
    {
        $allowance = self::allowanceOf($limit, $subject);

        if ($used <= $allowance) {
            return 0;
        }

        $overruns = $used - $allowance;

        if ($overruns > self::MAX_DOUBLINGS) {
            return self::MAX_BLOCK_SECONDS;
        }

        return min(self::MAX_BLOCK_SECONDS, self::FIRST_BLOCK_SECONDS << ($overruns - 1));
    }

    /** Quale frase del catalogo dice questa attesa. Pura. */
    public static function waitKey(int $wait): string
    {
        return self::WAIT_TEXT . RateLimit::shapeOf($wait);
    }

    /**
     * Conta la richiesta e dice quanto aspettare; chi è già in attesa non si conta.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function check(string $limit, array $subjects, int $now, ?int $userId = null): int
    {
        $action = self::PREFIX . $limit;
        $pending = $this->counters->wait($action, $subjects, $now);

        if ($pending > 0) {
            return $pending;
        }

        $wait = 0;

        foreach ($this->counters->spend($action, $subjects, $now, self::WINDOW_SECONDS) as $subject => $used) {
            $seconds = self::waitAfter($limit, $used, $subject);

            if ($seconds === 0) {
                continue;
            }

            if ($this->counters->hold($action, $subject, $subjects[$subject], $now, $seconds)) {
                $this->events->record(self::BLOCK_EVENT, AuditTrail::DENIED, $userId);
            }

            $wait = max($wait, $seconds);
        }

        return $wait;
    }
}
