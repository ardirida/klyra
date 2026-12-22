<?php
declare(strict_types=1);

namespace Wf\Domain;

use InvalidArgumentException;

/**
 * L'identificativo con cui una riga si nomina fuori dal database, come valore.
 *
 * Il sorteggio sta in Wf\Data\PublicId, che usa queste costanti.
 */
final class PublicIdentifier
{
    /** I caratteri di un identificativo: sedici, ottanta bit. */
    public const LENGTH = 16;

    /** I trentadue segni ammessi, senza zero, uno, I e O. */
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** La forma esatta di un identificativo, senza a capo in coda. */
    public const SHAPE = '/\A[' . self::ALPHABET . ']{' . self::LENGTH . '}\z/';

    /**
     * Riceve un identificativo già controllato: si costruisce solo dal metodo che lo convalida.
     *
     * @throws InvalidArgumentException se il valore non ha la forma di un identificativo
     */
    public function __construct(public readonly string $value)
    {
        if (preg_match(self::SHAPE, $value) !== 1) {
            throw new InvalidArgumentException('Identificativo pubblico fuori forma.');
        }
    }
}
