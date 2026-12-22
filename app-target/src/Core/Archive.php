<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/** Più file in un archivio zip composto byte per byte, senza compressione e senza estensioni. Pura. */
final class Archive
{
    /** I quattro byte che aprono l'intestazione di un file dentro l'archivio. */
    private const LOCAL_SIGNATURE = "PK\x03\x04";

    /** Quelli che aprono la sua voce nell'indice finale. */
    private const INDEX_SIGNATURE = "PK\x01\x02";

    /** Quelli che aprono la chiusura dell'indice. */
    private const END_SIGNATURE = "PK\x05\x06";

    /** La versione del formato necessaria: 2.0, che ogni programma sa leggere. */
    private const VERSION = 20;

    /** Il bit che dichiara i nomi in UTF-8, così un accento si legge giusto ovunque. */
    private const UTF8_FLAG = 0x0800;

    /** Il metodo che mette i byte dentro come sono. */
    private const STORED = 0;

    /** Il primo anno che una data del formato sa rappresentare. */
    private const EPOCH_YEAR = 1980;

    /** Quanti file può contenere un archivio composto qui. */
    public const MAX_ENTRIES = 64;

    /** La lunghezza massima di un nome dentro l'archivio. */
    public const MAX_NAME = 100;

    /** Dove comincia l'anno nella data del formato: i sette bit alti, contati dal 1980. */
    private const YEAR_SHIFT = 9;

    /** Dove comincia il mese nella data del formato: i quattro bit dopo i cinque del giorno. */
    private const MONTH_SHIFT = 5;

    /** Dove comincia l'ora nell'ora del formato: i cinque bit alti. */
    private const HOUR_SHIFT = 11;

    /** Dove comincia il minuto nell'ora del formato: i sei bit dopo i cinque dei secondi. */
    private const MINUTE_SHIFT = 5;

    /** La forma di un nome ammesso: lettere, cifre, punto, trattino basso, trattino. */
    private const NAME_SHAPE = '/^[A-Za-z0-9._-]{1,' . self::MAX_NAME . '}$/';

    /** Il bit che mette impronta e dimensioni dopo i byte del file, quando la lunghezza non si conosce prima. */
    private const DEFERRED_FLAG = 0x0008;

    /** I quattro byte che aprono il descrittore scritto dopo i byte di un file. */
    private const DESCRIPTOR_SIGNATURE = "PK\x07\x08";

    /**
     * Come `of`, ma scrive sull'uscita man mano e restituisce i byte scritti.
     *
     * @param iterable<string, iterable<string>> $files nome verso i pezzi del contenuto
     * @return int quanti byte sono partiti
     * @throws RuntimeException se un nome non è ammesso o i file sono troppi
     */
    public static function stream(iterable $files, int $now): int
    {
        [$date, $time] = self::stamp($now);

        $written = 0;
        $index = '';
        $entries = 0;

        foreach ($files as $name => $pieces) {
            $name = (string) $name;

            if (preg_match(self::NAME_SHAPE, $name) !== 1) {
                throw new RuntimeException('Nome non ammesso dentro un archivio: ' . $name . '.');
            }

            if ($entries >= self::MAX_ENTRIES) {
                throw new RuntimeException('Archivio con troppi file: oltre ' . self::MAX_ENTRIES . '.');
            }

            $offset = $written;
            $written += self::put(
                self::LOCAL_SIGNATURE
                . pack('vvvvvVVVvv', self::VERSION, self::UTF8_FLAG | self::DEFERRED_FLAG, self::STORED, $time, $date, 0, 0, 0, strlen($name), 0)
                . $name,
            );

            $hash = hash_init('crc32b');
            $size = 0;

            foreach ($pieces as $piece) {
                hash_update($hash, $piece);
                $size += strlen($piece);
                $written += self::put($piece);
            }

            $crc = (int) hexdec(hash_final($hash));
            $written += self::put(self::DESCRIPTOR_SIGNATURE . pack('VVV', $crc, $size, $size));

            $index .= self::INDEX_SIGNATURE
                . pack('vvvvvvVVVvvvvvVV', self::VERSION, self::VERSION, self::UTF8_FLAG | self::DEFERRED_FLAG, self::STORED, $time, $date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;

            $entries++;
        }

        $written += self::put(
            $index
            . self::END_SIGNATURE
            . pack('vvvvVVv', 0, 0, $entries, $entries, strlen($index), $written, 0),
        );

        return $written;
    }

    /**
     * Manda i byte sull'uscita, li spinge subito alla rete e ne dice il numero.
     *
     * @markup bytes
     */
    private static function put(string $bytes): int
    {
        echo $bytes;
        flush();

        return strlen($bytes);
    }

    /**
     * L'archivio pronto da trasmettere, con i file nell'ordine in cui arrivano.
     *
     * @param array<string, string> $files nome verso contenuto
     * @throws RuntimeException se un nome non è ammesso o i file sono troppi
     */
    public static function of(array $files, int $now): string
    {
        if (count($files) > self::MAX_ENTRIES) {
            throw new RuntimeException('Archivio con troppi file: ' . count($files) . '.');
        }

        [$date, $time] = self::stamp($now);

        $body = '';
        $index = '';
        $entries = 0;

        foreach ($files as $name => $content) {
            $name = (string) $name;

            if (preg_match(self::NAME_SHAPE, $name) !== 1) {
                throw new RuntimeException('Nome non ammesso dentro un archivio: ' . $name . '.');
            }

            $crc = crc32($content);
            $size = strlen($content);

            $offset = strlen($body);

            $body .= self::LOCAL_SIGNATURE
                . pack('vvvvvVVVvv', self::VERSION, self::UTF8_FLAG, self::STORED, $time, $date, $crc, $size, $size, strlen($name), 0)
                . $name
                . $content;

            $index .= self::INDEX_SIGNATURE
                . pack('vvvvvvVVVvvvvvVV', self::VERSION, self::VERSION, self::UTF8_FLAG, self::STORED, $time, $date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;

            $entries++;
        }

        return $body
            . $index
            . self::END_SIGNATURE
            . pack('vvvvVVv', 0, 0, $entries, $entries, strlen($index), strlen($body), 0);
    }

    /**
     * Data e ora nei due interi del formato, lette in tempo universale.
     *
     * @return array{0: int, 1: int}
     */
    private static function stamp(int $now): array
    {
        $parts = array_map(intval(...), explode(' ', gmdate('Y n j G i s', $now)));
        [$year, $month, $day, $hour, $minute, $second] = $parts;

        $year = max($year, self::EPOCH_YEAR);

        return [
            (($year - self::EPOCH_YEAR) << self::YEAR_SHIFT) | ($month << self::MONTH_SHIFT) | $day,
            ($hour << self::HOUR_SHIFT) | ($minute << self::MINUTE_SHIFT) | ($second >> 1),
        ];
    }
}
