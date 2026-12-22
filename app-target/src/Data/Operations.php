<?php
declare(strict_types=1);

namespace Wf\Data;

use PDO;
use RuntimeException;
use Wf\Core\ConflictError;
use Wf\Core\Idempotency;
use Wf\Core\ValidationError;
use Wf\Security\Session;

/**
 * Il ricordo delle operazioni già fatte, per non ripeterle a un secondo invio.
 *
 * La riga nasce nella transazione dell'effetto: un tentativo fallito non consuma l'identificativo.
 */
final class Operations extends Repository
{
    /**
     * Esegue un lavoro una volta sola, per quante volte lo si chieda.
     *
     * @param string   $action il nome dell'operazione nel registro
     * @param callable(): array<string, mixed> $work
     * @return array{result: array<string, mixed>, replayed: bool}
     * @throws ValidationError se l'identificativo manca, è deforme o è di un'altra operazione
     */
    public function once(int $now, string $key, string $action, callable $work): array
    {
        if (!Idempotency::valid($key)) {
            throw new ValidationError([Idempotency::FIELD], 'Identificativo di operazione assente o deforme.');
        }

        if (!Idempotency::validAction($action)) {
            throw new RuntimeException('Nome di operazione non ammesso: ' . $action . '.');
        }

        try {
            return $this->atomic(fn (): array => $this->execute($now, $key, $action, $work), true);
        } catch (ConflictError $clash) {
            $done = $this->atomic(fn (): ?array => $this->recall($now, $key, $action), true);

            if ($done === null) {
                throw $clash;
            }

            return ['result' => $done, 'replayed' => true];
        }
    }

    /**
     * Toglie i ricordi più vecchi della finestra.
     *
     * @return int quante righe sono sparite
     */
    public function purge(int $now): int
    {
        return $this->sweep(
            'DELETE FROM wf_operations WHERE user_id = :owner AND created_at < :before',
            ['before' => Session::stamp(Idempotency::cutoff($now))],
        );
    }

    /**
     * Toglie a lotti i ricordi scaduti di tutte le persone.
     *
     * @return int quante righe sono sparite
     */
    public static function purgeExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('DELETE FROM wf_operations /* ogni proprietario */ WHERE created_at < ? LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH);
        $before = Session::stamp(Idempotency::cutoff($now));

        return \Wf\Core\Scheduled::rounds(static function () use ($query, $before): int {
            $query->execute([$before]);

            return $query->rowCount();
        });
    }

    /** Quanti ricordi scaduti la pulizia toglierebbe adesso. */
    public static function pendingExpired(PDO $pdo, int $now): int
    {
        $query = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_operations /* ogni proprietario */ WHERE created_at < ?');
        $query->execute([Session::stamp(Idempotency::cutoff($now))]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Esegue un'azione una volta sola: lo stesso invio ripetuto riceve il risultato di prima.
     *
     * @param callable(): array<string, mixed> $work
     * @return array{result: array<string, mixed>, replayed: bool}
     */
    private function execute(int $now, string $key, string $action, callable $work): array
    {
        $done = $this->recall($now, $key, $action);

        if ($done !== null) {
            return ['result' => $done, 'replayed' => true];
        }

        $result = $work();

        $this->change(
            'INSERT INTO wf_operations (bucket_key, user_id, action, result_json, created_at)'
            . ' VALUES (:key, :owner, :action, :result, :moment)',
            [
                'key' => $key,
                'action' => $action,
                'result' => Idempotency::writeResult($result),
                'moment' => Session::stamp($now),
            ],
        );

        return ['result' => $result, 'replayed' => false];
    }

    /**
     * L'esito dell'operazione se è già stata eseguita, con la riga bloccata.
     *
     * @return array<string, mixed>|null
     * @throws ValidationError se l'identificativo è già servito a un'altra operazione
     */
    private function recall(int $now, string $key, string $action): ?array
    {
        $this->purge($now);

        $row = $this->first(
            'SELECT action, result_json FROM wf_operations'
            . ' WHERE user_id = :owner AND bucket_key = :key LIMIT 1 FOR UPDATE',
            ['key' => $key],
        );

        if ($row === null) {
            return null;
        }

        if ((string) $row['action'] !== $action) {
            throw new ValidationError([Idempotency::FIELD], 'Identificativo già usato per un\'altra operazione.');
        }

        $result = Idempotency::readResult($row['result_json']);

        if ($result === null) {
            throw new RuntimeException('Esito di un\'operazione già eseguita non più leggibile.');
        }

        return $result;
    }
}
