<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/** Doppio di prova del risolutore: risponde da una tabella e conta le domande ricevute. */
final class RecordedResolver implements Resolver
{
    /** I domini chiesti, in ordine, con le ripetizioni. @var list<string> */
    private array $asked = [];

    /**
     * Riceve le risposte già pronte, dominio per dominio, e quella da dare a tutti gli altri.
     *
     * @param array<string, string> $verdicts l'esito per dominio
     * @param string                $fallback l'esito per gli altri domini
     */
    public function __construct(
        private readonly array $verdicts = [],
        private readonly string $fallback = self::DELIVERS,
    ) {
    }

    /** Dà la risposta preparata per un dominio e ricorda che è stata chiesta. */
    public function verdictFor(string $domain): string
    {
        $this->asked[] = $domain;

        return $this->verdicts[$domain] ?? $this->fallback;
    }

    /**
     * I domini chiesti finora, nell'ordine.
     *
     * @return list<string>
     */
    public function asked(): array
    {
        return $this->asked;
    }
}
