<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il piccolo calcolo che un modulo pubblico chiede a chi ha già sbagliato, e a nessun altro.
 *
 * La difficoltà cresce con i fallimenti; chi non può calcolare riceve un'attesa equivalente.
 */
final class ProofOfWork
{
    /** Il campo della sfida firmata. */
    public const CHALLENGE_FIELD = 'form_challenge';

    /** Il campo della risposta trovata dal browser. */
    public const SOLUTION_FIELD = 'form_solution';

    /** La forma di una sfida: difficoltà, istante, valore sorteggiato, firma. */
    public const CHALLENGE_SHAPE = '/^[0-9]{1,2}\\.[0-9]{1,10}\\.[0-9a-f]{16}\\.[0-9a-f]{64}$/';

    /** La forma di una risposta: un numero. */
    public const SOLUTION_SHAPE = '/^[0-9]{1,12}$/';

    /** I bit a zero della prima sfida: dodici, invisibili a chi scrive. */
    public const BASE_BITS = 12;

    /** Bit in più a ogni fallimento. */
    public const STEP_BITS = 2;

    /** Il tetto della difficoltà: venti bit, una decina di secondi. */
    public const MAX_BITS = 20;

    /** L'attesa al posto del calcolo, alla prima sfida; raddoppia a ogni fallimento. */
    public const BASE_WAIT_SECONDS = 2;

    /** Il tetto dell'attesa, sotto il minuto: oltre c'è già il blocco. */
    public const MAX_WAIT_SECONDS = 32;

    /** Quanto vive una sfida: dieci minuti. */
    public const LIFETIME_SECONDS = 600;

    /** Byte sorteggiati per la sfida. */
    private const NONCE_BYTES = 8;

    /** Il separatore delle quattro parti di una sfida. */
    private const SEPARATOR = '.';

    /** Il separatore fra valore sorteggiato e risposta, nell'impronta. */
    private const JOIN = ':';

    /** Fin dove si raddoppia l'attesa senza traboccare. */
    private const MAX_SHIFT = 20;

    /** I bit di un byte, dal più alto. */
    private const BITS_PER_BYTE = 8;

    /** La difficoltà per questo numero di fallimenti: zero fallimenti, zero lavoro. */
    public static function bitsFor(int $failures): int
    {
        if ($failures < 1) {
            return 0;
        }

        return min(self::BASE_BITS + self::STEP_BITS * ($failures - 1), self::MAX_BITS);
    }

    /** L'attesa equivalente per chi non può calcolare, sulla stessa scala. */
    public static function waitFor(int $failures): int
    {
        if ($failures < 1) {
            return 0;
        }

        return min(self::BASE_WAIT_SECONDS << min($failures - 1, self::MAX_SHIFT), self::MAX_WAIT_SECONDS);
    }

    /** Una sfida nuova per questa origine: il sorteggio impedisce di riusare una risposta. */
    public static function newChallenge(int $bits, int $issuedAt, string $origin, string $key): string
    {
        return self::compose($bits, $issuedAt, bin2hex(random_bytes(self::NONCE_BYTES)), $origin, $key);
    }

    /**
     * Le parti della sfida confermate dalla firma, che lega anche difficoltà e origine; altrimenti null.
     *
     * @return array{bits: int, issuedAt: int, nonce: string}|null
     */
    public static function opened(mixed $presented, string $origin, string $key): ?array
    {
        if (!is_string($presented) || preg_match(self::CHALLENGE_SHAPE, $presented) !== 1) {
            return null;
        }

        $parts = explode(self::SEPARATOR, $presented);
        $bits = (int) $parts[0];
        $issuedAt = (int) $parts[1];

        return hash_equals(self::compose($bits, $issuedAt, $parts[2], $origin, $key), $presented)
            ? ['bits' => $bits, 'issuedAt' => $issuedAt, 'nonce' => $parts[2]]
            : null;
    }

    /**
     * Se l'invio porta il lavoro richiesto; il tempo della verifica non dipende dalla risposta.
     *
     * @param array{challenge: mixed, solution: mixed} $sent
     */
    public static function solved(array $sent, int $required, int $now, string $origin, string $key): bool
    {
        $solution = $sent['solution'];
        $opened = self::opened($sent['challenge'], $origin, $key);

        if ($opened === null || $opened['bits'] < $required) {
            return false;
        }

        if ($opened['issuedAt'] > $now || $now - $opened['issuedAt'] > self::LIFETIME_SECONDS) {
            return false;
        }

        if (!is_string($solution) || preg_match(self::SOLUTION_SHAPE, $solution) !== 1) {
            return false;
        }

        return self::zeroBits(hash('sha256', $opened['nonce'] . self::JOIN . $solution, true)) >= $required;
    }

    /** Quanti bit a zero apre l'impronta, contati dal primo. */
    public static function zeroBits(string $digest): int
    {
        $count = 0;
        $length = strlen($digest);

        for ($index = 0; $index < $length; $index++) {
            $byte = ord($digest[$index]);

            if ($byte !== 0) {
                for ($bit = self::BITS_PER_BYTE - 1; $bit >= 0; $bit--) {
                    if (($byte >> $bit) === 1) {
                        return $count + (self::BITS_PER_BYTE - 1 - $bit);
                    }
                }
            }

            $count += self::BITS_PER_BYTE;
        }

        return $count;
    }

    /** La sfida composta e firmata. */
    private static function compose(int $bits, int $issuedAt, string $nonce, string $origin, string $key): string
    {
        $body = $bits . self::SEPARATOR . $issuedAt . self::SEPARATOR . $nonce;

        return $body . self::SEPARATOR . hash_hmac('sha256', $body . "\0" . $origin, $key);
    }
}
