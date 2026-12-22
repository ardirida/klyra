<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\Mail\Mailer;
use Wf\Core\Queue;
use Wf\Data\EventLog;

/**
 * La coda dei messaggi: consegna, stato e rimessa in coda.
 *
 * La usa solo l'innesco. Il corpo dei messaggi non esce mai, perché porta collegamenti validi.
 */
final class Email
{
    /** Il campo con il messaggio da rimettere in coda. */
    public const MESSAGE_FIELD = 'message';

    /** Le cifre massime dell'identificativo. */
    public const ID_DIGITS = 10;

    /** Quanti messaggi sospesi mostrare in una risposta. */
    public const HELD_SHOWN = 50;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /**
     * Consegna un lotto di messaggi in attesa.
     *
     * @return int quanti messaggi ha tentato
     */
    public function dispatch(int $now): int
    {
        $queue = $this->context->mailQueue();

        if (!$queue->lockDispatch()) {
            return 0;
        }

        try {
            $attempted = 0;

            foreach ($queue->due($now, Queue::BATCH) as $message) {
                if (!$queue->claim($message['id'], $message['attempts'], $now)) {
                    continue;
                }

                $logger = $this->context->logger()->inherited($message['correlation']);

                $cause = $this->context->mailer($logger)->send(
                    $message['recipient'],
                    $message['subject'],
                    $message['body'],
                    $message['language'],
                    $message['attempts'] + 1,
                );
                $attempted++;

                $queue->settle($message['id'], $message['attempts'], $cause, $now);

                $this->context->eventsFor($logger)->record(
                    Mailer::EVENT,
                    $cause === null ? EventLog::SUCCESS : EventLog::FAILURE,
                    null,
                    $message['id'],
                );
            }

            return $attempted;
        } finally {
            $queue->releaseDispatch();
        }
    }

    /**
     * Lo stato della coda, con i messaggi fermi ma senza indirizzi in chiaro.
     *
     * @return array{capacity: int, pending: int, suspended: int, oldest_seconds: ?int, stalled: bool, held: list<array<string, mixed>>}
     */
    public function state(): array
    {
        $queue = $this->context->mailQueue();
        $oldest = $queue->oldestWait($this->context->now());

        return [
            'capacity' => Queue::CAPACITY,
            'pending' => $queue->waiting(),
            'suspended' => $queue->held(),
            'oldest_seconds' => $oldest,
            'stalled' => Queue::stalled($oldest),
            'held' => array_map(
                static fn (array $message): array => [
                    'recipient' => Logger::mask($message['recipient']),
                    'cause' => $message['cause'] === null ? null : Logger::mask($message['cause']),
                ] + $message,
                $queue->suspended(self::HELD_SHOWN),
            ),
        ];
    }

    /** Rimette in coda un messaggio sospeso, uno per volta. */
    public function reprocess(int $chosen): bool
    {
        $requeued = $this->context->mailQueue()->reprocess($chosen, $this->context->now());

        $this->context->logger()->write(
            $requeued ? Logger::INFO : Logger::WARNING,
            Queue::REPROCESS_EVENT,
            $requeued ? EventLog::SUCCESS : EventLog::FAILURE,
            $requeued
                ? 'Messaggio sospeso rimesso in coda.'
                : 'Ritorno in coda chiesto per un messaggio che non era sospeso.',
        );
        $this->context->events()->record(
            Queue::REPROCESS_EVENT,
            $requeued ? EventLog::SUCCESS : EventLog::FAILURE,
            null,
            $chosen,
        );

        return $requeued;
    }
}
