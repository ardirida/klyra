<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Dove è finito il tempo di una richiesta: un cronometro con un giro per fase.
 * Si registra solo ciò che sfora il tetto della sua classe o finisce male.
 */
final class Trace
{
    /** Il nome dell'evento con cui la traccia entra nel registro. */
    public const EVENT = 'request.trace';

    /** L'esito di una richiesta servita che ha sforato il proprio tetto. */
    public const SLOW = TraceOutcome::Slow->value;

    /** L'esito di una richiesta che non è stata servita. */
    public const FAILED = TraceOutcome::Failed->value;

    /** L'esito di una richiesta servita in tempo che ha superato il tetto di memoria. */
    public const HEAVY = TraceOutcome::Heavy->value;

    /** Da questo codice in su una richiesta è finita male: un rifiuto lento conta come una pagina lenta. */
    public const FAILING_STATUS = 400;

    /** I nanosecondi di un millisecondo, per leggere hrtime in millisecondi. */
    public const NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /** Il tetto del picco di memoria di una richiesta, in byte: metà del limite predefinito di PHP. */
    public const MEMORY_CEILING_BYTES = 64 * 1024 * 1024;

    /** @var array<string, float> nome della fase verso i millisecondi che è durata */
    private array $phases = [];

    private int $last;

    /** Riceve l'istante in cui la richiesta è cominciata. */
    private function __construct(private readonly int $started)
    {
        $this->last = $started;
    }

    /** Fa partire il cronometro con l'orologio monotono. */
    public static function begin(): self
    {
        return new self(hrtime(true));
    }

    /** Chiude una fase e ne registra la durata; lo stesso nome due volte somma. */
    public function mark(string $phase): void
    {
        $now = hrtime(true);
        $this->phases[$phase] = ($this->phases[$phase] ?? 0.0) + ($now - $this->last) / self::NANOSECONDS_PER_MILLISECOND;
        $this->last = $now;
    }

    /** Quanto è durata la richiesta finora, in millisecondi. */
    public function millis(): float
    {
        return (hrtime(true) - $this->started) / self::NANOSECONDS_PER_MILLISECOND;
    }

    /**
     * Quanto è durata ogni fase della richiesta, nell'ordine.
     *
     * @return array<string, float> le fasi chiuse finora, nell'ordine in cui sono state chiuse
     */
    public function phases(): array
    {
        return $this->phases;
    }

    /** Se la richiesta merita una riga: per errore, memoria oltre il tetto o durata oltre quello della classe. Pura. */
    public static function sampled(?int $budgetMillis, float $totalMillis, int $status, int $peakBytes = 0): bool
    {
        if ($status >= self::FAILING_STATUS) {
            return true;
        }

        if ($peakBytes > self::MEMORY_CEILING_BYTES) {
            return true;
        }

        return $budgetMillis !== null && $totalMillis > $budgetMillis;
    }

    /** L'esito della riga: prima il fallimento, poi la lentezza, poi la memoria. Pura. */
    public static function outcome(?int $budgetMillis, float $totalMillis, int $status): string
    {
        if ($status >= self::FAILING_STATUS) {
            return self::FAILED;
        }

        return $budgetMillis !== null && $totalMillis > $budgetMillis ? self::SLOW : self::HEAVY;
    }

    /**
     * Il testo della riga: totale, tetto, database, memoria e fasi in ordine. Pura.
     *
     * @param array<string, float> $phases fase verso millisecondi
     */
    public static function detail(
        array $phases,
        int $statements,
        float $queryMillis,
        float $totalMillis,
        ?int $budgetMillis,
        int $peakBytes = 0,
    ): string {
        $pieces = [
            'total=' . self::figure($totalMillis) . 'ms',
            'budget=' . ($budgetMillis === null ? 'none' : $budgetMillis . 'ms'),
            'db=' . self::figure($queryMillis) . 'ms',
            'queries=' . $statements,
        ];

        if ($peakBytes > 0) {
            $pieces[] = 'memory=' . self::figure($peakBytes / 1048576) . 'MB';
            $pieces[] = 'ceiling=' . intdiv(self::MEMORY_CEILING_BYTES, 1048576) . 'MB';
        }

        foreach ($phases as $name => $millis) {
            $pieces[] = $name . '=' . self::figure($millis) . 'ms';
        }

        return implode(' ', $pieces);
    }

    /** Millisecondi con un decimale e il punto, qualunque sia la lingua della macchina. Pura. */
    private static function figure(float $millis): string
    {
        return number_format($millis, 1, '.', '');
    }
}
