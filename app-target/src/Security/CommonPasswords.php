<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\DependencyError;

/**
 * L'elenco delle password troppo diffuse per essere accettate.
 *
 * Il file viaggia con l'applicazione e si cerca per salti; se non si legge, la dipendenza è dichiarata mancante.
 */
final class CommonPasswords
{
    /** Il nome del file dell'elenco. */
    private const FILE = 'vendor/common-passwords.txt';

    /** Riceve il file con l'elenco ordinato delle password troppo diffuse. */
    public function __construct(private readonly string $path)
    {
    }

    /**
     * L'elenco di questa installazione: il percorso non viene dalla configurazione, che potrebbe puntare a un file vuoto.
     */
    public static function bundled(): self
    {
        return new self(dirname(__DIR__, 2) . '/' . self::FILE);
    }

    /** Se la password è nell'elenco, con una ricerca per salti sulle posizioni del file. */
    public function contains(string $password): bool
    {
        $needle = self::fold($password);
        $size = $this->size();
        $handle = fopen($this->path, 'rb');

        if ($handle === false) {
            throw new DependencyError($this->unavailable());
        }

        $found = $this->search($handle, $needle, $size);

        fclose($handle);

        return $found;
    }

    /**
     * La ricerca per dimezzamento sul file aperto.
     *
     * @param resource $handle
     */
    private function search($handle, string $needle, int $size): bool
    {
        $low = 0;
        $high = $size;

        while ($low < $high) {
            [$start, $line] = $this->lineAt($handle, $low, $high);

            if ($line === false) {
                break;
            }

            $comparison = strcmp(rtrim($line, "\r\n"), $needle);

            if ($comparison === 0) {
                return true;
            }

            if ($comparison < 0) {
                $next = (int) ftell($handle);

                if ($next <= $low) {
                    break;
                }

                $low = $next;

                continue;
            }

            if ($start <= $low) {
                break;
            }

            $high = $start;
        }

        return false;
    }

    /**
     * La prima riga intera dopo il salto, con la sua posizione.
     *
     * @param resource $handle
     * @return array{0: int, 1: string|false}
     */
    private function lineAt($handle, int $low, int $high): array
    {
        $middle = $low + intdiv($high - $low, 2);
        fseek($handle, $middle);

        if ($middle > $low) {
            fgets($handle);
        }

        $start = (int) ftell($handle);

        if ($start >= $high) {
            $start = $low;
            fseek($handle, $low);
        }

        return [$start, fgets($handle)];
    }

    /** La password nella forma dell'elenco: minuscole latine, senza spazi ai bordi. */
    private static function fold(string $password): string
    {
        return strtolower(trim($password));
    }

    /** La dimensione del file: assente, illeggibile o vuoto danno lo stesso rifiuto. */
    private function size(): int
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            throw new DependencyError($this->unavailable());
        }

        $size = filesize($this->path);

        if ($size === false || $size === 0) {
            throw new DependencyError($this->unavailable());
        }

        return $size;
    }

    /** Il rifiuto: un elenco che non si legge non lascia passare nessuna password. */
    private function unavailable(): string
    {
        return 'Elenco delle password diffuse assente o vuoto: ' . $this->path;
    }
}
