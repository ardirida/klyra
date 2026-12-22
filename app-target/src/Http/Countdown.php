<?php
declare(strict_types=1);

namespace Wf\Http;

/**
 * L'attesa dichiarata dal server, che la pagina fa scorrere.
 * Si mostra la riapertura e non il tetto, così nessuno regola il ritmo appena sotto.
 */
final class Countdown
{
    /** Secondi che mancano alla riapertura. */
    public const SECONDS = 'data-wf-countdown';

    /** Frase che scorre, con il segnaposto del tempo. */
    public const TEXT = 'data-wf-countdown-text';

    /** Frase di quando l'attesa è finita. */
    public const OVER = 'data-wf-countdown-over';

    /** Azione del modulo che aspetta. */
    public const FORM = 'data-wf-countdown-form';

    /** Segnaposto del tempo, riempito dallo script. */
    public const TIME = '{time}';

    /** Chiavi delle due frasi, uguali per ogni modulo. */
    public const RUNNING_TEXT = 'countdown.running';
    public const OVER_TEXT = 'countdown.over';

    /**
     * Gli attributi dell'attesa, con le frasi del catalogo.
     *
     * @param int $seconds
     * @param string $formAction
     * @return array<string, string>
     */
    public static function declare(Context $context, int $seconds, string $formAction): array
    {
        return self::attributes(
            $seconds,
            $formAction,
            $context->text(self::RUNNING_TEXT),
            $context->text(self::OVER_TEXT),
        );
    }

    /**
     * Gli attributi da stampare; un'attesa negativa vale zero.
     *
     * @param int $seconds
     * @param string $formAction
     * @param string $running
     * @param string $over
     * @return array<string, string>
     */
    public static function attributes(int $seconds, string $formAction, string $running, string $over): array
    {
        return [
            self::SECONDS => (string) max(0, $seconds),
            self::TEXT => $running,
            self::OVER => $over,
            self::FORM => $formAction,
        ];
    }
}
