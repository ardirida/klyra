<?php
declare(strict_types=1);

namespace Wf\Security;

use PDO;
use RuntimeException;
use Throwable;
use Wf\Core\AuditTrail;
use Wf\Domain\Device;

/**
 * Il deposito delle sessioni: la tabella e le sole operazioni che la toccano.
 *
 * In tabella c'è il riassunto dell'identificativo, mai il valore del cookie; ogni modifica lascia la sua voce.
 */
final class SessionStore
{
    /** L'evento della sessione che nasce, a ogni accesso riuscito. */
    public const CREATE_EVENT = 'session.create';

    /** Gli eventi delle due sostituzioni. */
    public const ROTATE_EVENT = 'session.rotate';
    public const REVOKE_EVENT = 'session.revoke';

    /** L'evento dell'espulsione per tetto raggiunto, distinto dalla revoca. */
    public const EVICT_EVENT = 'session.evict';

    /** L'evento della chiusura per dispositivo diverso da quello che ha aperto la sessione. */
    public const CONTEXT_EVENT = 'session.context';

    /** Le sessioni aperte insieme quando nessuno ha scelto, come dichiara la colonna. */
    public const DEFAULT_LIMIT = 5;

    /** Gli estremi del tetto, come dichiara la colonna. */
    public const MIN_LIMIT = 1;
    public const MAX_LIMIT = 10;

    /** Cifre massime del tetto. */
    public const LIMIT_DIGITS = 2;

    /** La quantità massima che la clausola accetta, per saltare righe senza limitare le altre. */
    private const NO_CEILING = PHP_INT_MAX;

    /** Riceve la connessione e il registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditTrail $events,
    ) {
    }

    /**
     * La sessione dell'identificativo presentato, o null; una riga scaduta si cancella subito.
     *
     * @param bool $renewing se questa apertura conta come attività
     * @return array<string, mixed>|null
     */
    public function open(string $identifier, int $now, bool $renewing = true, ?string $agentPrint = null): ?array
    {
        if (!SessionCookie::validShape($identifier)) {
            return null;
        }

        $print = Session::fingerprint($identifier);
        $row = $this->read($print);
        $verdict = Session::verdict($row, $now);

        if ($verdict !== Session::VALID || $row === null) {
            $this->discard($print, $row, $verdict);

            return null;
        }

        $stored = $row['user_agent_hash'] ?? null;

        if ($agentPrint !== null && is_string($stored) && $stored !== '' && !hash_equals($stored, $agentPrint)) {
            $this->deleteOne($print);
            $this->events->record(self::CONTEXT_EVENT, AuditTrail::DENIED, (int) $row['user_id']);

            return null;
        }

        $lastActivity = Session::moment((string) $row['last_activity_at']);

        if ($renewing && Session::needsTouch($lastActivity, $now)) {
            if (!$this->touch($print, $now)) {
                return null;
            }

            $lastActivity = $now;
        }

        return [
            'id' => $print,
            'user' => (int) $row['user_id'],
            'expires' => Session::moment((string) $row['expires_at']),
            'idles_at' => $lastActivity + Session::IDLE_SECONDS,
            'armed' => $row['totp_confirmed_at'] !== null,
            'waived' => $row['second_factor_waived_at'] !== null,
            'data' => Session::readData($row['data'] ?? null),
        ];
    }

    /**
     * Riscrive i dati della sessione; si chiama solo con qualcosa da cambiare.
     *
     * @param  array<string, mixed> $data
     * @return bool se la riga c'era ancora
     */
    public function store(string $print, array $data): bool
    {
        $query = $this->pdo->prepare('UPDATE wf_sessions SET data = ? WHERE id = ?');
        $query->execute([Session::writeData($data), $print]);

        return $query->rowCount() === 1;
    }

    /**
     * Apre una sessione nuova, l'unico punto in cui nasce; poi si applica il tetto.
     *
     * @param string|null $agentPrint l'impronta della stringa del browser
     * @param array{browser: string, platform: string, kind: string} $device
     * @param int $limit quante sessioni si tengono aperte insieme
     * @return string l'identificativo per il cookie, in chiaro per l'ultima volta
     */
    public function create(
        int $userId,
        ?string $agentPrint,
        array $device,
        int $now,
        int $limit = self::DEFAULT_LIMIT,
    ): string {
        $identifier = SessionCookie::newIdentifier();

        $this->insert(
            Session::fingerprint($identifier),
            $userId,
            ['created' => $now, 'expires' => $now + Session::ABSOLUTE_SECONDS],
            $agentPrint,
            $device,
        );

        $this->events->record(self::CREATE_EVENT, AuditTrail::SUCCESS, $userId);
        $this->enforce($userId, $limit);

        return $identifier;
    }

    /**
     * Toglie le sessioni oltre il tetto, dalla meno usata di recente.
     *
     * @return int quante sessioni sono state chiuse
     */
    public function enforce(int $userId, int $limit): int
    {
        if ($limit < self::MIN_LIMIT) {
            throw new RuntimeException('Tetto di sessioni sotto il minimo dichiarato: ' . $limit . '.');
        }

        $surplus = $this->oldestBeyond($userId, $limit);

        if ($surplus === []) {
            return 0;
        }

        $removal = $this->pdo->prepare(
            'DELETE FROM wf_sessions WHERE id IN (' . implode(', ', array_fill(0, count($surplus), '?')) . ')'
        );
        $removal->execute($surplus);
        $closed = $removal->rowCount();

        if ($closed > 0) {
            $this->events->record(self::EVICT_EVENT, AuditTrail::SUCCESS, $userId);
        }

        return $closed;
    }

    /**
     * Sostituisce l'identificativo lasciando la sessione e le sue scadenze.
     *
     * @return string il nuovo identificativo in chiaro
     */
    public function rotate(string $print): string
    {
        $this->pdo->beginTransaction();

        try {
            $swap = $this->swap($print);

            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();

            throw $failure;
        }

        $this->events->record(self::ROTATE_EVENT, AuditTrail::SUCCESS, $swap['user']);

        return $swap['identifier'];
    }

    /**
     * Le due istruzioni della sostituzione, dentro la transazione di chi chiama.
     *
     * @return array{identifier: string, user: int}
     * @throws RuntimeException se la sessione da sostituire non c'è o non si chiude
     */
    public function swap(string $print): array
    {
        $row = $this->read($print);

        if ($row === null) {
            throw new RuntimeException('Nessuna sessione da rigenerare.');
        }

        $identifier = SessionCookie::newIdentifier();

        $this->insert(
            Session::fingerprint($identifier),
            (int) $row['user_id'],
            [
                'created' => Session::moment((string) $row['created_at']),
                'expires' => Session::moment((string) $row['expires_at']),
            ],
            $row['user_agent_hash'] === null ? null : (string) $row['user_agent_hash'],
            self::describedBy($row),
        );

        if ($this->deleteOne($print) !== 1) {
            throw new RuntimeException('La sessione da sostituire non è stata chiusa.');
        }

        return ['identifier' => $identifier, 'user' => (int) $row['user_id']];
    }

    /** Chiude una sessione sola, sul server. */
    public function close(string $print, int $userId): bool
    {
        $closed = $this->deleteOne($print) === 1;

        if ($closed) {
            $this->events->record('session.close', AuditTrail::SUCCESS, $userId);
        }

        return $closed;
    }

    /**
     * Le sessioni aperte di una persona, dalla più usata di recente; l'identificativo è il riassunto.
     *
     * @return list<array{id: string, current: bool, created: int, seen: int, expires: int, browser: string, platform: string, kind: string}>
     */
    public function listOf(int $userId, int $now, ?string $current = null): array
    {
        $rows = $this->readOfUser($userId, $now);
        $sessions = [];

        foreach ($rows as $row) {
            $print = (string) $row['id'];
            $device = self::describedBy($row);

            $sessions[] = [
                'id' => $print,
                'current' => $current !== null && hash_equals($print, $current),
                'created' => Session::moment((string) $row['created_at']),
                'seen' => Session::moment((string) $row['last_activity_at']),
                'expires' => Session::moment((string) $row['expires_at']),
                'browser' => $device[Device::BROWSER],
                'platform' => $device[Device::PLATFORM],
                'kind' => $device[Device::KIND],
            ];
        }

        return $sessions;
    }

    /** Chiude una sessione indicata da chi la possiede; il proprietario sta dentro l'istruzione. */
    public function closeOwn(int $userId, string $print): bool
    {
        if (!self::validPrint($print)) {
            return false;
        }

        $query = $this->pdo->prepare('DELETE FROM wf_sessions WHERE id = ? AND user_id = ?');
        $query->execute([$print, $userId]);

        $closed = $query->rowCount() === 1;

        $this->events->record(
            self::REVOKE_EVENT,
            $closed ? AuditTrail::SUCCESS : AuditTrail::FAILURE,
            $userId,
        );

        return $closed;
    }

    /** Se un valore ha la forma di un riassunto di sessione. */
    public static function validPrint(string $print): bool
    {
        return preg_match(SessionCookie::IDENTIFIER_SHAPE, $print) === 1;
    }

    /**
     * Chiude tutte le sessioni di una persona tranne quella indicata.
     *
     * @return int quante sessioni sono state chiuse
     */
    public function revokeAll(int $userId, ?string $keep = null): int
    {
        $closed = $this->closeOthers($userId, $keep);

        if ($closed > 0) {
            $this->events->record(self::REVOKE_EVENT, AuditTrail::SUCCESS, $userId);
        }

        return $closed;
    }

    /**
     * La sola istruzione, dentro la transazione di chi chiama.
     *
     * @return int quante sessioni sono state chiuse
     */
    public function closeOthers(int $userId, ?string $keep = null): int
    {
        return $this->deleteOfUser($userId, $keep);
    }

    /**
     * Quante sessioni scadute la pulizia toglierebbe adesso.
     *
     * @return int
     */
    public function pending(int $now): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) AS total FROM wf_sessions WHERE expires_at < ?');
        $query->execute([Session::stamp($now)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie le sessioni scadute.
     *
     * @return int quante righe sono sparite
     */
    public function purge(int $now): int
    {
        $removed = $this->deleteExpired($now);

        if ($removed > 0) {
            $this->events->record('session.purge', AuditTrail::SUCCESS);
        }

        return $removed;
    }

    /**
     * La riga di una sessione con lo stato della sua persona, oppure null.
     *
     * @return array<string, mixed>|null
     */
    private function read(string $print): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT s.user_id, s.created_at, s.last_activity_at, s.expires_at, s.user_agent_hash, s.data,'
            . ' s.agent_browser, s.agent_platform, s.agent_device, u.active, u.totp_confirmed_at,'
            . ' u.second_factor_waived_at'
            . ' FROM wf_sessions s JOIN wf_users u ON u.id = s.user_id WHERE s.id = ?'
        );
        $query->execute([$print]);
        $row = $query->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Le righe vive di una persona, dalla più usata di recente.
     *
     * @return list<array<string, mixed>>
     */
    private function readOfUser(int $userId, int $now): array
    {
        $query = $this->pdo->prepare(
            'SELECT id, created_at, last_activity_at, expires_at, agent_browser, agent_platform, agent_device'
            . ' FROM wf_sessions'
            . ' WHERE user_id = ? AND expires_at > ? AND last_activity_at > ?'
            . ' ORDER BY last_activity_at DESC'
        );
        $query->execute([
            $userId,
            Session::stamp($now),
            Session::stamp($now - Session::IDLE_SECONDS),
        ]);

        return array_values($query->fetchAll());
    }

    /**
     * I riassunti delle sessioni oltre il tetto, dalla meno usata di recente.
     *
     * @return list<string>
     */
    private function oldestBeyond(int $userId, int $limit): array
    {
        $query = $this->pdo->prepare(
            'SELECT id FROM wf_sessions WHERE user_id = :owner'
            . ' ORDER BY last_activity_at DESC'
            . ' LIMIT :rows OFFSET :skip'
        );
        $query->bindValue(':owner', $userId, PDO::PARAM_INT);
        $query->bindValue(':rows', self::NO_CEILING, PDO::PARAM_INT);
        $query->bindValue(':skip', max(0, $limit), PDO::PARAM_INT);
        $query->execute();

        return array_map(static fn (array $row): string => (string) $row['id'], $query->fetchAll());
    }

    /**
     * Scrive una sessione nuova.
     *
     * @param array{created: int, expires: int} $lifetime
     * @param array{browser: string, platform: string, kind: string} $device
     */
    private function insert(
        string $print,
        int $userId,
        array $lifetime,
        ?string $agentPrint,
        array $device,
    ): void {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_sessions'
            . ' (id, user_id, created_at, last_activity_at, expires_at, user_agent_hash, data,'
            . ' agent_browser, agent_platform, agent_device)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $query->execute([
            $print,
            $userId,
            Session::stamp($lifetime['created']),
            Session::stamp($lifetime['created']),
            Session::stamp($lifetime['expires']),
            $agentPrint,
            Session::writeData([]),
            $device[Device::BROWSER],
            $device[Device::PLATFORM],
            $device[Device::KIND],
        ]);

        if ($query->rowCount() !== 1) {
            throw new RuntimeException('La sessione non è stata scritta.');
        }
    }

    /**
     * Il dispositivo di una riga, riportato agli insiemi dichiarati.
     *
     * @param array<string, mixed> $row
     * @return array{browser: string, platform: string, kind: string}
     */
    private static function describedBy(array $row): array
    {
        $value = (static fn(mixed $stored): ?string => is_string($stored) ? $stored : null);

        return [
            Device::BROWSER => Device::normalise(Device::BROWSER, $value($row['agent_browser'] ?? null)),
            Device::PLATFORM => Device::normalise(Device::PLATFORM, $value($row['agent_platform'] ?? null)),
            Device::KIND => Device::normalise(Device::KIND, $value($row['agent_device'] ?? null)),
        ];
    }

    /** Zero righe toccate vuol dire riga assente: il valore nuovo è sempre diverso. */
    private function touch(string $print, int $now): bool
    {
        $query = $this->pdo->prepare('UPDATE wf_sessions SET last_activity_at = ? WHERE id = ?');
        $query->execute([Session::stamp($now), $print]);

        return $query->rowCount() === 1;
    }

    /**
     * Cancella una sessione e dice se c'era.
     *
     * @return int quante righe sono state cancellate
     */
    private function deleteOne(string $print): int
    {
        $query = $this->pdo->prepare('DELETE FROM wf_sessions WHERE id = ?');
        $query->execute([$print]);

        return $query->rowCount();
    }

    /**
     * Cancella le sessioni di una persona, tutte o tutte tranne una, e dice quante erano.
     *
     * @return int quante righe sono state cancellate
     */
    private function deleteOfUser(int $userId, ?string $keep): int
    {
        $query = $keep === null
            ? $this->pdo->prepare('DELETE FROM wf_sessions WHERE user_id = ?')
            : $this->pdo->prepare('DELETE FROM wf_sessions WHERE user_id = ? AND id <> ?');
        $query->execute($keep === null ? [$userId] : [$userId, $keep]);

        return $query->rowCount();
    }

    /**
     * Cancella le sessioni scadute, a lotti, e dice quante erano.
     *
     * @return int quante righe sono state cancellate, a lotti
     */
    private function deleteExpired(int $now): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_sessions WHERE expires_at < ? LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );
        $stamp = Session::stamp($now);

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $stamp): int {
            $query->execute([$stamp]);

            return $query->rowCount();
        });
    }

    /**
     * Cancella una sessione che non vale più e ne registra il motivo.
     *
     * @param array<string, mixed>|null $row
     */
    private function discard(string $print, ?array $row, string $verdict): void
    {
        if ($row === null) {
            return;
        }

        $this->deleteOne($print);
        $this->events->record(Session::closingEvent($verdict), AuditTrail::DENIED, (int) $row['user_id']);
    }
}
