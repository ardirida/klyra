<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * I codici per rientrare quando il telefono del secondo fattore non c'è più.
 *
 * Dieci codici sorteggiati da ottanta bit, in un alfabeto senza segni che si confondono; si mostrano una volta sola.
 */
final class RecoveryCodes
{
    /** Quanti codici nascono insieme. */
    public const BATCH_SIZE = 10;

    /** Sotto questa scorta il prodotto avvisa: tre codici su dieci. */
    public const LOW_WATERMARK = 3;

    /** I caratteri di un codice: sedici, ottanta bit. */
    public const CODE_LENGTH = 16;

    /** Caratteri per gruppo quando il codice si mostra. */
    public const GROUP_SIZE = 4;

    /** La lunghezza del codice con i separatori: è il limite del campo, per chi incolla. */
    public const WRITTEN_LENGTH = 19;

    /** L'alfabeto: trentadue segni senza zero, uno, I e O. */
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** Il separatore dei gruppi, tolto in lettura. */
    private const SEPARATOR = '-';

    /**
     * Dieci codici nuovi, già nella forma in cui si mostrano.
     *
     * @return list<string>
     */
    public static function newBatch(): array
    {
        $codes = [];

        for ($index = 0; $index < self::BATCH_SIZE; $index++) {
            $codes[] = self::grouped(self::newCode());
        }

        return $codes;
    }

    /** Un codice solo, senza separatori. */
    public static function newCode(): string
    {
        $code = '';
        $last = strlen(self::ALPHABET) - 1;

        for ($index = 0; $index < self::CODE_LENGTH; $index++) {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return $code;
    }

    /** Il codice nella forma canonica, o null: spazi, trattini e minuscole sono grafie dello stesso valore. */
    public static function presented(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $clean = strtoupper(str_replace([' ', self::SEPARATOR, "\t"], '', $value));

        return preg_match(self::shape(), $clean) === 1 ? $clean : null;
    }

    /** L'impronta che la tabella conserva al posto del codice canonico. */
    public static function fingerprint(string $code): string
    {
        return hash('sha256', $code);
    }

    /** Il codice diviso in gruppi, per mostrarlo e stamparlo. */
    public static function grouped(string $code): string
    {
        $chunks = str_split($code, self::GROUP_SIZE);

        return $chunks === [] ? '' : implode(self::SEPARATOR, $chunks);
    }

    /** Se i codici rimasti sono pochi abbastanza da dirlo; la soglia sta solo qui. */
    public static function runningLow(int $remaining): bool
    {
        return $remaining <= self::LOW_WATERMARK;
    }

    /** La forma di un codice da confrontare. */
    private static function shape(): string
    {
        return '/^[' . self::ALPHABET . ']{' . self::CODE_LENGTH . '}$/';
    }
}
