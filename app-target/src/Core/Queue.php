<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le regole della coda dei messaggi: capienza, ritentativi, sospensione ed età massima. Funzioni pure. */
final class Queue
{
    /** Un messaggio che aspetta il proprio turno di consegna. */
    public const PENDING = QueueState::Pending->value;

    /** Un messaggio che non si tenta più; la riga resta con la causa e si può rimettere in lavorazione. */
    public const SUSPENDED = QueueState::Suspended->value;

    /** I due soli stati che una riga della coda può avere. */
    public const STATES = [self::PENDING, self::SUSPENDED];

    /** Quanti messaggi in attesa si accettano: mille vuol dire un consumatore fermo da ore. */
    public const CAPACITY = 1000;

    /** Dopo quanti tentativi falliti un messaggio si sospende: cinque, poco più di un'ora. */
    public const MAX_ATTEMPTS = 5;

    /**
     * Le attese dopo il primo, secondo, terzo e quarto fallimento; il quinto sospende.
     *
     * @var list<int>
     */
    public const BACKOFF_SECONDS = [60, 300, 900, 3600];

    /** Quanti messaggi si tentano in un giro. */
    public const BATCH = 20;

    /** Oltre quale età il messaggio più vecchio indica che l'innesco non arriva più. */
    public const AGE_LIMIT_SECONDS = 3600;

    /** Per quanto si conserva un messaggio sospeso: trenta giorni. */
    public const RETENTION_SECONDS = 2592000;

    /** Larghezza della colonna che conserva la causa di un fallimento. */
    public const CAUSE_MAX = 255;

    /** Il messaggio è entrato in coda. */
    public const ACCEPTED = QueueOutcome::Accepted->value;

    /** Il messaggio non è entrato perché la coda è piena. */
    public const FULL = QueueOutcome::Full->value;

    /** Il messaggio non è entrato perché il destinatario non è un indirizzo. */
    public const UNUSABLE = QueueOutcome::Unusable->value;

    /** Ogni quanti secondi il tetto per destinatario riparte da zero. */
    public const RECIPIENT_WINDOW_SECONDS = 3600;

    /** Quanti messaggi dello stesso genere riceve al massimo una casella nella finestra. */
    public const RECIPIENT_MAX = 10;

    /** Il messaggio non è entrato perché il destinatario ne ha già troppi di recente. */
    public const FLOODED = QueueOutcome::Flooded->value;

    /** I soli esiti che l'ingresso in coda può avere. */
    public const OUTCOMES = [self::ACCEPTED, self::FULL, self::FLOODED, self::UNUSABLE];

    /** Se una casella può ricevere un altro messaggio nella finestra. Pura. */
    public static function acceptsRecipient(int $recent): bool
    {
        return $recent < self::RECIPIENT_MAX;
    }

    /** Il nome con cui l'ingresso in coda entra nel registro. */
    public const EVENT = 'email.queue';

    /** Il nome con cui il ritorno in lavorazione entra nel registro. */
    public const REPROCESS_EVENT = 'email.reprocess';

    /** Il nome con cui l'arretrato oltre soglia entra nel registro, perché il silenzio si possa cercare. */
    public const BACKLOG_EVENT = 'email.backlog';

    /** I posti in fondo alla coda che restano agli avvisi, anche quando il resto l'hanno riempita gli altri generi. */
    public const NOTICE_RESERVE = 200;

    /** Se la coda accetta un altro messaggio di questo genere, contando solo quelli in attesa. Pura. */
    public static function accepts(int $pending, MailKind $kind = MailKind::Notice): bool
    {
        return $pending < ($kind === MailKind::Notice ? self::CAPACITY : self::CAPACITY - self::NOTICE_RESERVE);
    }

    /** Se il rifiuto passa da solo aspettando, a differenza di un indirizzo che non riceve posta. Pura. */
    public static function passes(string $outcome): bool
    {
        return $outcome === self::FULL || $outcome === self::FLOODED;
    }

    /** Fino a quanti secondi casuali si aggiungono all'attesa, per non far ripartire tutto insieme. */
    public const JITTER_SECONDS = 60;

    /** Quando un messaggio appena fallito torna consegnabile. Pura. */
    public static function retryAt(int $attempts, int $now, int $jitter = 0): int
    {
        $step = max(1, $attempts) - 1;
        $waits = self::BACKOFF_SECONDS;
        $last = count($waits) - 1;

        return $now + $waits[min($step, $last)] + max(0, min($jitter, self::JITTER_SECONDS));
    }

    /** Lo stato di un messaggio dopo un tentativo fallito. Pura. */
    public static function stateAfter(int $attempts): string
    {
        return $attempts >= self::MAX_ATTEMPTS ? self::SUSPENDED : self::PENDING;
    }

    /** Se l'età del messaggio più vecchio dice che la coda è ferma; una coda vuota riceve null. Pura. */
    public static function stalled(?int $oldestAgeSeconds): bool
    {
        return $oldestAgeSeconds !== null && $oldestAgeSeconds > self::AGE_LIMIT_SECONDS;
    }

    /** La causa di un fallimento ripulita e tagliata alla colonna. Pura. */
    public static function cause(string $detail): string
    {
        $flat = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $detail);
        $flat = is_string($flat) ? $flat : '';

        $compact = preg_replace('/\s+/', ' ', $flat);
        $compact = trim(is_string($compact) ? $compact : $flat);

        if ($compact === '') {
            return 'causa non dichiarata';
        }

        return mb_strimwidth($compact, 0, self::CAUSE_MAX, '', 'UTF-8');
    }
}
