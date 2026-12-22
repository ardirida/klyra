<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConfigSchema;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\PasswordReset;
use Wf\Data\Tokens;
use Wf\Data\ReclaimPoints;
use Wf\Security\Token;

/**
 * Il titolare riprende il conto dopo un cambio che non ha fatto lui, dal collegamento dell'avviso che lo annunciava.
 *
 * Chi arriva qui dice che qualcun altro conosce la sua password: il conto torna com'era prima di quel cambio, ogni
 * accesso si chiude e la password si sceglie di nuovo.
 */
final class Reclaim
{
    use LinkPage;

    /** Il prefisso dei testi della pagina. */
    private const TEXT = 'reclaim';

    /** Riceve il contesto della richiesta: da lì vengono configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina del collegamento. */
    public function offer(): Response
    {
        $token = Token::presented($this->context->segment());

        if ($token === null || $this->points()->holderOf(Token::fingerprint($token), $this->context->now()) === null) {
            return $this->expired();
        }

        return Response::html(Response::STATUS_OK, $this->linkPage(self::TEXT, Routes::RECLAIM . '/' . $token));
    }

    /** Riporta indietro il conto, chiude ogni accesso e porta alla scelta della password nuova. */
    public function restore(): Response
    {
        $token = Token::presented($this->context->segment());

        if ($token === null) {
            return $this->expired();
        }

        $reset = Token::newToken();
        $holder = $this->context->atomically(fn (): ?int => $this->restored(Token::fingerprint($token), $reset));

        if ($holder === null) {
            return $this->expired();
        }

        $this->context->endSession();
        $this->context->events()->record(ReclaimPoints::RESTORE_EVENT, EventLog::SUCCESS, $holder);
        $this->context->logger()->write(
            Logger::WARNING,
            ReclaimPoints::RESTORE_EVENT,
            'success',
            'Conto riportato a prima di un cambio, dal collegamento dell\'avviso.',
            $holder,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::RESET . '/' . $reset . '?' . Routes::OUTCOME . '=' . Routes::RECLAIMED,
        );
    }

    /** Il ritorno, la chiusura degli accessi e il collegamento per la password nuova, nella transazione di chi chiama. */
    private function restored(string $print, string $reset): ?int
    {
        $database = $this->context->database();
        $now = $this->context->now();
        $holder = $this->points()->restore(
            $print,
            $this->context->config()->text(ConfigSchema::SECURITY_DECOY_PASSWORD_HASH),
            $now,
        );

        if ($holder === null) {
            return null;
        }

        $this->context->closeAccesses($holder);

        (new PasswordReset($database, new Tokens($database), $this->context->events()))->issue($holder, [
            'print' => Token::fingerprint($reset),
            'expires' => $now + Token::PASSWORD_RESET_SECONDS,
        ], Token::PASSWORD_RESET);

        return $holder;
    }

    /** La risposta a un collegamento che non vale: un esito solo, per non aiutare chi prova a caso. */
    private function expired(): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            ReclaimPoints::RESTORE_EVENT,
            'denied',
            'Collegamento per riprendere il conto scaduto, già usato o sconosciuto.',
        );

        return Response::html(
            Response::STATUS_GONE,
            $this->linkPage(self::TEXT, Routes::RECLAIM . '/', $this->context->text(self::TEXT . '.expired')),
        );
    }

    /** Il deposito dei punti a cui si torna. */
    private function points(): ReclaimPoints
    {
        return new ReclaimPoints($this->context->database());
    }
}
