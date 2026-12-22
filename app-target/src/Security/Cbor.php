<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * La lettura della forma binaria canonica con cui un dispositivo consegna chiave e attestato.
 *
 * Ogni lettura controlla di avere davanti i byte: un attestato troncato dà un errore preciso.
 */
final class Cbor
{
    /** Le famiglie di valore, nei tre bit alti del primo byte. */
    private const UNSIGNED = 0;
    private const NEGATIVE = 1;
    private const BYTES = 2;
    private const TEXT = 3;
    private const ARRAY_OF = 4;
    private const MAP = 5;
    private const TAG = 6;
    private const SIMPLE = 7;

    /** Elementi massimi di un elenco o di una mappa. */
    private const MAX_ITEMS = 10000;

    /** Profondità massima: un attestato ne ha tre. */
    private const MAX_DEPTH = 16;

    /** Spostamento della famiglia nel primo byte. */
    private const MAJOR_SHIFT = 5;

    /** I cinque bit bassi del primo byte. */
    private const INFO_MASK = 0x1f;

    /** Sotto questo valore il numero sta nel primo byte. */
    private const DIRECT_LIMIT = 24;

    /** Byte che seguono il primo, per ogni lunghezza dichiarabile. */
    private const WIDTHS = [24 => 1, 25 => 2, 26 => 4, 27 => 8];

    /** Il numero più piccolo che richiede quella larghezza nella forma canonica. */
    private const FLOORS = [1 => 24, 2 => 256, 4 => 65536, 8 => 4294967296];

    private const BITS_PER_BYTE = 8;

    private const FALSE_VALUE = 20;

    private const TRUE_VALUE = 21;

    private const NULL_VALUE = 22;

    /**
     * Il valore scritto nei byte, che devono contenerlo per intero e nient'altro.
     *
     * @throws WebAuthnError se i byte non sono un valore canonico completo
     */
    public static function decode(string $bytes): mixed
    {
        [$value, $next] = self::read($bytes, 0, 0);

        if ($next !== strlen($bytes)) {
            throw new WebAuthnError('Byte in eccesso dopo il valore.');
        }

        return $value;
    }

    /**
     * Il valore che comincia a una posizione, e la posizione dove finisce.
     *
     * @return array{0: mixed, 1: int}
     * @throws WebAuthnError se i byte non contengono un valore canonico
     */
    public static function first(string $bytes, int $offset = 0): array
    {
        return self::read($bytes, $offset, 0);
    }

    /**
     * Legge un valore e dice dove finisce. La profondità ha un tetto, così un dato costruito male non esaurisce la
     * memoria.
     *
     * @return array{0: mixed, 1: int} il valore e la posizione successiva
     */
    private static function read(string $bytes, int $offset, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new WebAuthnError('Valore annidato oltre la profondità ammessa.');
        }

        $head = self::byte($bytes, $offset);
        $major = $head >> self::MAJOR_SHIFT;
        $info = $head & self::INFO_MASK;
        $offset++;

        [$count, $offset] = self::argument($bytes, $offset, $info, $major);

        switch ($major) {
            case self::UNSIGNED:
                return [$count, $offset];

            case self::NEGATIVE:
                return [-1 - $count, $offset];

            case self::BYTES:
            case self::TEXT:
                $chunk = self::slice($bytes, $offset, $count);

                if ($major === self::TEXT && !mb_check_encoding($chunk, 'UTF-8')) {
                    throw new WebAuthnError('Testo che non è UTF-8.');
                }

                return [$chunk, $offset + $count];

            case self::ARRAY_OF:
                return self::items($bytes, $offset, $count, $depth);

            case self::MAP:
                return self::map($bytes, $offset, $count, $depth);

            case self::SIMPLE:
                return [self::simple($info), $offset];

            default:
                throw new WebAuthnError('Etichetta che la forma canonica di un attestato non usa.');
        }
    }

    /**
     * Un elenco di valori.
     *
     * @return array{0: list<mixed>, 1: int}
     */
    private static function items(string $bytes, int $offset, int $count, int $depth): array
    {
        if ($count > self::MAX_ITEMS) {
            throw new WebAuthnError('Elenco più lungo di quanto ammesso.');
        }

        $items = [];

        for ($index = 0; $index < $count; $index++) {
            [$items[], $offset] = self::read($bytes, $offset, $depth + 1);
        }

        return [$items, $offset];
    }

    /**
     * Una mappa con chiavi numeri o testi, senza chiavi ripetute.
     *
     * @return array{0: array<int|string, mixed>, 1: int}
     */
    private static function map(string $bytes, int $offset, int $count, int $depth): array
    {
        if ($count > self::MAX_ITEMS) {
            throw new WebAuthnError('Mappa più lunga di quanto ammesso.');
        }

        $map = [];

        for ($index = 0; $index < $count; $index++) {
            [$key, $offset] = self::read($bytes, $offset, $depth + 1);

            if (!is_int($key) && !is_string($key)) {
                throw new WebAuthnError('Chiave di mappa che non è un numero né un testo.');
            }

            if (array_key_exists($key, $map)) {
                throw new WebAuthnError('Chiave di mappa ripetuta.');
            }

            [$map[$key], $offset] = self::read($bytes, $offset, $depth + 1);
        }

        return [$map, $offset];
    }

    /**
     * Il numero dopo il primo byte, scritto nel minor numero di byte.
     *
     * @return array{0: int, 1: int}
     */
    private static function argument(string $bytes, int $offset, int $info, int $major): array
    {
        if ($major === self::SIMPLE) {
            if ($info >= self::DIRECT_LIMIT) {
                throw new WebAuthnError('Valore semplice o frazionario che qui non si legge.');
            }

            return [$info, $offset];
        }

        if ($info < self::DIRECT_LIMIT) {
            return [$info, $offset];
        }

        $width = self::WIDTHS[$info] ?? throw new WebAuthnError('Lunghezza indefinita o riservata.');

        $raw = self::slice($bytes, $offset, $width);
        $value = 0;

        for ($index = 0; $index < $width; $index++) {
            $value = ($value << self::BITS_PER_BYTE) | ord($raw[$index]);
        }

        if ($value < 0) {
            throw new WebAuthnError('Numero più grande di quanto si sappia leggere.');
        }

        $floor = self::FLOORS[$width];

        if ($value < $floor) {
            throw new WebAuthnError('Numero scritto in più byte del necessario.');
        }

        return [$value, $offset + $width];
    }

    /** I tre valori semplici ammessi: vero, falso e niente. */
    private static function simple(int $info): mixed
    {
        return match ($info) {
            self::FALSE_VALUE => false,
            self::TRUE_VALUE => true,
            self::NULL_VALUE => null,
            default => throw new WebAuthnError('Valore semplice che qui non si legge.'),
        };
    }

    /** Il byte a una posizione, oppure un errore se i dati sono finiti. */
    private static function byte(string $bytes, int $offset): int
    {
        if ($offset >= strlen($bytes)) {
            throw new WebAuthnError('Byte finiti prima della fine del valore.');
        }

        return ord($bytes[$offset]);
    }

    /** Un pezzo dei dati, oppure un errore se sono finiti prima. */
    private static function slice(string $bytes, int $offset, int $length): string
    {
        if ($offset + $length > strlen($bytes)) {
            throw new WebAuthnError('Byte finiti prima della fine del valore.');
        }

        return substr($bytes, $offset, $length);
    }
}
