<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Il lato browser della sessione: che cosa viaggia e con quali attributi.
 *
 * Il valore è un numero sorteggiato che vale solo perché una riga della tabella lo riconosce.
 */
final class SessionCookie
{
    /** Il prefisso che lega il cookie all'origine esatta: un sottodominio non può scriverlo. */
    public const HOST_PREFIX = '__Host-';

    /** Il nome non è un segreto: lo è il valore. */
    public const NAME = self::HOST_PREFIX . 'wf_session';

    /** Byte sorteggiati per l'identificativo. */
    private const IDENTIFIER_BYTES = 32;

    /** La forma di un identificativo da cercare. */
    public const IDENTIFIER_SHAPE = '/^[0-9a-f]{64}$/D';

    /** L'identificativo che viaggia: sorteggiato e opaco. */
    public static function newIdentifier(): string
    {
        return bin2hex(random_bytes(self::IDENTIFIER_BYTES));
    }

    /** Un identificativo di forma sbagliata non arriva al database. */
    public static function validShape(string $identifier): bool
    {
        return preg_match(self::IDENTIFIER_SHAPE, $identifier) === 1;
    }

    /**
     * L'identificativo presentato dal browser, o null se manca o ha la forma sbagliata.
     *
     * @param array<string, mixed> $cookies
     */
    public static function presented(array $cookies): ?string
    {
        $value = $cookies[self::NAME] ?? null;

        return is_string($value) && self::validShape($value) ? $value : null;
    }

    /** Quando il browser butta il cookie: la più vicina fra inattività e scadenza assoluta. */
    public static function expiry(int $absoluteDeadline, int $idleDeadline): int
    {
        return min($absoluteDeadline, $idleDeadline);
    }

    /**
     * Gli attributi del cookie, sempre gli stessi: trasporto cifrato, nessun dominio, nessun invio verso terzi.
     *
     * @return array<string, mixed>
     */
    public static function options(int $expiry): array
    {
        return [
            'expires' => $expiry,
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    /** Le stesse opzioni con la scadenza nel passato, per togliere il cookie. */
    public static function clearingOptions(int $now): array
    {
        return self::options($now - 1);
    }
}
