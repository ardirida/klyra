<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il secondo fattore: un codice di sei cifre che cambia ogni trenta secondi.
 *
 * SHA-1 è voluto: lo usano le applicazioni, e in una derivazione con chiave la sua debolezza non conta.
 */
final class Totp
{
    /** Le cifre del codice. */
    public const DIGITS = 6;

    /** La durata di un intervallo, in secondi. */
    public const PERIOD_SECONDS = 30;

    /** Gli intervalli accettati prima e dopo quello corrente: uno per parte. */
    public const DRIFT_STEPS = 1;

    /** I byte del segreto: venti, il minimo dello standard. */
    public const SECRET_BYTES = 20;

    /** La forma di un codice da confrontare. */
    public const SHAPE = '/^[0-9]{6}$/';

    /** La forma di un segreto in base trentadue, senza riempimento. */
    public const SECRET_SHAPE = '/^[A-Z2-7]+$/';

    /** L'alfabeto della base trentadue dello standard. */
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Caratteri per gruppo quando il segreto si mostra. */
    private const GROUP_SIZE = 4;

    private const BITS_PER_BYTE = 8;

    /** I bit di un carattere della base trentadue. */
    private const BITS_PER_CHARACTER = 5;

    /** I caratteri di un blocco: otto caratteri, cinque byte. */
    private const BASE32_BLOCK = 8;

    /** I resti della lunghezza che nessun numero intero di byte produce. */
    private const IMPOSSIBLE_REMAINDERS = [1, 3, 6];

    /** I quattro bit bassi dell'ultimo byte: da dove si legge il codice. */
    private const OFFSET_MASK = 0x0F;

    /** I byte dell'impronta da cui nasce il codice. */
    private const CODE_BYTES = 4;

    /** I trentuno bit che si tengono, tolto il segno. */
    private const CODE_MASK = 0x7FFFFFFF;

    /** La base in cui il codice si scrive. */
    private const DECIMAL_BASE = 10;

    /** Un segreto nuovo, nella forma da trascrivere. */
    public static function newSecret(): string
    {
        return self::encode(random_bytes(self::SECRET_BYTES));
    }

    /** I byte in base trentadue, l'alfabeto che lo standard fissa. */
    public static function encode(string $bytes): string
    {
        $bits = '';

        for ($index = 0, $length = strlen($bytes); $index < $length; $index++) {
            $bits .= str_pad(decbin(ord($bytes[$index])), self::BITS_PER_BYTE, '0', STR_PAD_LEFT);
        }

        $text = '';

        foreach (str_split($bits, self::BITS_PER_CHARACTER) as $chunk) {
            $text .= self::ALPHABET[bindec(str_pad($chunk, self::BITS_PER_CHARACTER, '0', STR_PAD_RIGHT))];
        }

        return $text;
    }

    /** I byte di un segreto in base trentadue, o null; minuscole, spazi e trattini sono ammessi. */
    public static function decode(string $text): ?string
    {
        $clean = strtoupper(str_replace([' ', '-', '=', "\t"], '', $text));

        if ($clean === '' || preg_match(self::SECRET_SHAPE, $clean) !== 1) {
            return null;
        }

        if (in_array(strlen($clean) % self::BASE32_BLOCK, self::IMPOSSIBLE_REMAINDERS, true)) {
            return null;
        }

        $bits = '';

        for ($index = 0, $length = strlen($clean); $index < $length; $index++) {
            $position = strpos(self::ALPHABET, $clean[$index]);

            if ($position === false) {
                return null;
            }

            $bits .= str_pad(decbin($position), self::BITS_PER_CHARACTER, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, self::BITS_PER_BYTE) as $chunk) {
            if (strlen($chunk) === self::BITS_PER_BYTE) {
                $bytes .= chr(bindec($chunk));
            }
        }

        return $bytes;
    }

    /** L'intervallo di un istante: lo stesso che calcola il telefono. */
    public static function stepAt(int $moment): int
    {
        return intdiv($moment, self::PERIOD_SECONDS);
    }

    /** Il codice di un intervallo, o null se il segreto non si legge. */
    public static function codeAt(string $secret, int $step): ?string
    {
        $bytes = self::decode($secret);

        if ($bytes === null || $bytes === '' || $step < 0) {
            return null;
        }

        $digest = hash_hmac('sha1', pack('J', $step), $bytes, true);
        $offset = ord($digest[strlen($digest) - 1]) & self::OFFSET_MASK;

        $word = unpack('N', substr($digest, $offset, self::CODE_BYTES));
        $truncated = (int) ($word[1] ?? 0) & self::CODE_MASK;

        return str_pad(
            (string) ($truncated % (self::DECIMAL_BASE ** self::DIGITS)),
            self::DIGITS,
            '0',
            STR_PAD_LEFT,
        );
    }

    /** Il codice presentato, senza spazi, o null se non ha la forma giusta. */
    public static function presented(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $clean = str_replace([' ', '-', "\t"], '', $value);

        return preg_match(self::SHAPE, $clean) === 1 ? $clean : null;
    }

    /**
     * L'intervallo che ha prodotto il codice, o null: si guarda tutta la finestra e si rifiuta il riuso.
     *
     * @param int|null $lastStep l'ultimo intervallo già speso
     */
    public static function match(string $secret, string $presented, int $now, ?int $lastStep): ?int
    {
        $code = self::presented($presented);

        if ($code === null) {
            return null;
        }

        $current = self::stepAt($now);
        $matched = null;

        for ($offset = -self::DRIFT_STEPS; $offset <= self::DRIFT_STEPS; $offset++) {
            $step = $current + $offset;
            $candidate = self::codeAt($secret, $step);

            if ($candidate !== null && hash_equals($candidate, $code)) {
                $matched = $step;
            }
        }

        if ($matched === null || ($lastStep !== null && $matched <= $lastStep)) {
            return null;
        }

        return $matched;
    }

    /** L'indirizzo con cui un'applicazione riceve il segreto, con ogni parametro dichiarato. */
    public static function uri(string $issuer, string $account, string $secret): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);

        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD_SECONDS,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Il segreto diviso in gruppi, per trascriverlo a mano. */
    public static function grouped(string $secret): string
    {
        $chunks = str_split($secret, self::GROUP_SIZE);

        return $chunks === [] ? '' : implode(' ', $chunks);
    }
}
