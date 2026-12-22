<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * La prova di provenienza che si spende, per le azioni il cui danno non si annulla.
 *
 * Nega la ripetizione di un invio critico; il doppio invio nello stesso istante lo ferma l'identificativo di operazione.
 */
final class SingleUse
{
    /** Il nome della spesa fra i contatori, separato da richieste e tentativi. */
    public const ACTION = 'proof.spend';

    /** Il tipo di soggetto della spesa: un invio, non una persona né una rete. */
    public const SUBJECT = SubjectType::Proof->value;

    /** Quanto si ricorda la spesa: la vita assoluta di una sessione. */
    public const LIFETIME_SECONDS = Session::ABSOLUTE_SECONDS;

    /** Il contesto della derivazione dell'impronta. */
    private const CONTEXT = 'single-use-proof';

    /** Riceve il deposito dei conteggi, in cui segna ciò che è già stato usato. */
    public function __construct(private readonly Counters $counters)
    {
    }

    /**
     * L'impronta dell'invio: percorso, valore presentato e campi. Pura.
     *
     * @param array<string, mixed> $form
     */
    public static function print(string $path, string $token, array $form): string
    {
        foreach (Validator::ENVELOPE as $envelope) {
            unset($form[$envelope]);
        }

        ksort($form);

        $body = json_encode($form, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return hash_hmac('sha256', $path . "\0" . $token . "\0" . ($body === false ? '' : $body), self::CONTEXT);
    }

    /**
     * Se questo invio è già stato speso: si chiede prima dell'azione.
     *
     * @param array<string, mixed> $form
     */
    public function spent(string $path, string $token, array $form, int $now): bool
    {
        return $this->counters->wait(
            self::ACTION,
            [self::SUBJECT => self::print($path, $token, $form)],
            $now,
        ) > 0;
    }

    /** Spende un valore e dice se era la prima volta: è una scrittura sola, quindi due invii insieme non passano tutti e due. */
    public function take(string $path, string $value, int $now): bool
    {
        $subjects = [self::SUBJECT => self::print($path, $value, [])];

        return $this->counters->spend(self::ACTION, $subjects, $now, self::LIFETIME_SECONDS)[self::SUBJECT] === 1;
    }

    /**
     * Registra l'invio come speso, solo dopo che l'azione ha avuto effetto.
     *
     * @param array<string, mixed> $form
     */
    public function record(string $path, string $token, array $form, int $now): void
    {
        $print = self::print($path, $token, $form);

        $this->counters->spend(self::ACTION, [self::SUBJECT => $print], $now, self::LIFETIME_SECONDS);
        $this->counters->hold(self::ACTION, self::SUBJECT, $print, $now, self::LIFETIME_SECONDS);
    }
}
