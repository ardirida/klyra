<?php
declare(strict_types=1);

namespace Wf\Core;

use Throwable;

/**
 * La chiusura dichiarata: un file sentinella che ferma il sito, e la sola porta che resta aperta.
 * Nel dubbio il sito resta chiuso.
 */
final class Maintenance
{
    /** Il nome del file sentinella. */
    public const FILE = 'manutenzione';

    /** La dimensione massima del file, in byte; uno più grande chiude lo stesso, senza durata. */
    public const MAX_BYTES = 16;

    /** La durata quando il file non ne dichiara una: un quarto d'ora. */
    public const DEFAULT_MINUTES = 15;

    /** La durata massima dichiarabile, in minuti: un giorno. Oltre vale come non dichiarata. */
    public const MAX_MINUTES = 1440;

    public const MINUTE_SECONDS = 60;

    /** L'attesa minima che si chiede, in secondi. */
    public const MIN_RETRY_SECONDS = 60;

    /** Il codice della risposta durante la chiusura, lo stesso dei casi in cui ha senso riprovare. */
    public const STATUS = 503;

    /** Il titolo con cui la chiusura si annuncia a chi la legge. */
    public const TITLE_TEXT = 'maintenance.title';

    /** Il prefisso delle frasi con cui si dice quanto manca. */
    public const WAIT_TEXT = 'maintenance.wait.';

    /** Le tre forme in cui l'attesa si dice: un minuto, più minuti, oltre il previsto. */
    public const MINUTE = MaintenanceWait::Minute->value;
    public const MINUTES = MaintenanceWait::Minutes->value;
    public const OVERDUE = MaintenanceWait::Overdue->value;

    /** Il nome che porta il numero dentro la frase dell'attesa. */
    public const NUMBER = 'number';

    /** Il nome con cui la chiusura entra nel registro. */
    public const EVENT = 'maintenance.hold';

    /** Il nome con cui il rifiuto si dichiara a chi legge dati invece di pagine. */
    public const REASON = 'maintenance';

    /** L'unico percorso aperto durante la chiusura: la sonda di prontezza, per chi porta il segreto dell'innesco. */
    public const VERIFICATION_PATH = Routes::READINESS;

    /** Il secondo file sentinella: la sola lettura. Se ci sono tutti e due vince la chiusura. */
    public const READ_ONLY_FILE = 'sola-lettura';

    /** Il nome con cui il rifiuto di una scrittura entra nel registro. */
    public const READ_ONLY_EVENT = 'readonly.hold';

    /** Il nome con cui il rifiuto si dichiara a chi legge dati invece di pagine. */
    public const READ_ONLY_REASON = 'read_only';

    /** Il titolo e la frase con cui la sola lettura si annuncia a chi la legge. */
    public const READ_ONLY_TITLE_TEXT = 'readonly.title';
    public const READ_ONLY_TEXT = 'readonly.text';

    /** I metodi che leggono e basta; un invio in sola lettura si rifiuta prima della tabella. */
    public const READING_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /** La forma di una durata dichiarata: cifre e nient'altro. */
    private const MINUTES_SHAPE = '/^[0-9]{1,4}$/';

    /**
     * Quando è cominciata la chiusura del sito e quanti minuti è stata annunciata.
     *
     * @param int $started quando il file è stato scritto
     * @param int $minutes la durata dichiarata
     */
    private function __construct(
        public readonly int $started,
        public readonly int $minutes,
    ) {
    }

    /** La chiusura in vigore, oppure null. Una data illeggibile vale come istante zero. */
    public static function read(string $folder): ?self
    {
        $file = $folder . '/' . self::FILE;

        if (!is_file($file)) {
            return null;
        }

        try {
            $size = filesize($file);
            $body = $size !== false && $size > 0 && $size <= self::MAX_BYTES
                ? file_get_contents($file)
                : false;

            $started = filemtime($file);
        } catch (\ErrorException $failure) {
            clearstatcache(true, $file);

            if (!is_file($file)) {
                return null;
            }

            error_log('wf: file di chiusura presente ma non leggibile: ' . $failure->getMessage());

            return new self(0, self::DEFAULT_MINUTES);
        }

        return new self($started === false ? 0 : $started, self::minutesOf($body === false ? '' : $body));
    }

    /** Se una richiesta passa comunque: serve il percorso, poi il segreto. */
    public static function verifying(string $path, callable $authorised): bool
    {
        return $path === self::VERIFICATION_PATH && $authorised();
    }

    /** I minuti dichiarati da un contenuto; un valore non plausibile vale come non dichiarato. Pura. */
    public static function minutesOf(string $body): int
    {
        $declared = trim($body);

        if (preg_match(self::MINUTES_SHAPE, $declared) !== 1) {
            return self::DEFAULT_MINUTES;
        }

        $minutes = (int) $declared;

        return $minutes >= 1 && $minutes <= self::MAX_MINUTES ? $minutes : self::DEFAULT_MINUTES;
    }

    /** Quanti secondi mancano alla fine dichiarata, oppure null se è passata. */
    public function remaining(int $now): ?int
    {
        $left = $this->minutes * self::MINUTE_SECONDS - max(0, $now - $this->started);

        return $left > 0 ? $left : null;
    }

    /** Fra quanti secondi riprovare; a finestra passata, fra poco. Pura. */
    public static function retryAfter(?int $remaining): int
    {
        return $remaining === null ? self::MIN_RETRY_SECONDS : max(self::MIN_RETRY_SECONDS, $remaining);
    }

    /** I minuti da dichiarare, arrotondati per eccesso. */
    public static function minutesLeft(int $remaining): int
    {
        return (int) ceil($remaining / self::MINUTE_SECONDS);
    }

    /** La chiave della frase sull'attesa; a finestra passata si dice il ritardo. */
    public static function waitKey(?int $remaining): string
    {
        if ($remaining === null) {
            return self::WAIT_TEXT . self::OVERDUE;
        }

        return self::WAIT_TEXT . (self::minutesLeft($remaining) === 1 ? self::MINUTE : self::MINUTES);
    }

    /** Se la sola lettura è in vigore, cioè se il suo file esiste. */
    public static function readOnly(string $folder): bool
    {
        return is_file($folder . '/' . self::READ_ONLY_FILE);
    }

    /** Se un metodo è un invio, che la sola lettura rifiuta. Pura. */
    public static function refusesWrite(string $method): bool
    {
        return !in_array($method, self::READING_METHODS, true);
    }
}
