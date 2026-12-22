<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Il secondo consenso: chi lo concede, quanto vale, e che cosa succede se nessuno può concederlo.
 *
 * Con un proprietario solo si chiede una conferma rinforzata. Pura.
 */
final class Approval
{
    /** I gesti che aspettano un secondo consenso, con il loro evento. */
    public const DELETE_SPACE = ApprovalOperation::DeleteSpace->value;
    public const EXPORT = ApprovalOperation::Export->value;
    public const REMOVE_MEMBER = ApprovalOperation::RemoveMember->value;
    public const APPOINT_OWNER = ApprovalOperation::AppointOwner->value;
    public const DEMOTE_OWNER = ApprovalOperation::DemoteOwner->value;

    /** @var list<string> */
    public const OPERATIONS = [self::DELETE_SPACE, self::EXPORT, self::REMOVE_MEMBER, self::APPOINT_OWNER, self::DEMOTE_OWNER];

    /** Quelli che riguardano un altro membro, nominato da chi chiede. */
    public const ON_MEMBER = [self::REMOVE_MEMBER, self::APPOINT_OWNER, self::DEMOTE_OWNER];

    /** Le due strade di un'operazione, decise dal numero di proprietari. */
    public const SECOND_CONSENT = ApprovalPath::SecondConsent->value;
    public const REINFORCED = ApprovalPath::Reinforced->value;

    /** Gli stati di una richiesta. */
    public const PENDING = ApprovalState::Pending->value;
    public const GRANTED = ApprovalState::Granted->value;
    public const EXPIRED = ApprovalState::Expired->value;

    /** Quanto vive una richiesta: un giorno. */
    public const LIFETIME_SECONDS = 86400;

    /** Se il nome è uno dei gesti dichiarati. */
    public static function declares(string $operation): bool
    {
        return in_array($operation, self::OPERATIONS, true);
    }

    /** La strada di un'operazione: il confine è a due proprietari. */
    public static function pathFor(int $owners): string
    {
        return $owners >= 2 ? self::SECOND_CONSENT : self::REINFORCED;
    }

    /** L'istante in cui una richiesta aperta adesso scade. */
    public static function expiryOf(int $requestedAt): int
    {
        return $requestedAt + self::LIFETIME_SECONDS;
    }

    /**
     * Lo stato di una richiesta; la scadenza vince su tutto.
     *
     * @param array{requester: int, granter: ?int, expires: int} $request
     */
    public static function stateOf(array $request, int $now): string
    {
        if ($now >= $request['expires']) {
            return self::EXPIRED;
        }

        return $request['granter'] === null ? self::PENDING : self::GRANTED;
    }

    /**
     * Se questa persona può concedere: chi ha chiesto non concede a sé stesso.
     *
     * @param array{requester: int, granter: ?int, expires: int} $request
     */
    public static function grantableBy(array $request, int $actorId, int $now): bool
    {
        return self::stateOf($request, $now) === self::PENDING && $request['requester'] !== $actorId;
    }

    /** Se il nome digitato è quello chiesto, senza maiuscole e spazi ai bordi; un nome vuoto non corrisponde. */
    public static function matches(string $expected, string $written): bool
    {
        $wanted = mb_strtolower(trim($expected), 'UTF-8');

        return $wanted !== '' && $wanted === mb_strtolower(trim($written), 'UTF-8');
    }

    /**
     * Se questa persona può compiere adesso l'operazione: solo chi l'ha chiesta.
     *
     * @param array{requester: int, granter: ?int, expires: int} $request
     */
    public static function usableBy(array $request, int $actorId, int $now): bool
    {
        return self::stateOf($request, $now) === self::GRANTED && $request['requester'] === $actorId;
    }
}
