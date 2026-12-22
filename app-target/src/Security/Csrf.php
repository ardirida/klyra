<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * La prova che una richiesta di modifica è voluta da chi la subisce.
 *
 * Non si conserva: si ricalcola dal riassunto della sessione e dal segreto.
 */
final class Csrf
{
    /** Il campo nascosto che porta la prova. */
    public const FIELD = 'csrf_token';

    /** L'intestazione per gli invii senza modulo: da un'altra origine il browser chiede il permesso prima. */
    public const HEADER = 'HTTP_X_CSRF_TOKEN';

    /** La forma di un valore da confrontare. */
    public const SHAPE = '/^[0-9a-f]{64}$/D';

    /** Il contesto della derivazione, separato da ogni altro uso dello stesso segreto. */
    private const CONTEXT = 'csrf-token';

    /** Il valore di questa sessione, nato dal riassunto e non dall'identificativo. */
    public static function tokenFor(string $sessionPrint, string $key): string
    {
        $subKey = hash_hmac('sha256', self::CONTEXT, $key, true);

        return hash_hmac('sha256', $sessionPrint, $subKey);
    }

    /**
     * Il valore presentato, o null se manca o ha la forma sbagliata: il rifiuto è lo stesso.
     *
     * @param array<string, mixed> $form
     * @param array<string, mixed> $server
     */
    public static function presented(array $form, array $server): ?string
    {
        $value = $form[self::FIELD] ?? $server[self::HEADER] ?? null;

        return is_string($value) && preg_match(self::SHAPE, $value) === 1 ? $value : null;
    }

    /** Il confronto a tempo costante: il tempo non dice quanti caratteri coincidono. */
    public static function matches(string $expected, ?string $presented): bool
    {
        return $presented !== null && hash_equals($expected, $presented);
    }
}
