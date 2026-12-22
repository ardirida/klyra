<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\DependencyError;
use Wf\Core\InvalidConfig;
use Wf\Core\ConfigSchema;

/**
 * La cifratura dei campi sensibili e la sostituzione della chiave.
 *
 * Ogni valore porta versione e identificativo della chiave: la nuova scrive, la vecchia resta per leggere.
 */
final class Encryption
{
    /** Il contesto della sottochiave delle note. */
    public const NOTES = 'movement-notes';

    /** Il contesto della sottochiave del secondo fattore, lo stesso della busta sigillata. */
    public const SECOND_FACTOR = SecretBox::SECOND_FACTOR;

    /** La versione del formato, primo byte di ogni valore. */
    private const VERSION = "\x01";

    /** Byte dell'impronta che identificano la chiave. */
    private const IDENTIFIER_BYTES = 4;

    /** Byte in testa al valore: versione e identificativo della chiave. */
    public const HEAD_LENGTH = 1 + self::IDENTIFIER_BYTES;

    /** L'etichetta da cui nasce l'identificativo di una chiave. */
    private const IDENTIFIER_LABEL = 'key-identifier';

    /** Le chiavi di configurazione, da nominare in un rifiuto. */
    private const CURRENT_SETTING = ConfigSchema::SECURITY_ENCRYPTION_KEY;
    private const RETIRED_SETTING = ConfigSchema::SECURITY_RETIRED_KEYS;

    /**
     * Le chiavi per identificativo; la prima è quella in vigore.
     *
     * @var array<string, string>
     */
    private readonly array $keys;

    /**
     * Riceve la chiave con cui si scrive e quelle vecchie, con cui si legge soltanto.
     *
     * @param list<string> $retired le chiavi che servono solo a leggere
     * @throws InvalidConfig se una chiave è vuota, ripetuta o omonima
     */
    public function __construct(string $current, array $retired = [])
    {
        if ($current === '') {
            throw new InvalidConfig([self::CURRENT_SETTING]);
        }

        $keys = [self::identifierOf($current) => $current];

        foreach ($retired as $key) {
            if ($key === '' || isset($keys[self::identifierOf($key)])) {
                throw new InvalidConfig([self::RETIRED_SETTING]);
            }

            $keys[self::identifierOf($key)] = $key;
        }

        $this->keys = $keys;
    }

    /** Se questa installazione sa cifrare. */
    public static function available(): bool
    {
        return SecretBox::available();
    }

    /** La testa dei valori scritti adesso, per trovare le righe da riscrivere senza leggerle. */
    public function head(): string
    {
        return self::VERSION . array_key_first($this->keys);
    }

    /**
     * Cifra un valore con la chiave in vigore.
     *
     * @throws DependencyError se questa installazione non sa cifrare
     */
    public function protect(string $plain, string $context): string
    {
        return $this->head() . SecretBox::seal($plain, $context, $this->keys[array_key_first($this->keys)]);
    }

    /**
     * Il valore in chiaro, o null: un solo null per ogni motivo, per non aiutare chi manomette.
     *
     * @throws DependencyError se questa installazione non sa decifrare
     */
    public function reveal(string $sealed, string $context): ?string
    {
        if (strlen($sealed) <= self::HEAD_LENGTH || $sealed[0] !== self::VERSION) {
            return null;
        }

        $key = $this->keys[substr($sealed, 1, self::IDENTIFIER_BYTES)] ?? null;

        if ($key === null) {
            return null;
        }

        return SecretBox::open(substr($sealed, self::HEAD_LENGTH), $context, $key);
    }

    /**
     * Lo stesso valore sigillato con la chiave in vigore, o null se non si legge.
     *
     * @throws DependencyError se questa installazione non sa cifrare
     */
    public function rotate(string $sealed, string $context): ?string
    {
        $plain = $this->reveal($sealed, $context);

        return $plain === null ? null : $this->protect($plain, $context);
    }

    /** L'identificativo di una chiave, derivato con un'etichetta propria. */
    private static function identifierOf(string $key): string
    {
        return substr(hash_hmac('sha256', self::IDENTIFIER_LABEL, $key, true), 0, self::IDENTIFIER_BYTES);
    }
}
