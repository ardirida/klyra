<?php
declare(strict_types=1);

namespace Wf\Security;

use Wf\Core\Routes;

/**
 * Guardare lo spazio con gli occhi di chi è stato invitato.
 *
 * Dura poco, non cambia niente perché ogni invio è rifiutato, e si dichiara su ogni schermata.
 */
final class Impersonation
{
    /** La chiave dell'osservazione nei dati della sessione. */
    public const DATA_KEY = 'impersonation';

    /** Durata massima: mezz'ora. */
    public const MAX_SECONDS = 1800;

    /** L'inizio dell'osservazione, nel registro delle azioni. */
    public const BEGIN_EVENT = 'impersonation.begin';

    /** La fine, comunque sia arrivata. */
    public const END_EVENT = 'impersonation.end';

    /** Un invio rifiutato durante un'osservazione. */
    public const REFUSE_EVENT = 'impersonation.refuse';

    /**
     * L'osservazione che comincia adesso, con la sua scadenza.
     *
     * @return array{user: int, membership: int, until: int}
     */
    public static function begin(int $userId, int $membershipId, int $now): array
    {
        return [
            'user' => $userId,
            'membership' => $membershipId,
            'until' => $now + self::MAX_SECONDS,
        ];
    }

    /**
     * L'osservazione in corso, oppure null se non c'è, è finita o non si riconosce.
     *
     * @param  array<string, mixed> $data
     * @return array{user: int, membership: int, until: int}|null
     */
    public static function active(array $data, int $now): ?array
    {
        $stored = $data[self::DATA_KEY] ?? null;

        if (!is_array($stored)) {
            return null;
        }

        $userId = $stored['user'] ?? null;
        $membershipId = $stored['membership'] ?? null;
        $until = $stored['until'] ?? null;

        if (!is_int($userId) || !is_int($membershipId) || !is_int($until)) {
            return null;
        }

        if ($userId < 1 || $membershipId < 1 || $now >= $until) {
            return null;
        }

        return ['user' => $userId, 'membership' => $membershipId, 'until' => $until];
    }

    /**
     * I dati della sessione con dentro l'osservazione in corso.
     *
     * @param  array<string, mixed> $data
     * @param  array{user: int, membership: int, until: int} $observation
     * @return array<string, mixed>
     */
    public static function stored(array $data, array $observation): array
    {
        $data[self::DATA_KEY] = $observation;

        return $data;
    }

    /**
     * I dati di sessione senza l'osservazione: la chiave si toglie, non si svuota.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function cleared(array $data): array
    {
        unset($data[self::DATA_KEY]);

        return $data;
    }

    /**
     * Secondi che mancano alla fine, mai meno di zero.
     *
     * @param array{user: int, membership: int, until: int} $observation
     */
    public static function remaining(array $observation, int $now): int
    {
        return max(0, $observation['until'] - $now);
    }

    /** Se una richiesta può proseguire durante l'osservazione: solo le letture, più il ritorno e l'uscita. */
    public static function permits(string $method, string $path): bool
    {
        return $method !== 'POST' || in_array($method . ' ' . $path, self::exempt(), true);
    }

    /**
     * I due invii sempre raggiungibili, presi dai percorsi dichiarati.
     *
     * @return list<string>
     */
    private static function exempt(): array
    {
        return ['POST ' . Routes::MEMBERS_RESTORE, 'POST ' . Routes::SIGN_OUT];
    }
}
