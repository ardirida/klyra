<?php
declare(strict_types=1);

namespace Wf\Data;

/**
 * La revisione di una riga, per riconoscere una modifica fatta su dati vecchi.
 *
 * Il modulo rimanda la revisione letta; se nel frattempo la riga è cambiata, la scrittura si rifiuta.
 */
final class Version
{
    /** Il campo nascosto del modulo con la revisione letta. */
    public const FIELD = 'version';

    /** La revisione di una riga appena creata. */
    public const FIRST = 1;

    /** Il valore massimo della colonna. */
    public const CEILING = 4294967295;

    /** Quante cifre ha al massimo una revisione. */
    public const DIGITS = 10;

    /** La forma di una revisione inviata: solo cifre. */
    public const SHAPE = '/^[0-9]{1,' . self::DIGITS . '}$/';

    /** Se un numero può essere la revisione di una riga. */
    public static function valid(int $version): bool
    {
        return $version >= self::FIRST && $version <= self::CEILING;
    }

    /**
     * La revisione inviata, o null se manca o è deforme: chi chiama allora rifiuta.
     *
     * @param array<string, mixed> $form
     */
    public static function presented(array $form): ?int
    {
        $value = $form[self::FIELD] ?? null;

        if (is_int($value)) {
            return self::valid($value) ? $value : null;
        }

        if (!is_string($value) || preg_match(self::SHAPE, $value) !== 1) {
            return null;
        }

        $version = (int) $value;

        return self::valid($version) ? $version : null;
    }
}
