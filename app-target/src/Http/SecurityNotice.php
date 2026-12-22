<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConfigSchema;
use Wf\Core\DependencyError;
use Wf\Core\MailKind;
use Wf\Core\Queue;
use Wf\Core\Routes;
use Wf\Data\ReclaimPoints;
use Wf\Data\Users;
use Wf\Security\Token;

/**
 * Gli avvisi al titolare su quello che succede al suo conto.
 */
trait SecurityNotice
{
    /**
     * Compie un cambio delle difese del conto e ne avvisa la casella in vigore fino a quel momento.
     *
     * L'avviso porta il collegamento che riporta il conto a com'era. Cambio e avviso stanno nella stessa transazione:
     * se l'avviso non può partire adesso, il conto non cambia.
     *
     * @template T
     * @param string                $text   il prefisso dei testi del messaggio
     * @param callable(): T         $change il cambio; restituisce falso o null se non c'era niente da cambiare
     * @param array<string, string> $values i valori propri del messaggio
     * @return T l'esito del cambio
     * @throws DependencyError se l'avviso non può partire adesso
     */
    private function changeAndNotify(int $userId, string $text, callable $change, array $values = []): mixed
    {
        return $this->context->atomically(function () use ($userId, $text, $change, $values): mixed {
            $points = new ReclaimPoints($this->context->database());
            $before = $points->capture($userId);
            $outcome = $change();

            if ($before === null || $outcome === null || $outcome === false) {
                return $outcome;
            }

            $token = Token::newToken();
            $points->keep($before, Token::fingerprint($token), $this->context->now());

            $reclaim = $this->context->text('email.reclaim', [
                'number' => (string) intdiv(ReclaimPoints::WINDOW_SECONDS, 3600),
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::RECLAIM . '/' . $token,
            ]);

            if (Queue::passes($this->notify($before['email'], $before['name'], $text, $values, $reclaim))) {
                throw new DependencyError('Avviso di sicurezza non accodato: il cambio che lo accompagna non avviene.');
            }

            return $outcome;
        });
    }

    /**
     * Avvisa il titolare di un fatto che non tocca le difese del conto.
     *
     * @param string                $text   il prefisso dei testi del messaggio
     * @param array<string, string> $values i valori propri del messaggio
     */
    private function announce(int $userId, string $text, array $values = []): void
    {
        $users = new Users($this->context->database());

        $this->notify($users->emailOf($userId), $users->nameOf($userId), $text, $values);
    }

    /**
     * Mette in coda l'avviso: che cosa è successo, da quale dispositivo e, se c'è, come si annulla.
     *
     * @param array<string, string> $values
     * @return string uno degli esiti di Queue
     */
    private function notify(string $email, string $name, string $text, array $values, string $reclaim = ''): string
    {
        if ($email === '') {
            return Queue::UNUSABLE;
        }

        return $this->context->queueMail(
            $email,
            $this->context->text($text . '.subject'),
            $this->context->text($text . '.body', $values + [
                'name' => $name,
                'product' => $this->context->text('app.name'),
                'device' => $this->context->deviceText($this->context->device()),
            ]) . $reclaim,
            MailKind::Notice,
        );
    }
}
