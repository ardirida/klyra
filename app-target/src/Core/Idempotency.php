<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * L'identificativo con cui un invio dichiara di essere lo stesso di prima.
 * Solo il client sa dire che un invio si ripete; qui c'è la forma, con metodi puri.
 */
final class Idempotency
{
    /** Il nome del campo nascosto con cui un modulo porta il proprio identificativo. */
    public const FIELD = 'operation_id';

    /** L'intestazione con cui un invio senza modulo presenta lo stesso valore; obbliga il browser a chiedere permesso. */
    public const HEADER = 'HTTP_X_OPERATION_ID';

    /** La forma ammessa: un UUID di versione 4, che esclude i valori fissi. */
    public const SHAPE = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    /** Per quanti secondi un identificativo resta valido: un giorno. */
    public const WINDOW_SECONDS = 86400;

    /** Il nome di un'operazione, come quello di un evento: risorsa, punto, verbo. */
    public const ACTION_SHAPE = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/';

    /** Quanto può essere lungo il nome di un'operazione, cioè la larghezza della colonna. */
    public const ACTION_LIMIT = 60;

    /** Profondità massima ammessa nell'esito conservato. */
    public const RESULT_DEPTH = 8;

    /** I byte di un identificativo: i centoventotto bit di un UUID. */
    private const KEY_BYTES = 16;

    /** Il byte che porta la versione nei quattro bit alti. */
    private const VERSION_BYTE = 6;

    /** I bit del byte della versione che restano casuali. */
    private const VERSION_MASK = 0x0F;

    /** La versione 4, cioè casuale, nei quattro bit alti. */
    private const VERSION_BITS = 0x40;

    /** Il byte che porta la variante nei due bit alti. */
    private const VARIANT_BYTE = 8;

    /** I bit del byte della variante che restano casuali. */
    private const VARIANT_MASK = 0x3F;

    /** La variante dello standard, 10 nei due bit alti. */
    private const VARIANT_BITS = 0x80;

    /** Le cifre esadecimali dei cinque gruppi della forma scritta, separati da un trattino. */
    private const KEY_GROUPS = [8, 4, 4, 4, 12];

    /** Un identificativo nuovo per il modulo, sorteggiato dal server con il generatore crittografico. */
    public static function newKey(): string
    {
        $bytes = random_bytes(self::KEY_BYTES);

        $bytes[self::VERSION_BYTE] = chr((ord($bytes[self::VERSION_BYTE]) & self::VERSION_MASK) | self::VERSION_BITS);
        $bytes[self::VARIANT_BYTE] = chr((ord($bytes[self::VARIANT_BYTE]) & self::VARIANT_MASK) | self::VARIANT_BITS);

        $hex = bin2hex($bytes);

        $groups = [];
        $at = 0;

        foreach (self::KEY_GROUPS as $length) {
            $groups[] = substr($hex, $at, $length);
            $at += $length;
        }

        return implode('-', $groups);
    }

    /** Se un valore ha la forma di un identificativo di operazione. */
    public static function valid(?string $key): bool
    {
        return $key !== null && preg_match(self::SHAPE, $key) === 1;
    }

    /** Se il nome di un'azione ha la lunghezza e la forma ammesse. */
    public static function validAction(string $action): bool
    {
        return strlen($action) <= self::ACTION_LIMIT && preg_match(self::ACTION_SHAPE, $action) === 1;
    }

    /**
     * L'identificativo presentato dalla richiesta, oppure null; una forma sbagliata vale come assente.
     *
     * @param array<string, mixed> $form
     * @param array<string, mixed> $server
     */
    public static function presented(array $form, array $server): ?string
    {
        $value = $form[self::FIELD] ?? $server[self::HEADER] ?? null;

        return is_string($value) && self::valid($value) ? $value : null;
    }

    /** L'istante prima del quale un identificativo non vale più. */
    public static function cutoff(int $now): int
    {
        return $now - self::WINDOW_SECONDS;
    }

    /**
     * L'esito nella forma in cui si conserva; se non si lascia scrivere solleva.
     *
     * @param array<string, mixed> $result
     */
    public static function writeResult(array $result): string
    {
        return (string) json_encode(
            $result,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            self::RESULT_DEPTH,
        );
    }

    /**
     * L'esito conservato, oppure null: in quel caso chi chiama non riesegue e dichiara il guasto.
     *
     * @return array<string, mixed>|null
     */
    public static function readResult(mixed $stored): ?array
    {
        if (!is_string($stored) || $stored === '') {
            return null;
        }

        $decoded = json_decode($stored, true, self::RESULT_DEPTH);

        return is_array($decoded) ? $decoded : null;
    }
}
