<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Quando una password è accettabile, e in quale forma si conserva.
 *
 * Due regole sole: lunghezza minima e confronto con l'elenco delle password diffuse.
 */
final class Password
{
    /** Lunghezza minima, in caratteri. */
    public const MIN_LENGTH = 12;

    /** Lunghezza massima, in byte: è il tetto al costo della derivazione. */
    public const MAX_LENGTH = 512;

    /** Sotto questa lunghezza una parola di contesto non si confronta. */
    public const CONTEXT_MIN = 4;

    /** I motivi del rifiuto, in forma di elenco chiuso. */
    public const TOO_SHORT = PasswordFault::Short->value;
    public const TOO_LONG = PasswordFault::Long->value;
    public const TOO_COMMON = PasswordFault::Common->value;

    /**
     * I parametri della derivazione, dalla configurazione.
     *
     * @return array<string, int>
     */
    public static function cost(int $memoryKib, int $iterations, int $parallelism): array
    {
        return [
            'memory_cost' => $memoryKib,
            'time_cost' => $iterations,
            'threads' => $parallelism,
        ];
    }

    /**
     * Il valore da conservare: il pepe entra prima della derivazione lenta.
     *
     * @param array<string, int> $cost
     */
    public static function hash(string $password, array $cost, Pepper $pepper): string
    {
        return $pepper->stamp(password_hash($pepper->seasoned(self::normalized($password)), PASSWORD_ARGON2ID, $cost));
    }

    /** Il confronto con un valore derivato: il tempo non dipende dall'esito. */
    public static function verify(string $password, string $storedHash, Pepper $pepper): bool
    {
        $password = self::normalized($password);

        $seasoned = $pepper->season($password, Pepper::tagOf($storedHash));

        if ($seasoned === null) {
            password_verify($pepper->seasoned($password), Pepper::bodyOf($storedHash));

            return false;
        }

        return password_verify($seasoned, Pepper::bodyOf($storedHash));
    }

    /** La password in forma NFKC, prima di derivare e di confrontare; senza intl entra com'è. */
    private static function normalized(string $password): string
    {
        if (!class_exists(\Normalizer::class)) {
            return $password;
        }

        $normalized = \Normalizer::normalize($password, \Normalizer::FORM_KC);

        return is_string($normalized) ? $normalized : $password;
    }

    /**
     * Se il valore è stato derivato con parametri o pepe superati.
     *
     * @param array<string, int> $cost
     */
    public static function needsRehash(string $storedHash, array $cost, Pepper $pepper): bool
    {
        return Pepper::tagOf($storedHash) !== $pepper->label()
            || password_needs_rehash(Pepper::bodyOf($storedHash), PASSWORD_ARGON2ID, $cost);
    }

    /** Se la password sta sotto il tetto di byte: si guarda prima di derivare. */
    public static function withinLimit(string $password): bool
    {
        return strlen($password) <= self::MAX_LENGTH;
    }

    /**
     * Tutti i motivi per cui la password non va, vuoto se va bene.
     *
     * @return list<string>
     */
    public static function problems(string $password, ?CommonPasswords $known = null, array $context = []): array
    {
        $problems = [];

        if (self::length($password) < self::MIN_LENGTH) {
            $problems[] = self::TOO_SHORT;
        }

        if (!self::withinLimit($password)) {
            $problems[] = self::TOO_LONG;
        }

        if ($problems === []) {
            $folded = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $password));

            foreach ($context as $word) {
                $needle = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', (string) $word));

                if ($needle !== '' && strlen($needle) >= self::CONTEXT_MIN && str_contains($folded, $needle)) {
                    $problems[] = self::TOO_COMMON;

                    break;
                }
            }
        }

        if ($problems === [] && ($known ?? CommonPasswords::bundled())->contains($password)) {
            $problems[] = self::TOO_COMMON;
        }

        return $problems;
    }

    /** La lunghezza in punti di codice; un valore non valido si conta in byte. */
    private static function length(string $password): int
    {
        $counted = preg_match_all('/./us', $password);

        return is_int($counted) ? $counted : strlen($password);
    }
}
