<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/**
 * Il confine verso chi consegna la posta, l'unico punto che parla con l'esterno.
 * Riceve un messaggio già composto: le intestazioni si compongono in un posto solo.
 */
interface Transport
{
    /**
     * Consegna un messaggio già composto, oppure solleva: niente esito da controllare.
     *
     * @param string $subject il titolo già codificato per un'intestazione
     * @param string $headers le intestazioni complete
     * @throws DeliveryFailure se il messaggio non è stato accettato
     */
    public function deliver(string $to, string $subject, string $body, string $headers): void;
}
