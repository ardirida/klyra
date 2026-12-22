<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * La lingua del prodotto e la forma di un codice di lingua.
 * Un codice non valido vale come non dichiarato e si torna alla lingua predefinita.
 */
final class Language
{
    /** La lingua in cui il prodotto parla oggi. */
    public const DEFAULT = 'it';

    /** La lingua di prova: il catalogo italiano scritto al contrario, per vedere se la pagina si specchia. */
    public const MIRROR = 'zz';

    /**
     * Le lingue che si scrivono da destra a sinistra.
     *
     * @var list<string>
     */
    public const RIGHT_TO_LEFT = [self::MIRROR];

    /** I due versi che un documento può dichiarare. */
    public const RTL = 'rtl';
    public const LTR = 'ltr';

    /** Due lettere minuscole, con l'ancora assoluta in fondo: il valore finisce in un'intestazione di posta. */
    public const SHAPE = '/\A[a-z]{2}\z/';

    /** Il codice ricevuto se è valido, altrimenti quello predefinito. */
    public static function normalise(string $language): string
    {
        return preg_match(self::SHAPE, $language) === 1 ? $language : self::DEFAULT;
    }

    /** Il verso di scrittura di una lingua; un codice non valido prende quello della lingua predefinita. */
    public static function direction(string $language): string
    {
        return in_array(self::normalise($language), self::RIGHT_TO_LEFT, true) ? self::RTL : self::LTR;
    }
}
