<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il segreto nel filesystem che entra nella derivazione di ogni password.
 *
 * Chi ha solo una copia del database non prova nemmeno una password. L'impronta porta davanti l'etichetta del pepe.
 */
final class Pepper
{
    /** Lunghezza dell'etichetta: otto cifre esadecimali. */
    public const TAG_LENGTH = 8;

    /** Il segno fra etichetta e impronta, lo stesso che la libreria usa all'inizio dell'impronta. */
    public const SEPARATOR = '$';

    /** Il contesto della derivazione dell'etichetta, separato da ogni altro uso. */
    private const CONTEXT = 'password-pepper-tag';

    /**
     * Riceve il segreto in uso e quelli di prima, che servono a riconoscere le password vecchie.
     *
     * @param string       $current  il pepe delle impronte nuove, vuoto se non c'è
     * @param list<string> $previous i pepi ancora validi
     */
    public function __construct(
        private readonly string $current,
        private readonly array $previous = [],
    ) {
    }

    /** Il pepe dalla configurazione: quello corrente e quello di prima della rotazione. */
    public static function fromValues(string $current, string $previous): self
    {
        return new self($current, $previous === '' ? [] : [$previous]);
    }

    /** L'etichetta di un pepe, vuota per il pepe che non c'è. */
    public static function tag(string $secret): string
    {
        return $secret === '' ? '' : substr(hash_hmac('sha256', self::CONTEXT, $secret), 0, self::TAG_LENGTH);
    }

    /** L'etichetta del pepe corrente. */
    public function label(): string
    {
        return self::tag($this->current);
    }

    /** La password pronta per una impronta nuova, con il pepe corrente. */
    public function seasoned(string $password): string
    {
        return $this->current === '' ? $password : hash_hmac('sha256', $password, $this->current);
    }

    /** La password pronta per il pepe di questa etichetta, o null se nessun pepe la porta: è un rifiuto. */
    public function season(string $password, string $tag): ?string
    {
        if ($tag === '') {
            return $password;
        }

        foreach ([$this->current, ...$this->previous] as $secret) {
            if ($secret !== '' && hash_equals(self::tag($secret), $tag)) {
                return hash_hmac('sha256', $password, $secret);
            }
        }

        return null;
    }

    /** L'impronta con davanti l'etichetta del pepe corrente. */
    public function stamp(string $derived): string
    {
        $label = $this->label();

        return $label === '' ? $derived : $label . self::SEPARATOR . $derived;
    }

    /** L'etichetta di un valore conservato, vuota se non ne ha. */
    public static function tagOf(string $stored): string
    {
        $cut = strpos($stored, self::SEPARATOR);

        return $cut === false || $cut === 0 ? '' : substr($stored, 0, $cut);
    }

    /** L'impronta di un valore conservato, senza etichetta. */
    public static function bodyOf(string $stored): string
    {
        $tag = self::tagOf($stored);

        return $tag === '' ? $stored : substr($stored, strlen($tag) + strlen(self::SEPARATOR));
    }
}
