<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use Wf\Core\MailKind;
use Wf\Core\Mail\Mailer;
use Wf\Core\Queue;
use Wf\Security\Session;
use Wf\Core\Language;

/**
 * La coda dei messaggi di posta.
 *
 * Le regole stanno in Queue; i corpi sono cifrati e li apre solo chi consegna.
 */
final class MailQueue
{
    /** Il contesto della sottochiave che cifra i corpi. */
    private const BODY_CONTEXT = 'mail-body';

    /** Il prefisso di un corpo cifrato; il resto è base64. */
    private const SEALED_MARK = 'sealed:';

    /**
     * Il corpo porta collegamenti personali, quindi in tabella sta cifrato.
     *
     * @param ?\Closure(string, int, MailKind): int $tally conta un messaggio verso il destinatario e dice quanti di quel
     *        genere ne ha avuti nella finestra, questo compreso; senza, la coda non applica nessun tetto
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly ?\Wf\Security\Encryption $encryption = null,
        private readonly ?\Closure $tally = null,
    ) {
    }

    /**
     * Mette un messaggio in coda e dice com'è andata.
     *
     * @param array{to: string, subject: string, body: string, language: string} $message
     * @return string uno degli esiti di Queue
     */
    public function queue(array $message, string $correlation, int $now, MailKind $kind = MailKind::Notice): string
    {
        $to = $message['to'];

        if (!Mailer::isAddress($to)) {
            return Queue::UNUSABLE;
        }

        if ($this->suppressed($to)) {
            return Queue::UNUSABLE;
        }

        if (!Queue::accepts($this->waiting(), $kind)) {
            return Queue::FULL;
        }

        if ($this->tally !== null && !Queue::acceptsRecipient(($this->tally)($to, $now, $kind) - 1)) {
            return Queue::FLOODED;
        }

        $query = $this->pdo->prepare(
            'INSERT INTO wf_mail_queue'
            . ' (recipient, subject, body, state, attempts, correlation, queued_at, next_attempt_at, language)'
            . ' VALUES (:recipient, :subject, :body, :state, 0, :correlation, :queued, :next, :language)'
        );
        $moment = Session::stamp($now);
        $query->execute([
            'recipient' => $to,
            'subject' => $message['subject'],
            'body' => $this->sealed($message['body']),
            'state' => Queue::PENDING,
            'correlation' => $correlation,
            'queued' => $moment,
            'next' => $moment,
            'language' => Language::normalise($message['language']),
        ]);

        return Queue::ACCEPTED;
    }

    /** Quanti messaggi aspettano. */
    public function waiting(): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM wf_mail_queue WHERE state = ?');
        $query->execute([Queue::PENDING]);

        return (int) $query->fetchColumn();
    }

    /** Se l'indirizzo è fra i rimbalzi definitivi. */
    public function suppressed(string $to): bool
    {
        $query = $this->pdo->prepare('SELECT 1 FROM wf_mail_suppression WHERE recipient = ? LIMIT 1');
        $query->execute([$to]);

        return $query->fetchColumn() !== false;
    }

    /** Aggiunge un indirizzo ai rimbalzi definitivi, o ne aggiorna causa e momento. */
    public function suppress(string $to, string $cause, int $now): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO wf_mail_suppression (recipient, cause, suppressed_at)'
            . ' VALUES (:recipient, :cause, :moment) AS incoming'
            . ' ON DUPLICATE KEY UPDATE cause = incoming.cause, suppressed_at = incoming.suppressed_at'
        );
        $query->execute([
            'recipient' => $to,
            'cause' => Queue::cause($cause),
            'moment' => Session::stamp($now),
        ]);
    }

    /** Quanti messaggi sono sospesi. */
    public function held(): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM wf_mail_queue WHERE state = ?');
        $query->execute([Queue::SUSPENDED]);

        return (int) $query->fetchColumn();
    }

    /** Il lucchetto che lascia passare una consegna per volta; si rilascia con releaseDispatch(). */
    public function lockDispatch(): bool
    {
        $lock = $this->pdo->query("SELECT GET_LOCK('wf_mail_dispatch', 0)");

        return $lock !== false && (int) $lock->fetchColumn() === 1;
    }

    /** Rilascia il lucchetto della consegna. */
    public function releaseDispatch(): void
    {
        $this->pdo->query("SELECT RELEASE_LOCK('wf_mail_dispatch')");
    }

    /** Da quanti secondi aspetta il messaggio più vecchio, o null. */
    public function oldestWait(int $now): ?int
    {
        $query = $this->pdo->prepare('SELECT MIN(queued_at) FROM wf_mail_queue WHERE state = ?');
        $query->execute([Queue::PENDING]);
        $oldest = $query->fetchColumn();

        if (!is_string($oldest)) {
            return null;
        }

        return max(0, $now - Session::moment($oldest));
    }

    /**
     * Il prossimo lotto da tentare, dal più vecchio.
     *
     * @return list<array{id: int, recipient: string, subject: string, body: string, attempts: int, correlation: string, language: string}>
     */
    public function due(int $now, int $limit): array
    {
        if ($this->pdo->inTransaction()) {
            return [];
        }

        $query = $this->pdo->prepare(
            'SELECT id, recipient, subject, body, attempts, correlation, language FROM wf_mail_queue'
            . ' WHERE state = :state AND next_attempt_at <= :now'
            . ' ORDER BY id LIMIT :limit'
        );
        $query->bindValue(':state', Queue::PENDING);
        $query->bindValue(':now', Session::stamp($now));
        $query->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $query->execute();

        $messages = [];

        foreach ($query->fetchAll() as $row) {
            $body = $this->opened((string) $row['body']);

            if ($body === null) {
                $this->hold((int) $row['id'], 'Corpo cifrato non apribile con le chiavi configurate.');

                continue;
            }

            $messages[] = [
                'id' => (int) $row['id'],
                'recipient' => (string) $row['recipient'],
                'subject' => (string) $row['subject'],
                'body' => $body,
                'attempts' => (int) $row['attempts'],
                'correlation' => (string) $row['correlation'],
                'language' => (string) $row['language'],
            ];
        }

        return $messages;
    }

    /**
     * Il corpo cifrato, con il prefisso; senza chiave la coda non scrive.
     *
     * @throws \RuntimeException se manca la chiave
     */
    private function sealed(string $body): string
    {
        if ($this->encryption === null) {
            throw new \RuntimeException('Coda della posta senza la chiave di cifratura: il corpo non si scrive in chiaro.');
        }

        return self::SEALED_MARK . base64_encode($this->encryption->protect($body, self::BODY_CONTEXT));
    }

    /** Il corpo in chiaro di una riga. */
    private function opened(string $stored): ?string
    {
        return self::bodyOf($stored, $this->encryption);
    }

    /** Il corpo in chiaro di un valore della colonna: aperto se cifrato, com'è se vecchio, null se non si apre. */
    public static function bodyOf(string $stored, ?\Wf\Security\Encryption $encryption): ?string
    {
        if (!str_starts_with($stored, self::SEALED_MARK)) {
            return $stored;
        }

        $sealed = base64_decode(substr($stored, strlen(self::SEALED_MARK)), true);

        return $sealed === false || $encryption === null ? null : $encryption->reveal($sealed, self::BODY_CONTEXT);
    }

    /** Ferma un messaggio che non si può consegnare, se è ancora in attesa. */
    private function hold(int $id, string $cause): void
    {
        $query = $this->pdo->prepare('UPDATE wf_mail_queue SET state = ?, cause = ? WHERE id = ? AND state = ?');
        $query->execute([Queue::SUSPENDED, Queue::cause($cause), $id, Queue::PENDING]);
    }

    /**
     * Prende un messaggio prima di consegnarlo e dice se è stato preso da questa chiamata.
     *
     * @param int $attempts i tentativi letti con il lotto
     */
    public function claim(int $id, int $attempts, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_mail_queue SET attempts = attempts + 1, attempted_at = :attempted, next_attempt_at = :next'
            . ' WHERE id = :id AND state = :pending AND attempts = :attempts'
        );
        $query->execute([
            'attempted' => Session::stamp($now),
            'next' => Session::stamp(Queue::retryAt($attempts + 1, $now)),
            'id' => $id,
            'pending' => Queue::PENDING,
            'attempts' => $attempts,
        ]);

        return $query->rowCount() === 1;
    }

    /** Toglie un messaggio consegnato: la consegna resta nel registro. */
    public function delivered(int $id): bool
    {
        $query = $this->pdo->prepare('DELETE FROM wf_mail_queue WHERE id = ?');
        $query->execute([$id]);

        return $query->rowCount() === 1;
    }

    /**
     * Segna un tentativo fallito e sospende il messaggio all'ultimo tentativo.
     *
     * @return string lo stato della riga
     */
    public function failed(int $id, int $attempts, string $cause, int $now): string
    {
        $spent = $attempts + 1;
        $state = Queue::stateAfter($spent);

        $query = $this->pdo->prepare(
            'UPDATE wf_mail_queue SET attempts = :attempts, state = :state, cause = :cause,'
            . ' attempted_at = :attempted, next_attempt_at = :next WHERE id = :id'
        );
        $query->execute([
            'attempts' => $spent,
            'state' => $state,
            'cause' => Queue::cause($cause),
            'attempted' => Session::stamp($now),
            'next' => Session::stamp(Queue::retryAt($spent, $now, random_int(0, Queue::JITTER_SECONDS))),
            'id' => $id,
        ]);

        return $state;
    }

    /**
     * Chiude un tentativo di consegna: toglie il messaggio se è partito, altrimenti segna il fallimento.
     *
     * @param ?string $cause null se è partito, altrimenti il motivo
     * @return ?string null se la riga non c'è più, altrimenti il suo stato
     */
    public function settle(int $id, int $attempts, ?string $cause, int $now): ?string
    {
        if ($cause === null) {
            $this->delivered($id);

            return null;
        }

        return $this->failed($id, $attempts, $cause, $now);
    }

    /**
     * I messaggi sospesi, dal più recente, senza il corpo.
     *
     * @return list<array{id: int, recipient: string, subject: string, attempts: int, cause: ?string, correlation: string, queued_at: string, attempted_at: ?string}>
     */
    public function suspended(int $limit): array
    {
        $query = $this->pdo->prepare(
            'SELECT id, recipient, subject, attempts, cause, correlation, queued_at, attempted_at'
            . ' FROM wf_mail_queue WHERE state = :state ORDER BY id DESC LIMIT :limit'
        );
        $query->bindValue(':state', Queue::SUSPENDED);
        $query->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $query->execute();

        $messages = [];

        foreach ($query->fetchAll() as $row) {
            $messages[] = [
                'id' => (int) $row['id'],
                'recipient' => (string) $row['recipient'],
                'subject' => (string) $row['subject'],
                'attempts' => (int) $row['attempts'],
                'cause' => $row['cause'] === null ? null : (string) $row['cause'],
                'correlation' => (string) $row['correlation'],
                'queued_at' => (string) $row['queued_at'],
                'attempted_at' => $row['attempted_at'] === null ? null : (string) $row['attempted_at'],
            ];
        }

        return $messages;
    }

    /** Rimette in coda un messaggio sospeso, con i tentativi azzerati. */
    public function reprocess(int $id, int $now): bool
    {
        $query = $this->pdo->prepare(
            'UPDATE wf_mail_queue SET state = :pending, attempts = 0, cause = NULL, next_attempt_at = :next'
            . ' WHERE id = :id AND state = :suspended'
        );
        $query->execute([
            'pending' => Queue::PENDING,
            'next' => Session::stamp($now),
            'id' => $id,
            'suspended' => Queue::SUSPENDED,
        ]);

        return $query->rowCount() === 1;
    }

    /** Quanti messaggi sospesi hanno passato la conservazione. */
    public function expiring(int $before): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) FROM wf_mail_queue WHERE state = :state AND queued_at < :before'
        );
        $query->execute(['state' => Queue::SUSPENDED, 'before' => Session::stamp($before)]);

        return (int) $query->fetchColumn();
    }

    /** Toglie a lotti i messaggi sospesi oltre la conservazione. */
    public function purge(int $before): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_mail_queue WHERE state = :state AND queued_at < :before'
            . ' LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );
        $stamp = Session::stamp($before);

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $stamp): int {
            $query->execute(['state' => Queue::SUSPENDED, 'before' => $stamp]);

            return $query->rowCount();
        });
    }
}
