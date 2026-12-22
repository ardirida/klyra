<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Queue;

/** La messa in coda di un messaggio chiesto da un modulo pubblico, comune a recupero e registrazione. */
trait MailPost
{
    /**
     * Mette un messaggio in coda e dice se ci è entrato. Chi usa il modulo non lo viene a sapere, per non dire niente
     * sugli indirizzi.
     */
    private function post(string $to, string $subject, string $body): bool
    {
        return $this->context->queueMail($to, $subject, $body, self::MAIL_KIND) === Queue::ACCEPTED;
    }
}
