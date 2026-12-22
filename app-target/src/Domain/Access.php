<?php
declare(strict_types=1);

namespace Wf\Domain;

use RuntimeException;

/**
 * Per quanto vale un ruolo concesso: finché qualcuno lo cambia, o per un tempo dichiarato.
 *
 * Pura: riceve l'istante come argomento.
 */
final class Access
{
    /** Il campo del modulo con la durata del ruolo. */
    public const UNTIL_FIELD = 'until';

    /** Finché qualcuno lo cambia. */
    public const ALWAYS = AccessDuration::Always->value;

    public const DAY = AccessDuration::Day->value;
    public const WEEK = AccessDuration::Week->value;
    public const MONTH = AccessDuration::Month->value;

    /**
     * Le durate ammesse, in secondi, nell'ordine del modulo; la prima è senza fine.
     *
     * @var array<string, ?int>
     */
    public const DURATIONS = [
        self::ALWAYS => null,
        self::DAY => 86400,
        self::WEEK => 604800,
        self::MONTH => 2592000,
    ];

    /**
     * Le durate fra cui si può scegliere.
     *
     * @return list<string>
     */
    public static function choices(): array
    {
        return array_keys(self::DURATIONS);
    }

    /**
     * L'istante in cui il ruolo concesso adesso decade, o null se non decade.
     *
     * @throws RuntimeException se la durata non è una di quelle dichiarate
     */
    public static function until(string $choice, int $now): ?int
    {
        if (!array_key_exists($choice, self::DURATIONS)) {
            throw new RuntimeException('Durata di un accesso fuori dall\'insieme dichiarato: ' . $choice . '.');
        }

        $seconds = self::DURATIONS[$choice];

        return $seconds === null ? null : $now + $seconds;
    }
}
