<?php
declare(strict_types=1);

namespace Wf\Security;

/** Le due trappole di un modulo pubblico: il campo esca e il marcatore di tempo firmato. */
final class FormGate
{
    /** Il campo che deve restare vuoto, con un nome plausibile per non tradirsi. */
    public const DECOY_FIELD = 'website';

    /** Il campo del marcatore firmato. */
    public const STAMP_FIELD = 'form_stamp';

    /** La forma di un marcatore: istante, separatore, firma. */
    public const STAMP_SHAPE = '/^[0-9]{1,10}\\.[0-9a-f]{64}$/';

    /** Sotto questo tempo l'invio è sospetto: due secondi. */
    public const MIN_SECONDS = 2;

    /** Oltre questo tempo il marcatore non vale più: un'ora. */
    public const MAX_SECONDS = 3600;

    /** Gli esiti del controllo, che restano sul server. */
    public const PASSED = GateOutcome::Passed->value;
    public const DECOY_FILLED = GateOutcome::DecoyFilled->value;
    public const TOO_SOON = GateOutcome::TooSoon->value;
    public const STAMP_INVALID = GateOutcome::StampInvalid->value;

    /** L'evento del sospetto nel registro su file. */
    public const SUSPECT_OUTCOME = 'suspect';

    /** Il separatore fra istante e firma. */
    private const SEPARATOR = '.';

    /** Il marcatore: l'istante della pagina e la sua firma. */
    public static function stamp(int $issuedAt, string $key): string
    {
        return $issuedAt . self::SEPARATOR . self::signature($issuedAt, $key);
    }

    /**
     * L'esito del controllo su un invio; il campo esca si guarda per primo.
     *
     * @param array<string, mixed> $form
     */
    public static function verdict(array $form, int $now, string $key): string
    {
        $decoy = $form[self::DECOY_FIELD] ?? '';

        if (!is_string($decoy) || $decoy !== '') {
            return self::DECOY_FILLED;
        }

        $issuedAt = self::issuedAt($form[self::STAMP_FIELD] ?? null, $key);

        if ($issuedAt === null || $issuedAt > $now || $now - $issuedAt > self::MAX_SECONDS) {
            return self::STAMP_INVALID;
        }

        return $now - $issuedAt < self::MIN_SECONDS ? self::TOO_SOON : self::PASSED;
    }

    /** Da quanti secondi la pagina era servita, o null se il marcatore non è credibile. */
    public static function age(mixed $presented, int $now, string $key): ?int
    {
        $issuedAt = self::issuedAt($presented, $key);

        return $issuedAt === null || $issuedAt > $now ? null : $now - $issuedAt;
    }

    /** Se l'esito ferma l'invio: campo esca pieno o marcatore non nostro. */
    public static function refuses(string $verdict): bool
    {
        return $verdict === self::DECOY_FILLED || $verdict === self::STAMP_INVALID;
    }

    /** Se l'esito lascia passare l'invio con un segno: solo sotto la soglia di tempo. */
    public static function suspects(string $verdict): bool
    {
        return $verdict === self::TOO_SOON;
    }

    /** L'istante del marcatore se la firma è giusta, altrimenti null; il confronto è a tempo costante. */
    private static function issuedAt(mixed $presented, string $key): ?int
    {
        if (!is_string($presented)) {
            return null;
        }

        $parts = explode(self::SEPARATOR, $presented);

        if (count($parts) !== 2 || preg_match('/^[0-9]{1,10}$/', $parts[0]) !== 1) {
            return null;
        }

        $issuedAt = (int) $parts[0];

        return hash_equals(self::signature($issuedAt, $key), $parts[1]) ? $issuedAt : null;
    }

    /** La firma del momento in cui il modulo è nato, così nessuno può scriverne uno falso. */
    private static function signature(int $issuedAt, string $key): string
    {
        return hash_hmac('sha256', self::STAMP_FIELD . self::SEPARATOR . $issuedAt, $key);
    }
}
