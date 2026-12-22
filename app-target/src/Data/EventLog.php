<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Throwable;
use Wf\Core\AuditTrail;
use Wf\Core\Logger;

/**
 * Il registro delle azioni: una riga per ogni cosa che cambia lo stato.
 *
 * Chi, che cosa, esito, origine e correlazione, senza importi né indirizzi in chiaro; le righe non si correggono.
 */
final class EventLog implements AuditTrail
{
    /** Il segnalibro ha un solo valore: la chiave primaria. */
    private const CURSOR_PARTS = 1;

    /** Per quanti mesi resta una riga: due anni. */
    public const RETENTION_MONTHS = 24;

    /** La vista da cui escono le righe da cancellare, con la finestra di conservazione dentro. */
    public const EXPIRY_VIEW = 'wf_events_expired';

    /** Se in questa richiesta è stata registrata un'azione riuscita. */
    private bool $succeeded = false;

    /**
     * Riceve la connessione, il registro tecnico e l'impronta di chi chiede, che ogni riga porta con sé.
     *
     * @param string $originPrint l'impronta dell'indirizzo di origine, mai l'indirizzo
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Logger $logger,
        private readonly string $originPrint,
    ) {
    }

    /**
     * Scrive una riga; l'istante lo mette il database.
     *
     * @param string   $event      risorsa punto azione, in inglese
     * @param string   $outcome    uno degli esiti ammessi
     * @param int|null $userId     il soggetto, o null
     * @param int|null $resourceId l'oggetto, se ha un identificativo numerico
     */
    public function record(string $event, string $outcome, ?int $userId = null, ?int $resourceId = null): void
    {
        try {
            $query = $this->pdo->prepare(
                'INSERT INTO wf_events (user_id, event, outcome, resource_id, origin_hash, correlation)'
                . ' VALUES (?, ?, ?, ?, ?, ?)'
            );
            $query->execute([
                $userId,
                $event,
                $outcome,
                $resourceId,
                $this->originPrint,
                $this->logger->correlation(),
            ]);

            if ($query->rowCount() === 1) {
                $this->succeeded = $this->succeeded || $outcome === AuditTrail::SUCCESS;

                return;
            }

            $this->reportSilence($event, 'l\'inserimento non ha prodotto righe');
        } catch (Throwable $failure) {
            if ($this->pdo->inTransaction()) {
                throw $failure;
            }

            $this->reportSilence($event, $failure->getMessage());
        }
    }

    /**
     * Come record(), ma dentro la transazione: se la riga non entra, solleva.
     *
     * @param string   $event      risorsa punto azione, in inglese
     * @param string   $outcome    uno degli esiti ammessi
     * @param int|null $userId     il soggetto, o null
     * @param int|null $resourceId l'oggetto, se ha un identificativo numerico
     */
    public function recordOrFail(string $event, string $outcome, ?int $userId = null, ?int $resourceId = null): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_events (user_id, event, outcome, resource_id, origin_hash, correlation)'
            . ' VALUES (?, ?, ?, ?, ?, ?)'
        );
        $query->execute([
            $userId,
            $event,
            $outcome,
            $resourceId,
            $this->originPrint,
            $this->logger->correlation(),
        ]);

        if ($query->rowCount() !== 1) {
            throw new \RuntimeException('Voce di registro non scritta per ' . $event . '.');
        }

        $this->succeeded = $this->succeeded || $outcome === AuditTrail::SUCCESS;
    }

    /** Se questa richiesta ha scritto almeno una riga di azione riuscita. */
    public function succeeded(): bool
    {
        return $this->succeeded;
    }

    /**
     * Le righe della persona, dalla più recente, una pagina per volta.
     *
     * @param int          $userId  il proprietario delle righe
     * @param string|null  $since   il primo giorno compreso
     * @param string|null  $until   l'ultimo giorno compreso
     * @param list<string>|null $events i nomi ammessi, o null per tutti
     * @return array{rows: list<array{id: int, event: string, outcome: string, resource_id: ?int, created_at: string}>, next: string|null, size: int, reduced: bool}
     */
    public function pageOf(
        int $userId,
        ?string $cursor,
        ?string $since = null,
        ?string $until = null,
        ?array $events = null,
    ): array {
        $limit = Page::size(null);
        $after = Page::decode($cursor, self::CURSOR_PARTS);
        $owner = substr(Repository::OWNER_BINDING, 1);
        [$filters, $params] = self::filters($since, $until, $events, $after);
        $params = [$owner => $userId, 'limit' => $limit + 1] + $params;

        $sql = 'SELECT id, event, outcome, resource_id, created_at FROM wf_events'
            . ' WHERE user_id = ' . Repository::OWNER_BINDING . $filters
            . ' ORDER BY id DESC LIMIT :limit';

        $query = $this->pdo->prepare($sql);

        foreach ($params as $name => $value) {
            $query->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }

        $query->execute();

        $rows = $query->fetchAll();
        $rows = is_array($rows) ? array_values($rows) : [];
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $last = $more ? $rows[count($rows) - 1] : null;

        return [
            'rows' => $rows,
            'next' => $last === null ? null : Page::encode([(int) $last['id']]),
            'size' => $limit,
            'reduced' => false,
        ];
    }

    /**
     * Le condizioni facoltative dell'elenco, con i loro parametri.
     *
     * @param list<string>|null $events i nomi ammessi, o null
     * @param list<int>|null    $after  il segnalibro, o null per la prima pagina
     * @return array{0: string, 1: array<string, int|string>}
     */
    private static function filters(?string $since, ?string $until, ?array $events, ?array $after): array
    {
        $sql = '';
        $params = [];

        if ($since !== null) {
            $sql .= ' AND created_at >= :since';
            $params['since'] = $since;
        }

        if ($until !== null) {
            $sql .= ' AND created_at < DATE_ADD(:until, INTERVAL 1 DAY)';
            $params['until'] = $until;
        }

        if ($events !== null && $events !== []) {
            $names = [];

            foreach (array_values($events) as $index => $event) {
                $name = 'event' . $index;
                $names[] = ':' . $name;
                $params[$name] = $event;
            }

            $sql .= ' AND event IN (' . implode(', ', $names) . ')';
        }

        if ($after !== null) {
            $sql .= ' AND id < :afterId';
            $params['afterId'] = $after[0];
        }

        return [$sql, $params];
    }

    /**
     * Quante volte una persona ha compiuto un'azione riuscita nella finestra che finisce adesso.
     *
     * @param int $seconds l'ampiezza della finestra
     */
    public function countedWithin(string $event, int $userId, int $seconds): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_events'
            . ' WHERE user_id = ? AND event = ? AND outcome = ?'
            . ' AND created_at >= NOW() - INTERVAL ? SECOND'
        );
        $query->execute([$userId, $event, self::SUCCESS, $seconds]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Quante volte un'azione è stata registrata con un esito nella finestra, da chiunque.
     *
     * @param int $seconds l'ampiezza della finestra
     */
    public function countedSince(string $event, string $outcome, int $seconds): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_events'
            . ' WHERE event = ? AND outcome = ?'
            . ' AND created_at >= NOW() - INTERVAL ? SECOND'
        );
        $query->execute([$event, $outcome, $seconds]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Quante azioni sono state negate nella finestra.
     *
     * @param int $seconds l'ampiezza della finestra
     */
    public function deniedSince(int $seconds): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_events'
            . ' WHERE outcome = ? AND created_at >= NOW() - INTERVAL ? SECOND'
        );
        $query->execute([self::DENIED, $seconds]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /** I secondi dall'ultima azione riuscita della persona, o null se mai. */
    public function secondsSinceLast(string $event, int $userId): ?int
    {
        $query = $this->pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS elapsed FROM wf_events'
            . ' WHERE user_id = ? AND event = ? AND outcome = ?'
        );
        $query->execute([$userId, $event, self::SUCCESS]);
        $row = $query->fetch();

        if ($row === false || $row['elapsed'] === null) {
            return null;
        }

        return (int) $row['elapsed'];
    }

    /**
     * L'origine e l'età della penultima azione riuscita, o null se ce n'è al più una.
     *
     * @return array{origin: ?string, seconds: int}|null
     */
    public function previousSuccess(string $event, int $userId): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT origin_hash, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed FROM wf_events'
            . ' WHERE user_id = ? AND event = ? AND outcome = ?'
            . ' ORDER BY id DESC LIMIT 1 OFFSET 1'
        );
        $query->execute([$userId, $event, self::SUCCESS]);
        $row = $query->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'origin' => $row['origin_hash'] === null ? null : (string) $row['origin_hash'],
            'seconds' => (int) $row['elapsed'],
        ];
    }

    /**
     * Quante righe la pulizia toglierebbe adesso.
     *
     * @param int $months la conservazione, in mesi
     */
    public function pending(int $months): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_events WHERE created_at < NOW() - INTERVAL ? MONTH AND id <= ?'
        );
        $query->execute([$months, $this->purgeable($months)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie le righe oltre la conservazione, fino all'ultimo tratto sigillato prima della finestra.
     *
     * @param int $months la conservazione, in mesi
     * @return int quante righe sono sparite
     */
    public function purge(int $months): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM ' . self::EXPIRY_VIEW . ' WHERE created_at < NOW() - INTERVAL ? MONTH AND id <= ?'
            . ' LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );
        $bound = $this->purgeable($months);

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $months, $bound): int {
            $query->execute([$months, $bound]);

            return $query->rowCount();
        });
    }

    /** L'ultima chiave che la pulizia può togliere: quella del sigillo più recente prima della finestra. */
    private function purgeable(int $months): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS seals,'
            . ' COALESCE(MAX(CASE WHEN created_at < NOW() - INTERVAL ? MONTH THEN covered_to END), 0) AS bound'
            . ' FROM wf_audit_seals'
        );
        $query->execute([$months]);
        $row = $query->fetch();

        if ($row === false || (int) $row['seals'] === 0) {
            return PHP_INT_MAX;
        }

        return (int) $row['bound'];
    }

    /** Da quanti secondi una riga deve esistere per entrare in un sigillo. */
    private const SEAL_MARGIN_SECONDS = 60;

    /**
     * Riverifica i sigilli e sigilla le righe nuove, continuando la catena.
     *
     * Se un sigillo non torna, scrive comunque il nuovo e poi fallisce nominandolo.
     *
     * @return array{covered_to:int, rows:int, digest:string}
     * @throws \RuntimeException se un sigillo già scritto non torna
     */
    public function seal(): array
    {
        $check = $this->verifySeal();
        $previous = $this->pdo->query(
            'SELECT covered_to, row_count, digest FROM wf_audit_seals ORDER BY covered_to DESC, id DESC LIMIT 1'
        );
        $last = $previous === false ? false : $previous->fetch();
        $coveredTo = is_array($last) ? (int) $last['covered_to'] : 0;
        $count = is_array($last) ? (int) $last['row_count'] : 0;
        $digest = is_array($last) ? (string) $last['digest'] : str_repeat('0', 64);

        $rows = $this->pdo->prepare(
            'SELECT id, user_id, event, outcome, resource_id, origin_hash, correlation, created_at'
            . ' FROM wf_events WHERE id > ? AND created_at < NOW() - INTERVAL ? SECOND ORDER BY id'
        );
        $rows->execute([$coveredTo, self::SEAL_MARGIN_SECONDS]);
        $added = 0;

        foreach ($rows as $row) {
            $digest = hash('sha256', $digest . '|' . self::canonical($row));
            $added++;
            $coveredTo = (int) $row['id'];
        }

        if ($added > 0 || !is_array($last)) {
            $insert = $this->pdo->prepare(
                'INSERT INTO wf_audit_seals (covered_to, row_count, digest, created_at)'
                . ' VALUES (?, ?, ?, NOW())'
            );
            $insert->execute([$coveredTo, $count + $added, $digest]);
        }

        if ($check['failed'] !== null) {
            throw new \RuntimeException(
                'Il sigillo ' . $check['failed'] . ' del registro delle azioni non torna con le righe fino alla chiave '
                . $check['covered_to'] . ': da lì una riga è stata cambiata, tolta o aggiunta.',
            );
        }

        return ['covered_to' => $coveredTo, 'rows' => $added, 'digest' => $digest];
    }

    /**
     * Riverifica i sigilli un tratto per volta; quelli prima della finestra fanno solo da punto di partenza.
     *
     * @param int $months la conservazione, in mesi
     * @return array{checked:int, failed:int|null, covered_to:int|null}
     */
    public function verifySeal(int $months = self::RETENTION_MONTHS): array
    {
        $seals = $this->pdo->prepare(
            'SELECT id, covered_to, row_count, digest, created_at < NOW() - INTERVAL ? MONTH AS settled'
            . ' FROM wf_audit_seals ORDER BY covered_to, id'
        );
        $seals->execute([$months]);
        $rows = $this->pdo->prepare(
            'SELECT id, user_id, event, outcome, resource_id, origin_hash, correlation, created_at'
            . ' FROM wf_events WHERE id > ? AND id <= ? ORDER BY id'
        );

        $checked = 0;
        $coveredTo = 0;
        $count = 0;
        $digest = str_repeat('0', 64);

        foreach ($seals->fetchAll() as $seal) {
            if ((int) $seal['settled'] !== 1) {
                $rows->execute([$coveredTo, (int) $seal['covered_to']]);
                $segment = 0;

                foreach ($rows as $row) {
                    $digest = hash('sha256', $digest . '|' . self::canonical($row));
                    $segment++;
                }

                if ($count + $segment !== (int) $seal['row_count'] || !hash_equals((string) $seal['digest'], $digest)) {
                    return ['checked' => $checked, 'failed' => (int) $seal['id'], 'covered_to' => (int) $seal['covered_to']];
                }

                $checked++;
            }

            $coveredTo = (int) $seal['covered_to'];
            $count = (int) $seal['row_count'];
            $digest = (string) $seal['digest'];
        }

        return ['checked' => $checked, 'failed' => null, 'covered_to' => null];
    }

    /**
     * La forma canonica di una riga per l'impronta.
     *
     * @param array<string, mixed> $row
     */
    private static function canonical(array $row): string
    {
        return implode('|', [
            (string) $row['id'],
            (string) ($row['user_id'] ?? ''),
            (string) $row['event'],
            (string) $row['outcome'],
            (string) ($row['resource_id'] ?? ''),
            (string) $row['origin_hash'],
            (string) $row['correlation'],
            (string) $row['created_at'],
        ]);
    }

    /** Scrive nel registro su file, come errore, che la riga in tabella non è entrata. */
    private function reportSilence(string $event, string $reason): void
    {
        $this->logger->write(
            Logger::ERROR,
            'audit.write',
            self::FAILURE,
            'Voce di registro non scritta per ' . $event . ': ' . $reason,
        );
    }
}
