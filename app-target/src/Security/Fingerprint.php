<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * L'impronta con chiave dei valori che identificano una persona.
 *
 * Senza chiave un riassunto si invertirebbe provando tutti i valori possibili.
 */
final class Fingerprint
{
    /** Contesto dell'indirizzo di origine. */
    public const ORIGIN = FingerprintContext::Origin->value;

    /** Contesto della rete dell'indirizzo, separato perché ha un tetto diverso. */
    public const NETWORK = FingerprintContext::Network->value;

    /** Contesto della stringa del browser. */
    public const USER_AGENT = FingerprintContext::UserAgent->value;

    /** Contesto dell'indirizzo di posta presentato. */
    public const IDENTITY = FingerprintContext::Identity->value;

    /** Contesto di chi ha già una sessione, separato perché il valore è di natura diversa. */
    public const USER = FingerprintContext::User->value;

    /** Pura: stesso valore, contesto e chiave danno la stessa impronta. */
    public static function of(string $value, string $context, string $key): string
    {
        $subKey = hash_hmac('sha256', $context, $key, true);

        return hash_hmac('sha256', $value, $subKey);
    }
}
