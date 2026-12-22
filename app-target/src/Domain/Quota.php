<?php
declare(strict_types=1);

namespace Wf\Domain;

use RuntimeException;

/**
 * Quante righe si possono tenere in ogni collezione, e l'avviso prima del limite.
 *
 * Il limite ferma solo la creazione: quello che c'è resta leggibile, modificabile e cancellabile. Pura.
 */
final class Quota
{
    /** Conti aperti massimi; gli archiviati non contano. */
    public const ACCOUNTS = 200;

    /** Movimenti massimi, compresi i sospesi. */
    public const RECURRING = 2000;

    /** Obiettivi massimi, compresi quelli chiusi. */
    public const GOALS = 100;

    /** Scenari massimi. */
    public const SCENARIOS = 50;

    /** Finanziamenti massimi. */
    public const LOANS = 50;

    /** La quota oltre cui compare l'avviso. */
    public const WARNING_PERCENT = 80;

    /**
     * Lo stato di una quota: usato, rimasto, vicino e finito, mai insieme.
     *
     * @return array{used: int, limit: int, left: int, percent: int, near: bool, full: bool}
     */
    public static function state(int $used, int $limit): array
    {
        if ($limit < 1) {
            throw new RuntimeException('Limite di quota non positivo: ' . $limit . '.');
        }

        $counted = max(0, $used);
        $percent = intdiv($counted * 100, $limit);
        $full = $counted >= $limit;

        return [
            'used' => $counted,
            'limit' => $limit,
            'left' => max(0, $limit - $counted),
            'percent' => $percent,
            'near' => !$full && $percent >= self::WARNING_PERCENT,
            'full' => $full,
        ];
    }
}
