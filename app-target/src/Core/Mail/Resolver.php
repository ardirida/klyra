<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

/**
 * Il confine verso il sistema dei nomi, per sapere dove va la posta di un dominio.
 * Tre risposte, perché un guasto del risolutore non deve diventare un rifiuto.
 */
interface Resolver
{
    /** Il dominio dichiara dove va la sua posta. */
    public const DELIVERS = Verdict::Delivers->value;

    /** Il dominio dichiara di non prenderne, oppure non esiste affatto. */
    public const REFUSES = Verdict::Refuses->value;

    /** Non si è potuto chiedere: la risposta manca, non è negativa. */
    public const UNKNOWN = Verdict::Unknown->value;

    /** I soli esiti che questo confine restituisce. */
    public const VERDICTS = [self::DELIVERS, self::REFUSES, self::UNKNOWN];

    /**
     * Che cosa dice il sistema dei nomi della posta di questo dominio. Non solleva.
     *
     * @param string $domain la parte dopo la chiocciola, in minuscolo
     */
    public function verdictFor(string $domain): string;
}
