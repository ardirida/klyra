<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * La richiesta di fermarsi che arriva da fuori.
 * Chi la interroga finisce l'unità di lavoro in mano e non ne prende altre.
 */
final class Signals
{
    /** Se il processo ha ricevuto la richiesta di fermarsi. */
    private bool $stopping = false;

    /** Se i segnali arrivano davvero fin qui. */
    private bool $armed = false;

    /** Se questa installazione sa consegnare i segnali al codice: servono tutte e due le funzioni. */
    public static function available(): bool
    {
        return function_exists('pcntl_async_signals') && function_exists('pcntl_signal');
    }

    /** Si mette in ascolto e dice se ci è riuscita. */
    public function arm(): bool
    {
        if (!self::available()) {
            return false;
        }

        pcntl_async_signals(true);

        $listening = true;

        foreach ([SIGTERM, SIGINT] as $signal) {
            $listening = pcntl_signal($signal, function (): void {
                $this->stopping = true;
            }) && $listening;
        }

        $this->armed = $listening;

        return $listening;
    }

    /** Se qualcuno ha chiesto a questo processo di finire. */
    public function stopping(): bool
    {
        return $this->stopping;
    }

    /** Se l'ascolto è in vigore, cioè se un segnale arriverebbe fin qui. */
    public function armed(): bool
    {
        return $this->armed;
    }
}
