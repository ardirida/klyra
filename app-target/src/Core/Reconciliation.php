<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli accordi fra dati che nessun vincolo del database impone, e i loro conteggi.
 * Si conta e non si corregge: una correzione dovrebbe indovinare quale valore è giusto.
 */
final class Reconciliation
{
    /** Un movimento che nomina il conto di un altro proprietario. */
    public const FOREIGN_ACCOUNT = ReconciliationCheck::ForeignAccount->value;

    /** Un movimento il cui importo non è l'ultimo registrato nella sua storia. */
    public const AMOUNT_HISTORY = ReconciliationCheck::AmountHistory->value;

    /** Una sessione scaduta che la pulizia avrebbe già tolto: segno che la pulizia non gira. */
    public const EXPIRED_SESSION = ReconciliationCheck::ExpiredSession->value;

    /** Un file nella cartella dei calcoli che nessuna pulizia riconosce e toglierà. */
    public const ORPHAN_CACHE = ReconciliationCheck::OrphanCache->value;

    /**
     * Gli accordi controllati, dal più grave: prima il denaro, poi la manutenzione.
     *
     * @var list<string>
     */
    public const CHECKS = [
        self::FOREIGN_ACCOUNT,
        self::AMOUNT_HISTORY,
        self::EXPIRED_SESSION,
        self::ORPHAN_CACHE,
    ];

    /**
     * Quanti disaccordi ha contato un giro, in tutto. Pura.
     *
     * @param array<string, array{divergences: int, owners: ?int}> $found
     */
    public static function total(array $found): int
    {
        $total = 0;

        foreach (self::CHECKS as $check) {
            $total += $found[$check]['divergences'] ?? 0;
        }

        return $total;
    }

    /**
     * Gli accordi in disaccordo, nell'ordine dichiarato. Pura.
     *
     * @param array<string, array{divergences: int, owners: ?int}> $found
     * @return list<string>
     */
    public static function diverging(array $found): array
    {
        $names = [];

        foreach (self::CHECKS as $check) {
            if (($found[$check]['divergences'] ?? 0) > 0) {
                $names[] = $check;
            }
        }

        return $names;
    }

    /**
     * I disaccordi trovati, in una riga per il registro tecnico. Pura.
     *
     * @param array<string, array{divergences: int, owners: ?int}> $found
     */
    public static function detail(array $found): string
    {
        $parts = [];

        foreach (self::diverging($found) as $check) {
            $parts[] = $check . '=' . $found[$check]['divergences'];
        }

        return implode(', ', $parts);
    }

    /** L'istante prima del quale una sessione scaduta doveva già sparire. Pura. */
    public static function sweptBy(int $now): int
    {
        return $now - Scheduled::TASKS[Scheduled::SESSIONS] * Scheduled::LATE_FACTOR;
    }
}
