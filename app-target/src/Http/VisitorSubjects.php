<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Security\Authentication;
use Wf\Security\RateLimit;

/** I soggetti su cui si contano i tentativi di chi non è ancora entrato. */
trait VisitorSubjects
{
    /**
     * L'origine, più l'identità se l'indirizzo è valido, anche senza un conto: così non si scopre quali esistono.
     *
     * @return array<string, string>
     */
    private function subjects(string $presented): array
    {
        $subjects = [RateLimit::ORIGIN => $this->context->originPrint()];
        $email = Authentication::email($presented);

        if ($email !== null) {
            $subjects[RateLimit::IDENTITY] = $this->context->identityPrint($email);
        }

        return $subjects;
    }
}
