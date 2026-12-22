<?php
declare(strict_types=1);

namespace Wf\Security;

use PDO;
use RuntimeException;
use Wf\Core\AuditTrail;

/**
 * Il conteggio dei tentativi falliti, e l'attesa che ne segue.
 *
 * Due secchielli, per identità e per origine, e vale l'attesa più lunga. In tabella c'è solo l'impronta con chiave.
 */
final class RateLimit implements Counters
{
    /** Il nome di questo posto per chi conta. */
    public const NAME = 'table';

    /** I fallimenti del modulo di accesso. */
    public const SIGN_IN = LimitedAction::SignIn->value;

    /** I fallimenti dell'accesso per indirizzo: non bloccano, perché l'indirizzo lo sceglie chi invia. */
    public const SIGN_IN_IDENTITY = LimitedAction::SignInIdentity->value;

    /** Gli invii del modulo di registrazione: ogni invio manda una email a un indirizzo scelto da chi invia. */
    public const SIGN_UP = LimitedAction::SignUp->value;

    /** Gli invii della richiesta di reimpostare la password, contati a parte dall'accesso. */
    public const RECOVERY = LimitedAction::Recovery->value;

    /** I fallimenti del cambio password di chi è già entrato, contati a parte dall'accesso. */
    public const PASSWORD_CHANGE = LimitedAction::PasswordChange->value;

    /** I fallimenti del secondo fattore, contati a parte dall'accesso. */
    public const SECOND_FACTOR = LimitedAction::SecondFactor->value;

    /** I tentativi falliti di autenticare una chiamata dell'API, per origine. */
    public const API = LimitedAction::Api->value;

    /**
     * I messaggi accodati verso uno stesso indirizzo: si contano gli ingressi, perché il consegnato lascia la coda.
     */
    public const MAIL_RECIPIENT = LimitedAction::MailRecipient->value;

    /** I tre tipi di soggetto, ciascuno con il suo conteggio. */
    public const ORIGIN = SubjectType::Origin->value;
    public const IDENTITY = SubjectType::Identity->value;
    public const NETWORK = SubjectType::Network->value;

    /** La scala dell'attesa, in secondi: tentativi gratuiti, poi un'attesa che raddoppia, poi il blocco. */
    public const FREE_ATTEMPTS = 3;
    public const FIRST_DELAY_SECONDS = 2;
    public const BLOCK_AFTER = 6;
    public const BLOCK_SECONDS = 900;

    /** Dopo quanto silenzio il conteggio riparte da zero. */
    public const WINDOW_SECONDS = 3600;

    /** Il tetto della colonna del conteggio. */
    public const COUNT_CAP = 65535;

    /** Le forme in cui si dice un'attesa. */
    public const MOMENT = WaitShape::Moment->value;
    public const MINUTE = WaitShape::Minute->value;
    public const MINUTES = WaitShape::Minutes->value;
    private const MINUTE_SECONDS = 60;

    /** Gli eventi del conteggio nel registro delle azioni. */
    public const BLOCK_EVENT = 'ratelimit.block';
    public const DENY_EVENT = 'ratelimit.deny';
    public const CLEAR_EVENT = 'ratelimit.clear';
    public const PURGE_EVENT = 'ratelimit.purge';

    /** Riceve la connessione e il registro delle azioni. */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditTrail $events,
    ) {
    }

    /** Il nome di questo deposito, per la diagnostica. */
    public function name(): string
    {
        return self::NAME;
    }

    /** La chiave di un secchiello: azione, tipo di soggetto, soggetto. */
    public static function key(string $action, string $subject, string $print): string
    {
        return $action . ':' . $subject . ':' . $print;
    }

    /** L'attesa dopo l'ennesimo fallimento, in secondi. Pura. */
    public static function delayAfter(int $failures): int
    {
        if ($failures >= self::BLOCK_AFTER) {
            return self::BLOCK_SECONDS;
        }

        if ($failures <= self::FREE_ATTEMPTS) {
            return 0;
        }

        return self::FIRST_DELAY_SECONDS << ($failures - self::FREE_ATTEMPTS - 1);
    }

    /**
     * Quanto manca alla fine del blocco di una riga, zero se non c'è.
     *
     * @param array<string, mixed>|null $row
     */
    public static function remaining(?array $row, int $now): int
    {
        $until = $row === null ? null : ($row['blocked_until'] ?? null);

        if (!is_string($until)) {
            return 0;
        }

        $moment = Session::moment($until);

        return $moment > $now ? $moment - $now : 0;
    }

    /** Se l'attesa è un blocco e non un rallentamento. */
    public static function isBlock(int $seconds): bool
    {
        return $seconds >= self::BLOCK_SECONDS;
    }

    /** La forma in cui si dice un'attesa. */
    public static function shapeOf(int $seconds): string
    {
        if ($seconds < self::MINUTE_SECONDS) {
            return self::MOMENT;
        }

        return self::minutesOf($seconds) === 1 ? self::MINUTE : self::MINUTES;
    }

    /** I minuti da dichiarare, arrotondati per eccesso. */
    public static function minutesOf(int $seconds): int
    {
        return (int) ceil($seconds / self::MINUTE_SECONDS);
    }

    /**
     * L'attesa in corso per questi soggetti, zero se si può procedere.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function wait(string $action, array $subjects, int $now): int
    {
        $wait = 0;
        $rows = $this->readMany(self::keysOf($action, $subjects));

        foreach ($subjects as $subject => $print) {
            $wait = max($wait, self::remaining($rows[self::key($action, $subject, $print)] ?? null, $now));
        }

        return $wait;
    }

    /**
     * I fallimenti che pesano su questi soggetti: il conteggio più alto, non la somma.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function failures(string $action, array $subjects, int $now): int
    {
        $failures = 0;
        $opening = $now - self::WINDOW_SECONDS;
        $rows = $this->readMany(self::keysOf($action, $subjects));

        foreach ($subjects as $subject => $print) {
            $row = $rows[self::key($action, $subject, $print)] ?? null;

            if ($row === null) {
                continue;
            }

            $last = $row['last_at'] ?? null;

            if (!is_string($last) || Session::moment($last) < $opening) {
                continue;
            }

            $failures = max($failures, (int) $row['attempts_count']);
        }

        return $failures;
    }

    /**
     * Registra un fallimento su ogni secchiello e restituisce l'attesa.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     */
    public function fail(string $action, array $subjects, int $now): int
    {
        $wait = 0;

        foreach ($subjects as $subject => $print) {
            $key = self::key($action, $subject, $print);
            $delay = self::delayAfter($this->increase($key, $now, self::WINDOW_SECONDS));

            if ($delay > 0 && $this->block($key, $now, $now + $delay) && self::isBlock($delay)) {
                $this->events->record(self::BLOCK_EVENT, AuditTrail::DENIED);
            }

            $wait = max($wait, $delay);
        }

        return $wait;
    }

    /**
     * Azzera il conteggio, dopo un ingresso riuscito.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     * @return int quanti secchielli sono stati svuotati
     */
    public function clear(string $action, array $subjects, ?int $userId = null): int
    {
        $cleared = $this->forget(self::keysOf($action, $subjects));

        if ($cleared > 0) {
            $this->events->record(self::CLEAR_EVENT, AuditTrail::SUCCESS, $userId);
        }

        return $cleared;
    }

    /**
     * Quanti secchielli finiti la pulizia toglierebbe adesso, senza toglierli.
     *
     * @return int
     */
    public function pending(int $now): int
    {
        $query = $this->pdo->prepare(
            'SELECT COUNT(*) AS total FROM wf_attempts'
            . ' WHERE last_at < ? AND (blocked_until IS NULL OR blocked_until < ?)'
        );
        $query->execute([Session::stamp($now - self::WINDOW_SECONDS), Session::stamp($now)]);
        $row = $query->fetch();

        return $row === false ? 0 : (int) $row['total'];
    }

    /**
     * Toglie i secchielli fermi da più di una finestra e senza blocco in corso.
     *
     * @return int quante righe sono sparite
     */
    public function purge(int $now): int
    {
        $query = $this->pdo->prepare(
            'DELETE FROM wf_attempts'
            . ' WHERE last_at < ? AND (blocked_until IS NULL OR blocked_until < ?)'
            . ' LIMIT ' . \Wf\Core\Scheduled::PURGE_BATCH
        );
        $stale = Session::stamp($now - self::WINDOW_SECONDS);
        $stamp = Session::stamp($now);
        $removed = \Wf\Core\Scheduled::rounds(static function () use ($query, $stale, $stamp): int {
            $query->execute([$stale, $stamp]);

            return $query->rowCount();
        });

        if ($removed > 0) {
            $this->events->record(self::PURGE_EVENT, AuditTrail::SUCCESS);
        }

        return $removed;
    }

    /**
     * Conta una richiesta per soggetto e restituisce il conteggio di ciascuno: l'attesa va a chi ha sforato.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     * @return array<string, int> tipo di soggetto verso il conteggio
     */
    public function spend(string $action, array $subjects, int $now, int $window): array
    {
        $rows = $this->increaseMany(self::keysOf($action, $subjects), $now, $window, true);
        $counts = [];

        foreach ($subjects as $subject => $print) {
            $counts[$subject] = $rows[self::key($action, $subject, $print)];
        }

        return $counts;
    }

    /**
     * Impone l'attesa a un soggetto; qui si scrive la fine, la durata la decide chi conta.
     *
     * @return bool se questa chiamata ha spostato la fine dell'attesa
     */
    public function hold(string $action, string $subject, string $print, int $now, int $seconds): bool
    {
        return $this->block(self::key($action, $subject, $print), $now, $now + $seconds);
    }

    /**
     * Le righe di più secchielli con una lettura sola, per chiave.
     *
     * @param list<string> $keys
     * @return array<string, array<string, mixed>>
     */
    private function readMany(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $query = $this->pdo->prepare(
            'SELECT bucket_key, attempts_count, blocked_until, last_at FROM wf_attempts'
            . ' WHERE bucket_key IN (' . implode(', ', array_fill(0, count($keys), '?')) . ')'
        );
        $query->execute($keys);
        $rows = [];

        foreach ($query->fetchAll() as $row) {
            $rows[(string) $row['bucket_key']] = $row;
        }

        return $rows;
    }

    /**
     * Le chiavi dei secchielli, nell'ordine dei soggetti.
     *
     * @param array<string, string> $subjects tipo di soggetto verso l'impronta
     * @return list<string>
     */
    private static function keysOf(string $action, array $subjects): array
    {
        $keys = [];

        foreach ($subjects as $subject => $print) {
            $keys[] = self::key($action, $subject, $print);
        }

        return $keys;
    }

    /** Aggiunge un fallimento al secchiello dentro l'istruzione, così due tentativi paralleli contano due. */
    private function increase(string $key, int $now, int $window, bool $sinceFirst = false): int
    {
        return $this->increaseMany([$key], $now, $window, $sinceFirst)[$key];
    }

    /**
     * L'incremento su più secchielli, toccati nell'ordine delle chiavi per non incrociarsi.
     *
     * @param list<string> $keys
     * @return array<string, int> chiave verso il conteggio
     */
    private function increaseMany(array $keys, int $now, int $window, bool $sinceFirst = false): array
    {
        if ($keys === []) {
            return [];
        }

        $moment = Session::stamp($now);
        $opening = Session::stamp($now - $window);
        $since = $sinceFirst ? 'first_at' : 'last_at';
        $values = [];

        foreach ($keys as $key) {
            array_push($values, $key, $moment, $moment);
        }

        $query = $this->pdo->prepare(
            'INSERT INTO wf_attempts (bucket_key, attempts_count, blocked_until, first_at, last_at)'
            . ' VALUES ' . implode(', ', array_fill(0, count($keys), '(?, 1, NULL, ?, ?)'))
            . ' ON DUPLICATE KEY UPDATE'
            . ' attempts_count = IF(' . $since . ' < ?, 1, LEAST(attempts_count + 1, CAST(? AS UNSIGNED))),'
            . ' blocked_until = IF(' . $since . ' < ?, NULL, blocked_until),'
            . ' first_at = IF(' . $since . ' < ?, ?, first_at),'
            . ' last_at = ?'
        );
        $query->execute([...$values, $opening, self::COUNT_CAP, $opening, $opening, $moment, $moment]);

        $rows = $this->readMany($keys);
        $counts = [];

        foreach ($keys as $key) {
            if (!isset($rows[$key])) {
                throw new RuntimeException('Il conteggio dei tentativi non è stato scritto.');
            }

            $counts[$key] = (int) $rows[$key]['attempts_count'];
        }

        return $counts;
    }

    /**
     * Fissa la fine del blocco senza mai anticiparla.
     *
     * @return bool se questa chiamata ha spostato la fine del blocco
     */
    private function block(string $key, int $now, int $until): bool
    {
        $stamp = Session::stamp($until);

        $query = $this->pdo->prepare(
            'UPDATE wf_attempts SET blocked_until = ?, last_at = ?'
            . ' WHERE bucket_key = ? AND (blocked_until IS NULL OR blocked_until < ?)'
        );
        $query->execute([$stamp, Session::stamp($now), $key, $stamp]);

        return $query->rowCount() === 1;
    }

    /**
     * Azzera i conteggi di alcune chiavi e dice quanti erano.
     *
     * @param list<string> $keys
     * @return int quante righe sono state cancellate
     */
    private function forget(array $keys): int
    {
        if ($keys === []) {
            return 0;
        }

        $query = $this->pdo->prepare(
            'DELETE FROM wf_attempts WHERE bucket_key IN (' . implode(', ', array_fill(0, count($keys), '?')) . ')'
        );
        $query->execute($keys);

        return $query->rowCount();
    }
}
