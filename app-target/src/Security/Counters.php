<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Dove si contano le richieste di un soggetto e si scrive fino a quando deve aspettare.
 *
 * Nessuna operazione solleva se il deposito manca: si scende sul ripiego.
 */
interface Counters
{
    /** Il nome del posto che conta davvero, letto dalle prove. */
    public function name(): string;

    /**
     * L'attesa in corso per questi soggetti, zero se si può procedere.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function wait(string $action, array $subjects, int $now): int;

    /**
     * Conta una richiesta per soggetto e restituisce il conteggio di ciascuno nella finestra.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     * @return array<string, int> tipo di soggetto verso il conteggio
     */
    public function spend(string $action, array $subjects, int $now, int $window): array;

    /** Impone l'attesa a un soggetto e dice se questa chiamata l'ha spostata in avanti: non si accorcia mai. */
    public function hold(string $action, string $subject, string $print, int $now, int $seconds): bool;
}
