<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Routes;
use Wf\Security\SingleUse;
use Wf\Security\WebAuthn;
use Wf\Security\WebAuthnError;

/** La sfida che una chiave del dispositivo firma, comune all'accesso e alla schermata delle chiavi. */
trait KeyChallenge
{
    /**
     * I byte della sfida emessa dalla pagina, spesi qui: una firma intercettata non si presenta una seconda volta.
     *
     * @param string $binding a chi era destinata: il tagliando del modulo o l'identificativo della sessione
     * @throws WebAuthnError quando manca, è scaduta, è di un altro browser o è già stata usata
     */
    private function challengeFor(string $binding, int $now): string
    {
        $issued = $this->context->form(self::CHALLENGE_FIELD) ?? '';
        $challenge = WebAuthn::challengeOf($issued, $now, $binding, $this->context->key());

        if ($challenge === null) {
            throw new WebAuthnError('Sfida assente, scaduta o emessa per un altro browser.');
        }

        if (!(new SingleUse($this->context->counters()))->take(Routes::SIGN_IN_PASSKEY, $issued, $now)) {
            throw new WebAuthnError('Sfida già usata.');
        }

        return $challenge;
    }
}
