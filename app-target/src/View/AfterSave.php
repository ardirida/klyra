<?php
declare(strict_types=1);

namespace Wf\View;

/**
 * Che cosa succede dopo un salvataggio: si resta, se ne comincia un altro o si torna all'elenco.
 *
 * L'ultima scelta diventa il primo pulsante, quello che esegue Invio.
 */
final class AfterSave
{
    /** Il campo con cui il pulsante dice l'uscita scelta. */
    public const FIELD = 'after';

    public const STAY = AfterSaveChoice::Stay->value;

    public const ANOTHER = AfterSaveChoice::Another->value;

    public const CLOSE = AfterSaveChoice::Close->value;

    /** Le uscite nell'ordine di chi non ha ancora scelto. */
    public const CHOICES = [self::STAY, self::ANOTHER, self::CLOSE];

    public const DEFAULT = self::STAY;

    /** L'uscita scritta, oppure quella predefinita se non è valida. */
    public static function normalise(?string $written): string
    {
        return $written !== null && in_array($written, self::CHOICES, true) ? $written : self::DEFAULT;
    }

    /**
     * Le uscite con quella ricordata per prima.
     *
     * @return list<string>
     */
    public static function ordered(?string $remembered): array
    {
        $first = self::normalise($remembered);
        $others = array_values(array_filter(
            self::CHOICES,
            static fn (string $choice): bool => $choice !== $first,
        ));

        return [$first, ...$others];
    }
}
