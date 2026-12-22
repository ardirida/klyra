<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

use Throwable;

/** La consegna vera, con la funzione di sistema verso il servizio di inoltro; il fallimento esce come DeliveryFailure. */
final class SystemTransport implements Transport
{
    /** La causa di un messaggio che il sistema di posta ha rifiutato senza spiegare. */
    public const REFUSED = 'rifiutato dal sistema di posta';

    /**
     * Senza niente usa la posta del sistema; nelle prove riceve una funzione al suo posto.
     *
     * @param ?\Closure $send la funzione di sistema; un'altra solo nelle prove di contratto
     */
    public function __construct(private readonly ?\Closure $send = null)
    {
    }

    /** Consegna il messaggio alla posta del sistema, e solleva se il sistema non lo prende. */
    public function deliver(string $to, string $subject, string $body, string $headers): void
    {
        try {
            $accepted = $this->send === null
                ? mail($to, $subject, $body, $headers)
                : ($this->send)($to, $subject, $body, $headers);
        } catch (Throwable $failure) {
            throw new DeliveryFailure($failure->getMessage(), 0, $failure);
        }

        if ($accepted !== true) {
            throw new DeliveryFailure(self::REFUSED);
        }
    }
}
