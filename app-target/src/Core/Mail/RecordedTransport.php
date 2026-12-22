<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/** Doppio di prova della consegna: registra i messaggi e fallisce quando glielo si chiede. */
final class RecordedTransport implements Transport
{
    /** @var list<array{to: string, subject: string, body: string, headers: string}> */
    private array $delivered = [];

    /**
     * Con un motivo scritto qui ogni consegna fallisce per quel motivo.
     *
     * @param ?string $failure la causa con cui rifiutare ogni consegna, oppure null
     */
    public function __construct(private ?string $failure = null)
    {
    }

    /** Cambia comportamento fra una consegna e l'altra, per provare guasto e ripresa. */
    public function fails(?string $cause): void
    {
        $this->failure = $cause;
    }

    /** Ricorda il messaggio invece di spedirlo, oppure finge il guasto chiesto. */
    public function deliver(string $to, string $subject, string $body, string $headers): void
    {
        if ($this->failure !== null) {
            throw new DeliveryFailure($this->failure);
        }

        $this->delivered[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers];
    }

    /**
     * I messaggi ricordati finora, nell'ordine.
     *
     * @return list<array{to: string, subject: string, body: string, headers: string}>
     */
    public function delivered(): array
    {
        return $this->delivered;
    }

    /** Quanti messaggi sono stati ricordati. */
    public function count(): int
    {
        return count($this->delivered);
    }
}
