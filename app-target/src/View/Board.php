<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * L'ordine dei riquadri del quadro, per importanza e riordinabile.
 *
 * La larghezza dipende dalla posizione, non dal riquadro. L'ordine si conserva come lista di nomi e si ripara
 * da sé.
 */
final class Board
{
    /** Entrate, uscite e quello che resta ogni mese. */
    public const FLOW = BoardCard::Flow->value;

    /** Come si divide quello che entra: necessità, desideri, risparmio. */
    public const RULE = BoardCard::Rule->value;

    /** Dove finiscono i soldi, per etichetta. */
    public const LABELS = BoardCard::Labels->value;

    /** Quali mesi pesano di più. */
    public const SEASON = BoardCard::Season->value;

    /** La fascia del patrimonio nel tempo. */
    public const PROJECTION = BoardCard::Projection->value;

    /** Che cosa scade nei prossimi giorni. */
    public const UPCOMING = BoardCard::Upcoming->value;

    /** I conti, con saldo e parte del totale. */
    public const ACCOUNTS = BoardCard::Accounts->value;

    /**
     * L'ordine dichiarato, per importanza: anche quello dello schermo stretto e della lettura ad alta voce.
     *
     * @var list<string>
     */
    public const DECLARED = [
        self::PROJECTION,
        self::ACCOUNTS,
        self::RULE,
        self::UPCOMING,
        self::FLOW,
        self::SEASON,
        self::LABELS,
    ];

    private const SEPARATOR = ',';

    /**
     * L'ordine in vigore, riparato se il valore conservato è vuoto o sbagliato.
     *
     * @return list<string>
     */
    public static function order(string $stored): array
    {
        $chosen = [];

        foreach (explode(self::SEPARATOR, $stored) as $name) {
            $name = trim($name);

            if (in_array($name, self::DECLARED, true) && !in_array($name, $chosen, true)) {
                $chosen[] = $name;
            }
        }

        foreach (self::DECLARED as $name) {
            if (!in_array($name, $chosen, true)) {
                $chosen[] = $name;
            }
        }

        return $chosen;
    }

    /**
     * L'ordine con un riquadro spostato di un posto; all'estremo non si muove.
     *
     * @param list<string> $order
     * @return list<string>
     */
    public static function moved(array $order, string $name, bool $towardsStart): array
    {
        $at = array_search($name, $order, true);

        if ($at === false) {
            return $order;
        }

        $to = $towardsStart ? $at - 1 : $at + 1;

        if ($to < 0 || $to >= count($order)) {
            return $order;
        }

        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];

        return array_values($order);
    }

    /**
     * Il valore da conservare, vuoto se l'ordine è quello dichiarato.
     *
     * @param list<string> $order
     */
    public static function value(array $order): string
    {
        return $order === self::DECLARED ? '' : implode(self::SEPARATOR, $order);
    }
}
