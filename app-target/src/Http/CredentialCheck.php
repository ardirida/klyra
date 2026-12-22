<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Data\Users;
use Wf\Security\Password;
use Wf\Security\RateLimit;

/**
 * La prova della password e i soggetti dei tentativi, uguali in ogni schermata che la chiede per un gesto sensibile.
 */
trait CredentialCheck
{
    /**
     * Se chi invia conosce la password del conto e se quella password vale ancora.
     * Il tetto di lunghezza si applica prima di derivare.
     */
    private function proven(int $userId, string $presented): bool
    {
        if (!Password::withinLimit($presented)) {
            return false;
        }

        $users = new Users($this->context->database());

        if ($users->passwordDisabled($userId)) {
            return false;
        }

        $stored = $users->credentialOf($userId);

        return $stored !== null && Password::verify($presented, $stored, $this->context->pepper());
    }

    /**
     * I soggetti su cui si contano i tentativi: l'identità e l'origine.
     *
     * @return array<string, string>
     */
    private function subjects(int $userId): array
    {
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];
        $email = (new Users($this->context->database()))->emailOf($userId);

        if ($email !== '') {
            $subjects[RateLimit::IDENTITY] = $this->context->identityPrint($email);
        }

        return $subjects;
    }
}
