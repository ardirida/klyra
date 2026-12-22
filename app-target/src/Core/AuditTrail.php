<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Dove finisce la traccia di un'azione, vista da chi la lascia.
 * Le difese registrano ciò che negano, quindi non dipendono dal deposito che proteggono.
 */
interface AuditTrail
{
    /** L'azione è stata permessa ed è andata a buon fine. */
    public const SUCCESS = AuditOutcome::Success->value;

    /** L'azione era permessa e non è riuscita. */
    public const FAILURE = AuditOutcome::Failure->value;

    /** L'azione non era permessa e non è stata eseguita. */
    public const DENIED = AuditOutcome::Denied->value;

    /** I soli esiti che la traccia accetta. */
    public const OUTCOMES = [self::SUCCESS, self::FAILURE, self::DENIED];

    /**
     * Scrive la riga di un'azione già avvenuta senza sollevare: una traccia persa non annulla l'azione.
     *
     * @param string   $event      risorsa punto azione, in inglese
     * @param string   $outcome    uno degli esiti ammessi
     * @param int|null $userId     il soggetto, se c'è
     * @param int|null $resourceId l'oggetto, se ha un identificativo numerico
     */
    public function record(string $event, string $outcome, ?int $userId = null, ?int $resourceId = null): void;

    /**
     * Scrive la riga dentro la transazione e solleva se non entra: niente modifica confermata senza traccia.
     *
     * @param string   $event      risorsa punto azione, in inglese
     * @param string   $outcome    uno degli esiti ammessi
     * @param int|null $userId     il soggetto, se c'è
     * @param int|null $resourceId l'oggetto, se ha un identificativo numerico
     */
    public function recordOrFail(string $event, string $outcome, ?int $userId = null, ?int $resourceId = null): void;
}
