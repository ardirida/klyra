<?php
declare(strict_types=1);

/**
 * Le prove dello strato dati che hanno bisogno di un database: soprattutto l'isolamento fra proprietari, poi flussi a più
 * fasi, coda dei messaggi, riconciliazione e cancellazioni.
 *
 * Uso, dalla radice del repository, con i parametri del database di sviluppo nell'ambiente:
 *   WF_DB_HOST=127.0.0.1 WF_DB_PORT=3306 WF_DB_NAME=wf_sandbox WF_DB_USER=root WF_DB_PASS=... php tools/isolamento.php
 *
 * Un host che non è locale si rifiuta. Le prove creano due proprietari di comodo, lavorano solo sulle loro righe e le
 * tolgono alla fine, anche quando una prova fallisce.
 *
 * Esiti: 0 tutte le prove passano, 1 qualcuna fallisce, 3 host non locale, 6 database che non risponde.
 */

const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1', 'host.docker.internal'];

$repositoryRoot = dirname(__DIR__);
$appRoot = $repositoryRoot . '/app-target';

require $appRoot . '/src/Core/ClassMap.php';
Wf\Core\ClassMap::register($appRoot . '/src');

use Wf\Core\AppError;
use Wf\Core\CircuitBreaker;
use Wf\Core\ConflictError;
use Wf\Core\DependencyError;
use Wf\Core\PermissionError;
use Wf\Core\Idempotency;
use Wf\Core\Language;
use Wf\Core\Logger;
use Wf\Core\Mail\RecordedTransport;
use Wf\Core\Mail\Mailer;
use Wf\Core\NotFoundError;
use Wf\Core\Queue;
use Wf\Core\Reconciliation;
use Wf\Core\ValidationError;
use Wf\Data\Accounts;
use Wf\Data\Closure;
use Wf\Data\Cluster;
use Wf\Data\Connection;
use Wf\Data\Database;
use Wf\Data\Destination;
use Wf\Data\Divergences;
use Wf\Data\EmailChange;
use Wf\Data\EventLog;
use Wf\Data\Goals;
use Wf\Data\Inventory;
use Wf\Data\Loans;
use Wf\Data\MailQueue;
use Wf\Data\Memberships;
use Wf\Data\Onboarding;
use Wf\Data\Operations;
use Wf\Data\Page;
use Wf\Data\PasswordReset;
use Wf\Data\PublicId;
use Wf\Data\ReclaimPoints;
use Wf\Data\Recurring;
use Wf\Data\Repository;
use Wf\Data\Rotation;
use Wf\Data\Scenarios;
use Wf\Data\SecondFactor;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Data\Trash;
use Wf\Data\Users;
use Wf\Data\Version;
use Wf\Data\WaiverOutcome;
use Wf\Data\WorkspaceRepository;
use Wf\Security\Encryption;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\RecoveryCodes;
use Wf\Security\SecretBox;
use Wf\Security\Session;
use Wf\Security\Token;
use Wf\Security\Totp;
use Wf\View\Text;

$host = (string) (getenv('WF_DB_HOST') ?: '127.0.0.1');
$port = (int) (getenv('WF_DB_PORT') ?: '3306');
$name = (string) (getenv('WF_DB_NAME') ?: 'wf_sandbox');
$user = (string) (getenv('WF_DB_USER') ?: 'root');
$password = (string) (getenv('WF_DB_PASS') ?: '');

if (!in_array($host, LOCAL_HOSTS, true)) {
    fwrite(STDERR, "RIFIUTATO: '" . $host . "' non è un host locale.\n");
    exit(3);
}

try {
    $pdo = Database::open(
        Database::dsn($host, $port, $name),
        $user,
        $password,
        Database::DEFAULT_TIMEOUT_SECONDS,
    );
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(6);
}

$passed = 0;
$failed = 0;

$check = function (string $name, mixed $expected, mixed $actual) use (&$passed, &$failed): void {
    if ($expected === $actual) {
        $passed++;

        return;
    }

    $failed++;
    printf(
        "  [FALLITO] %s\n            atteso:   %s\n            ottenuto: %s\n",
        $name,
        var_export($expected, true),
        var_export($actual, true),
    );
};

/** Verifica che una chiamata sollevi, e che sollevi la classe attesa. */
$refuses = function (string $name, string $expected, callable $run) use (&$passed, &$failed): void {
    try {
        $run();
        $failed++;
        printf("  [FALLITO] %s\n            atteso:   %s\n            ottenuto: nessun rifiuto\n", $name, $expected);
    } catch (Throwable $raised) {
        if ($raised instanceof $expected) {
            $passed++;

            return;
        }

        $failed++;
        printf(
            "  [FALLITO] %s\n            atteso:   %s\n            ottenuto: %s: %s\n",
            $name,
            $expected,
            $raised::class,
            $raised->getMessage(),
        );
    }
};

/** Il messaggio con cui una chiamata rifiuta, per confrontare due rifiuti. */
$refusalOf = static function (callable $run): string {
    try {
        $run();

        return 'nessun rifiuto';
    } catch (Throwable $raised) {
        return $raised::class . ': ' . $raised->getMessage();
    }
};

echo "Prove di isolamento su $name\n\n";

/**
 * Crea una persona di comodo con il suo spazio e restituisce tutti e due.
 *
 * @return array{user: int, space: int}
 */
$makeOwner = static function (Connection $pdo, string $tag): array {
    $insert = $pdo->prepare(
        'INSERT INTO wf_users (username, name, email, password_hash, active)'
        . ' VALUES (?, ?, ?, ?, 1)'
    );
    $insert->execute([$tag, $tag, $tag . '@prova.invalid', 'non-una-password']);

    $userId = (int) $pdo->lastInsertId();

    return ['user' => $userId, 'space' => Memberships::found($pdo, $userId, $tag)];
};

$owners = [];

try {
    $first = $makeOwner($pdo, 'isolamento-a-' . bin2hex(random_bytes(4)));
    $second = $makeOwner($pdo, 'isolamento-b-' . bin2hex(random_bytes(4)));

    $owners[] = $mine = $first['user'];
    $owners[] = $theirs = $second['user'];
    $mySpace = $first['space'];
    $theirSpace = $second['space'];

    /** L'appartenenza con cui si costruisce un deposito dello spazio. */
    $mineAs = static fn (string $role): Membership => new Membership($mySpace, $mine, $role);
    $theirsAs = static fn (string $role): Membership => new Membership($theirSpace, $theirs, $role);

    $myAccounts = new Accounts($pdo, $mineAs(Permissions::OWNER));
    $theirAccounts = new Accounts($pdo, $theirsAs(Permissions::OWNER));
    $myMovements = new Recurring($pdo, $mineAs(Permissions::OWNER));
    $theirMovements = new Recurring($pdo, $theirsAs(Permissions::OWNER));
    $guestMovements = new Recurring($pdo, $mineAs(Permissions::GUEST));

    $today = '2026-01-15';

    // Il deposito non esiste senza proprietario.
    echo "Costruzione del deposito\n";

    $refuses('un deposito senza proprietario non si costruisce', RuntimeException::class,
        static fn () => new Accounts($pdo, new Membership(0, $mine, Permissions::OWNER)));
    $refuses('un proprietario negativo non si costruisce', RuntimeException::class,
        static fn () => new Accounts($pdo, new Membership(-1, $mine, Permissions::OWNER)));
    $refuses('un ruolo non dichiarato non si costruisce', RuntimeException::class,
        static fn () => new Accounts($pdo, $mineAs('amministratore')));

    // Un'interrogazione che dimentica il vincolo non parte.
    $forgetful = new class ($pdo, $mineAs(Permissions::OWNER)) extends WorkspaceRepository {
        /** Chiede tutte le righe senza nominare lo spazio, cosa che il deposito deve rifiutare. */
        public function readEverything(): void
        {
            $this->many('SELECT id FROM wf_accounts');
        }
    };

    $refuses('una lettura senza vincolo di appartenenza fallisce invece di leggere tutto',
        RuntimeException::class, static fn () => $forgetful->readEverything());

    // Le righe su cui si lavora.
    $myAccountId = $myAccounts->create(['name' => 'Conto mio', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 120000, 'position' => 1]);
    $theirAccountId = $theirAccounts->create(['name' => 'Conto loro', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 999900, 'position' => 1]);

    $myMovementId = $myMovements->create(['name' => 'Affitto mio', 'amountCents' => 90000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $myAccountId]);
    $theirMovementId = $theirMovements->create(['name' => 'Affitto loro', 'amountCents' => 80000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $theirAccountId]);

    $absentId = $theirAccountId + 100000;

    // La barriera dentro il motore: interrogazioni scritte a mano, senza vincolo, vedono solo lo spazio dichiarato dalla
    // connessione.
    echo "La barriera dentro il motore\n";

    $idsOf = static fn (array $rows): array => array_map(static fn (array $row): int => (int) $row['id'], $rows);
    $byHand = static fn (Connection $on, string $sql): array => $on->query($sql)->fetchAll();

    // Una connessione appena aperta, senza spazio dichiarato, vede zero righe.
    $silent = Database::open(
        Database::dsn($host, $port, $name),
        $user,
        $password,
        Database::DEFAULT_TIMEOUT_SECONDS,
    );

    $check('una connessione che non ha dichiarato nessuno spazio non vede nessun conto',
        [], $byHand($silent, 'SELECT id FROM wf_accounts_own'));
    $check('e nessun movimento', [], $byHand($silent, 'SELECT id FROM wf_recurring_own'));
    $check('e nessun parametro di calcolo', [], $byHand($silent, 'SELECT workspace_id FROM wf_settings_own'));

    // Le righe ci sono, viste dalla porta larga.
    $check('e intanto le righe esistono, viste dalla porta larga',
        true, count($byHand($silent, 'SELECT id FROM wf_recurring_all')) >= 2);

    // Dichiarato uno spazio, si vedono solo le sue righe.
    $silent->useWorkspace($mySpace);

    $check('dichiarato il proprio spazio, la porta senza vincolo porta solo i propri conti',
        [$myAccountId], $idsOf($byHand($silent, 'SELECT id FROM wf_accounts_own')));
    $check('e solo i propri movimenti',
        [$myMovementId], $idsOf($byHand($silent, 'SELECT id FROM wf_recurring_own')));

    // La riga altrui chiesta per identificativo o per spazio non c'è.
    $check('la riga altrui chiesta per identificativo esce vuota',
        [], $byHand($silent, 'SELECT id FROM wf_accounts_own WHERE id = ' . $theirAccountId));
    $check('e chiesta per spazio altrui pure',
        [], $byHand($silent, 'SELECT id FROM wf_accounts_own WHERE workspace_id = ' . $theirSpace));

    // Le scritture valgono nei due versi: niente righe nuove in uno spazio altrui, niente modifiche a righe altrui.
    $refuses('un conto non si può far nascere in uno spazio altrui', PDOException::class,
        static function () use ($silent, $theirSpace): void {
            $intruder = $silent->prepare(
                'INSERT INTO wf_accounts_own (workspace_id, public_id, name, type, liquid, currency,'
                . ' balance_cents, sort_order) VALUES (:space, :public, :name, :type, 1, :currency, 100, 99)'
            );
            $intruder->execute([
                'space' => $theirSpace,
                'public' => PublicId::next(),
                'name' => 'Conto intruso',
                'type' => 'checking',
                'currency' => 'EUR',
            ]);
        });

    $rename = $silent->prepare('UPDATE wf_accounts_own SET name = :name WHERE id = :id');
    $rename->execute(['name' => 'Rubato', 'id' => $theirAccountId]);

    $check('la riga altrui non si rinomina, e non perché la condizione la escluda',
        0, $rename->rowCount());

    $remove = $silent->prepare('DELETE FROM wf_accounts_own WHERE id = :id');
    $remove->execute(['id' => $theirAccountId]);

    $check('la riga altrui non si cancella', 0, $remove->rowCount());

    // La barriera nasconde, non cancella: dall'altro spazio la riga è ancora lì.
    $silent->useWorkspace($theirSpace);

    $check('la riga altrui è rimasta intatta, e si rivede dichiarando il suo spazio',
        'Conto loro',
        (string) $byHand($silent, 'SELECT name FROM wf_accounts_own WHERE id = ' . $theirAccountId)[0]['name']);

    // Due depositi di due spazi sulla stessa connessione: ognuno vede il suo, in qualunque ordine.
    $sharedMine = new Accounts($silent, $mineAs(Permissions::OWNER));
    $sharedTheirs = new Accounts($silent, $theirsAs(Permissions::OWNER));

    $check('sulla stessa connessione il deposito altrui vede il proprio conto',
        'Conto loro', (string) $sharedTheirs->find($theirAccountId)['name']);
    $check('e subito dopo il deposito proprio vede il proprio',
        'Conto mio', (string) $sharedMine->find($myAccountId)['name']);
    $check('e non vede quello altrui', null, $sharedMine->find($theirAccountId));

    // Lettura per identificativo.
    echo "Lettura di una riga altrui\n";

    $check('il conto proprio si legge', 'Conto mio', (string) $myAccounts->find($myAccountId)['name']);
    $check('il conto altrui non si legge', null, $myAccounts->find($theirAccountId));
    $check('il conto inesistente non si legge', null, $myAccounts->find($absentId));
    $check('il movimento proprio si legge', 'Affitto mio', (string) $myMovements->find($myMovementId)['name']);
    $check('il movimento altrui non si legge', null, $myMovements->find($theirMovementId));
    $check('lo storico altrui esce vuoto', [], $myMovements->history($theirMovementId)['rows']);
    $check('lo storico proprio non esce vuoto', 1, count($myMovements->history($myMovementId)['rows']));

    // Nessun elenco lascia passare una riga altrui.
    $listedAccounts = array_map(static fn (array $row): int => (int) $row['id'], $myAccounts->page(null, null)['rows']);
    $listedMovements = array_map(static fn (array $row): int => (int) $row['id'], $myMovements->page(null, null)['rows']);

    $check('l elenco dei conti porta solo i propri', [$myAccountId], $listedAccounts);
    $check('l elenco dei movimenti porta solo i propri', [$myMovementId], $listedMovements);

    // Una modifica su un identificativo altrui non cambia niente e risponde come una riga assente.
    echo "Modifica di una riga altrui\n";

    $stateOf = static function (Connection $pdo, string $table, int $id): array {
        $query = $pdo->prepare('SELECT * FROM ' . $table . ' WHERE id = ?');
        $query->execute([$id]);

        return (array) $query->fetch();
    };

    $accountBefore = $stateOf($pdo, 'wf_accounts', $theirAccountId);
    $movementBefore = $stateOf($pdo, 'wf_recurring', $theirMovementId);

    // La revisione presentata è quella vera della riga altrui.
    $theirAccountVersion = (int) $accountBefore['version'];
    $theirMovementVersion = (int) $movementBefore['version'];

    $refuses('modificare il conto altrui viene rifiutato', NotFoundError::class,
        static fn () => $myAccounts->update($theirAccountId, $theirAccountVersion, ['name' => 'Rubato', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1]));
    $refuses('archiviare il conto altrui viene rifiutato', NotFoundError::class,
        static fn () => $myAccounts->archive($theirAccountId, $theirAccountVersion, '2026-01-15 10:00:00'));
    $refuses('ripristinare il conto altrui viene rifiutato', NotFoundError::class,
        static fn () => $myAccounts->restore($theirAccountId, $theirAccountVersion));
    $refuses('modificare il movimento altrui viene rifiutato', NotFoundError::class,
        static fn () => $myMovements->update($theirMovementId, $theirMovementVersion, ['name' => 'Rubato', 'amountCents' => 1, 'validFrom' => $today]));
    $refuses('sospendere il movimento altrui viene rifiutato', NotFoundError::class,
        static fn () => $myMovements->setStatus($theirMovementId, $theirMovementVersion, Recurring::PAUSED));
    $refuses('cancellare il movimento altrui viene rifiutato', NotFoundError::class,
        static fn () => $myMovements->delete($theirMovementId, $theirMovementVersion, $today . ' 00:00:00'));

    $check('il conto altrui è rimasto identico', $accountBefore, $stateOf($pdo, 'wf_accounts', $theirAccountId));
    $check('il movimento altrui è rimasto identico', $movementBefore, $stateOf($pdo, 'wf_recurring', $theirMovementId));

    // I due rifiuti sono lo stesso rifiuto.
    $check(
        'il conto altrui e il conto inesistente rifiutano allo stesso modo',
        $refusalOf(static fn () => $myAccounts->update($absentId, $theirAccountVersion, ['name' => 'X', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1])),
        $refusalOf(static fn () => $myAccounts->update($theirAccountId, $theirAccountVersion, ['name' => 'X', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1])),
    );
    $check(
        'il movimento altrui e il movimento inesistente rifiutano allo stesso modo',
        $refusalOf(static fn () => $myMovements->delete($absentId, $theirMovementVersion, $today . ' 00:00:00')),
        $refusalOf(static fn () => $myMovements->delete($theirMovementId, $theirMovementVersion, $today . ' 00:00:00')),
    );

    // Un identificativo altrui non entra nemmeno come riferimento.
    echo "Riferimento a una riga altrui\n";

    $countMine = static function (Connection $pdo, int $space): int {
        $query = $pdo->prepare('SELECT COUNT(*) FROM wf_recurring WHERE workspace_id = ?');
        $query->execute([$space]);

        return (int) $query->fetchColumn();
    };

    $before = $countMine($pdo, $mySpace);
    $refuses('associare il conto altrui a un movimento proprio viene rifiutato', NotFoundError::class,
        static fn () => $myMovements->create(['name' => 'Prestanome', 'amountCents' => 1000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $theirAccountId]));
    $check('il movimento rifiutato non è stato creato', $before, $countMine($pdo, $mySpace));

    $check(
        'il conto altrui e il conto inesistente rifiutano allo stesso modo anche come riferimento',
        $refusalOf(static fn () => $myMovements->create(['name' => 'X', 'amountCents' => 1000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $absentId])),
        $refusalOf(static fn () => $myMovements->create(['name' => 'X', 'amountCents' => 1000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $theirAccountId])),
    );

    // Il permesso viene prima della riga.
    echo "Permesso del ruolo\n";

    $check('l ospite legge i movimenti', 1, count($guestMovements->page(null, null)['rows']));
    $refuses('l ospite non scrive', PermissionError::class,
        static fn () => $guestMovements->setStatus($myMovementId, Version::FIRST, Recurring::PAUSED));
    $refuses('l ospite non cancella', PermissionError::class,
        static fn () => $guestMovements->delete($myMovementId, Version::FIRST, $today . ' 00:00:00'));

    // L'ospite riceve il rifiuto del permesso prima che la riga venga cercata.
    $guestAccountStore = new Accounts($pdo, $mineAs(Permissions::GUEST));
    $accountVersionNow = (int) $myAccounts->find($myAccountId)['version'];
    $guardedRows = static fn (): array => [
        $stateOf($pdo, 'wf_accounts', $myAccountId),
        $stateOf($pdo, 'wf_recurring', $myMovementId),
    ];
    $rowsBefore = $guardedRows();

    $refuses('l ospite non modifica un conto', PermissionError::class,
        static fn () => $guestAccountStore->update($myAccountId, $accountVersionNow, ['name' => 'Rubato', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1]));
    $refuses('l ospite non archivia un conto', PermissionError::class,
        static fn () => $guestAccountStore->archive($myAccountId, $accountVersionNow, $today . ' 00:00:00'));
    $refuses('l ospite non ripristina un conto', PermissionError::class,
        static fn () => $guestAccountStore->restore($myAccountId, $accountVersionNow));
    $refuses('l ospite non crea un movimento', PermissionError::class,
        static fn () => $guestMovements->create(['name' => 'Movimento dell ospite', 'amountCents' => 100, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId]));
    $refuses('l ospite non modifica un movimento', PermissionError::class,
        static fn () => $guestMovements->update($myMovementId, Version::FIRST, ['name' => 'Rubato', 'amountCents' => 1, 'validFrom' => $today]));
    $refuses('l ospite non cambia la necessità di un movimento', PermissionError::class,
        static fn () => $guestMovements->setEssential($myMovementId, Version::FIRST, 0));

    $check('e il conto e il movimento sono rimasti identici', $rowsBefore, $guardedRows());

    // Le due scritture di una modifica di importo sono una cosa sola.
    echo "Storico degli importi\n";

    /** La revisione attuale del movimento. */
    $movementVersion = static fn (): int => (int) $myMovements->find($myMovementId)['version'];

    $myMovements->update($myMovementId, $movementVersion(), ['name' => 'Affitto mio', 'amountCents' => 95000, 'validFrom' => '2026-02-01', 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $myAccountId]);
    $check('l aumento ha lasciato la sua riga', 2, count($myMovements->history($myMovementId)['rows']));

    $myMovements->update($myMovementId, $movementVersion(), ['name' => 'Affitto rinominato', 'amountCents' => 95000, 'validFrom' => '2026-03-01', 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $myAccountId]);
    $check('un importo invariato non aggiunge storico', 2, count($myMovements->history($myMovementId)['rows']));
    $check('il resto della riga è cambiato lo stesso', 'Affitto rinominato', (string) $myMovements->find($myMovementId)['name']);

    // Una data impossibile fa fallire tutta la modifica.
    $refuses('una data impossibile fa fallire la modifica', PDOException::class,
        static fn () => $myMovements->update($myMovementId, $movementVersion(), ['name' => 'Affitto mio', 'amountCents' => 111100, 'validFrom' => 'non-una-data', 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $myAccountId]));
    $check('l importo è tornato indietro con lo storico', 95000, (int) $myMovements->find($myMovementId)['amount_cents']);
    $check('e nessuna riga di storico è rimasta', 2, count($myMovements->history($myMovementId)['rows']));

    // Paginazione: nessuna riga saltata, nessuna ripetuta.
    echo "Paginazione a segnalibro\n";

    for ($i = 1; $i <= 7; $i++) {
        $myMovements->create(['name' => 'Uscita ' . $i, 'amountCents' => 1000 * $i, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId]);
    }

    $walked = [];
    $cursor = null;
    $rounds = 0;

    do {
        $page = $myMovements->page($cursor, 3);
        foreach ($page['rows'] as $row) {
            $walked[] = (int) $row['id'];
        }
        $cursor = $page['next'];
        $rounds++;
    } while ($cursor !== null && $rounds < 20);

    $everything = $myMovements->page(null, Page::MAX_SIZE)['rows'];
    $expected = array_map(static fn (array $row): int => (int) $row['id'], $everything);

    $check('sfogliando si vede tutto, una volta sola e nello stesso ordine', $expected, $walked);
    $check('e ci sono voluti i giri previsti', 3, $rounds);
    $check('l ultima pagina non promette un seguito', null, $myMovements->page(null, Page::MAX_SIZE)['next']);

    $check('la dimensione predefinita vale quando non se ne chiede una', Page::DEFAULT_SIZE, $myMovements->page(null, null)['size']);
    $check('oltre il tetto si riceve il tetto', Page::MAX_SIZE, $myMovements->page(null, 500)['size']);
    $check('e la riduzione viene dichiarata', true, $myMovements->page(null, 500)['reduced']);
    $check('una dimensione ammessa non è una riduzione', false, $myMovements->page(null, 5)['reduced']);

    // Il numero di interrogazioni non cresce con le righe.
    echo "Interrogazioni per elenco\n";

    $small = $pdo->statements();
    $myMovements->page(null, 10);
    $small = $pdo->statements() - $small;

    $large = $pdo->statements();
    $myMovements->page(null, 100);
    $large = $pdo->statements() - $large;

    $check('una pagina costa una sola interrogazione', 1, $small);
    $check('e dieci volte le righe costano lo stesso', $small, $large);

    $small = $pdo->statements();
    $myAccounts->page(null, 10);
    $small = $pdo->statements() - $small;

    $large = $pdo->statements();
    $myAccounts->page(null, 100);
    $large = $pdo->statements() - $large;

    $check('vale anche per i conti', 1, $small);
    $check('anche con dieci volte le righe', $small, $large);

    // Il nome del conto è unico per spazio, non nell'installazione.
    echo "Nome del conto\n";

    $sameName = $theirAccounts->create(['name' => 'Conto mio', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 2]);
    $check('due proprietari possono avere un conto con lo stesso nome', true, $sameName > 0);
    $refuses('lo stesso proprietario no', ConflictError::class,
        static fn () => $myAccounts->create(['name' => 'Conto mio', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 2]));

    // Salvare la stessa riga da due schede dà un conflitto sulla seconda, senza sovrascrivere.
    echo "Revisione e scritture concorrenti\n";

    // Due schede leggono la stessa revisione; la prima che salva la fa avanzare.
    $firstTab = $myAccounts->find($myAccountId);
    $secondTab = $myAccounts->find($myAccountId);
    $readVersion = (int) $firstTab['version'];

    $check('le due schede hanno letto la stessa revisione', $readVersion, (int) $secondTab['version']);

    $myAccounts->update($myAccountId, $readVersion, ['name' => 'Conto della prima scheda', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 150000, 'position' => 1]);

    $check('chi salva per primo fa avanzare la revisione di uno', $readVersion + 1,
        (int) $myAccounts->find($myAccountId)['version']);

    $refuses('la seconda scheda riceve un conflitto', ConflictError::class,
        static fn () => $myAccounts->update($myAccountId, $readVersion, ['name' => 'Conto della seconda scheda', 'type' => 'savings', 'liquid' => 0, 'currency' => 'EUR', 'balanceCents' => 10, 'position' => 9]));

    $afterClash = $myAccounts->find($myAccountId);

    $check('e non ha sovrascritto il nome', 'Conto della prima scheda', (string) $afterClash['name']);
    $check('nemmeno il saldo', 150000, (int) $afterClash['balance_cents']);
    $check('nemmeno il tipo', 'checking', (string) $afterClash['type']);
    $check('e la revisione non è avanzata una seconda volta', $readVersion + 1, (int) $afterClash['version']);

    // Dopo aver ricaricato, il salvataggio passa.
    $myAccounts->update($myAccountId, (int) $afterClash['version'], ['name' => 'Conto riletto', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 151000, 'position' => 1]);

    $check('ricaricata la riga, la modifica passa', 'Conto riletto', (string) $myAccounts->find($myAccountId)['name']);

    // Verso una riga altrui il conflitto resta la risposta della riga assente.
    $check(
        'una revisione qualunque su una riga altrui risponde come una riga assente',
        $refusalOf(static fn () => $myAccounts->update($absentId, Version::FIRST, ['name' => 'X', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1])),
        $refusalOf(static fn () => $myAccounts->update($theirAccountId, $theirAccountVersion + 5, ['name' => 'X', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 0, 'position' => 1])),
    );
    $check(
        'e vale anche per una cancellazione',
        $refusalOf(static fn () => $myMovements->delete($absentId, Version::FIRST, $today . ' 00:00:00')),
        $refusalOf(static fn () => $myMovements->delete($theirMovementId, $theirMovementVersion + 5, $today . ' 00:00:00')),
    );

    // Sospensione e cancellazione fanno lo stesso confronto.
    $staleVersion = $movementVersion();

    $myMovements->setStatus($myMovementId, $staleVersion, Recurring::PAUSED);

    $check('la sospensione avanza la revisione', $staleVersion + 1, $movementVersion());
    $check('e il movimento è sospeso', Recurring::PAUSED, (string) $myMovements->find($myMovementId)['status']);

    $refuses('rimetterlo in vigore con la revisione vecchia viene rifiutato', ConflictError::class,
        static fn () => $myMovements->setStatus($myMovementId, $staleVersion, Recurring::ACTIVE));
    $check('e il movimento è rimasto sospeso', Recurring::PAUSED, (string) $myMovements->find($myMovementId)['status']);

    $refuses('cancellarlo con la revisione vecchia viene rifiutato', ConflictError::class,
        static fn () => $myMovements->delete($myMovementId, $staleVersion, $today . ' 00:00:00'));
    $check('e il movimento è ancora lì', 'Affitto rinominato', (string) $myMovements->find($myMovementId)['name']);

    // Chiedere lo stato che la riga ha già si dichiara come conflitto.
    $refuses('sospendere ciò che è già sospeso viene dichiarato invece di riuscire', ConflictError::class,
        static fn () => $myMovements->setStatus($myMovementId, $movementVersion(), Recurring::PAUSED));
    $check('e la revisione non si è mossa', $staleVersion + 1, $movementVersion());

    $myMovements->setStatus($myMovementId, $movementVersion(), Recurring::ACTIVE);
    $check('con la revisione buona il movimento torna in vigore', Recurring::ACTIVE,
        (string) $myMovements->find($myMovementId)['status']);

    // Archiviazione e ripristino non spostano la data di chiusura.
    $accountVersion = (int) $myAccounts->find($myAccountId)['version'];
    $closedAt = '2026-01-15 10:00:00';

    $myAccounts->archive($myAccountId, $accountVersion, $closedAt);

    $refuses('archiviare di nuovo con la revisione vecchia viene rifiutato', ConflictError::class,
        static fn () => $myAccounts->archive($myAccountId, $accountVersion, '2026-06-30 12:00:00'));
    $check('e la data di chiusura è rimasta quella vera', $closedAt,
        (string) $myAccounts->find($myAccountId)['archived_at']);

    $myAccounts->restore($myAccountId, $accountVersion + 1);
    $check('il ripristino con la revisione buona riporta il conto negli elenchi', null,
        $myAccounts->find($myAccountId)['archived_at']);

    // Una scrittura che dimentica il confronto non parte.
    $careless = new class ($pdo, $mineAs(Permissions::OWNER)) extends WorkspaceRepository {
        /** Scrive senza confrontare la revisione, cosa che il deposito deve rifiutare. */
        public function writeWithoutComparing(int $id): void
        {
            $this->revise(
                'UPDATE wf_accounts SET sort_order = 9 WHERE workspace_id = :owner AND id = :id',
                ['id' => $id],
                Version::FIRST,
                static fn (): ?int => null,
            );
        }
    };

    $refuses('una scrittura che dimentica il confronto di revisione non parte',
        RuntimeException::class, static fn () => $careless->writeWithoutComparing($myAccountId));

    $check(
        'una revisione fuori intervallo è un difetto del programma, non un errore di chi invia',
        true,
        str_starts_with(
            $refusalOf(static fn () => $myAccounts->restore($myAccountId, 0)),
            'RuntimeException:',
        ),
    );

    // Due invii identici dello stesso salvataggio producono una riga sola.
    echo "Identificativo di operazione\n";

    // Un istante fisso, per provare la finestra di validità senza aspettare.
    $now = 1768471200;

    $myOperations = new Operations($pdo, $mine, Permissions::OWNER);
    $theirOperations = new Operations($pdo, $theirs, Permissions::OWNER);

    $countNamed = static function (Connection $pdo, int $space, string $label): int {
        $query = $pdo->prepare('SELECT COUNT(*) FROM wf_recurring WHERE workspace_id = ? AND name = ?');
        $query->execute([$space, $label]);

        return (int) $query->fetchColumn();
    };

    $countOperations = static function (Connection $pdo, int $owner): int {
        $query = $pdo->prepare('SELECT COUNT(*) FROM wf_operations WHERE user_id = ?');
        $query->execute([$owner]);

        return (int) $query->fetchColumn();
    };

    $key = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
    $secondKey = '123e4567-e89b-42d3-a456-426614174000';
    $retryKey = 'f81d4fae-7dec-41d0-a765-00a0c91e6bf6';
    $theirKey = '9b2d5f1c-3a44-4e88-b0d1-6c2f7a9e4d33';

    $save = static fn (): array => [
        'id' => $myMovements->create(['name' => 'Abbonamento', 'amountCents' => 1200, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId]),
    ];
    $theirSave = static fn (): array => [
        'id' => $theirMovements->create(['name' => 'Abbonamento', 'amountCents' => 1200, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $theirAccountId]),
    ];

    $sent = $myOperations->once($now, $key, 'recurring.create', $save);
    $resent = $myOperations->once($now, $key, 'recurring.create', $save);

    $check('il primo invio esegue', false, $sent['replayed']);
    $check('il secondo invio non esegue', true, $resent['replayed']);
    $check('e consegna lo stesso esito del primo', $sent['result'], $resent['result']);
    $check('due invii identici lasciano una riga sola', 1, $countNamed($pdo, $mySpace, 'Abbonamento'));
    $check('e un ricordo solo', 1, $countOperations($pdo, $mine));

    $other = $myOperations->once($now, $secondKey, 'recurring.create', $save);

    $check('un identificativo nuovo esegue davvero', false, $other['replayed']);
    $check('e la sua riga esiste', 2, $countNamed($pdo, $mySpace, 'Abbonamento'));

    // Che cosa viene rifiutato, senza lasciare tracce.
    $refuses("lo stesso identificativo su un'altra operazione viene rifiutato", ValidationError::class,
        static fn () => $myOperations->once($now, $key, 'recurring.delete', $save));
    $refuses('un identificativo deforme viene rifiutato', ValidationError::class,
        static fn () => $myOperations->once($now, 'non-un-identificativo', 'recurring.create', $save));
    $refuses('il valore di soli zeri viene rifiutato', ValidationError::class,
        static fn () => $myOperations->once($now, '00000000-0000-0000-0000-000000000000', 'recurring.create', $save));
    $check(
        "un nome di operazione non ammesso è un difetto del programma, non un errore di chi invia",
        true,
        str_starts_with(
            $refusalOf(static fn () => $myOperations->once($now, $retryKey, 'Non Ammesso', $save)),
            'RuntimeException:',
        ),
    );
    $check('nessuno dei rifiuti ha creato una riga', 2, $countNamed($pdo, $mySpace, 'Abbonamento'));
    $check('e nessuno ha consumato un identificativo', 2, $countOperations($pdo, $mine));

    // La chiave di un altro non si riusa e non racconta niente.
    $theirsBefore = $countMine($pdo, $theirSpace);

    $refuses("l'identificativo di un altro proprietario non si riusa", ConflictError::class,
        static fn () => $theirOperations->once($now, $key, 'recurring.create', $theirSave));
    $check('e il tentativo non ha lasciato niente', $theirsBefore, $countMine($pdo, $theirSpace));
    $check('nemmeno un ricordo', 0, $countOperations($pdo, $theirs));

    // Un tentativo fallito non consuma l'identificativo.
    $halfway = static function () use ($myMovements, $today, $myAccountId): array {
        $myMovements->create(['name' => 'A meta strada', 'amountCents' => 700, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId]);

        throw new DomainException('guasto a operazione iniziata');
    };

    $refuses('un lavoro che fallisce risale', DomainException::class,
        static fn () => $myOperations->once($now, $retryKey, 'recurring.create', $halfway));
    $check('la scrittura iniziata è stata annullata', 0, $countNamed($pdo, $mySpace, 'A meta strada'));
    $check("e l'identificativo non è stato consumato", 2, $countOperations($pdo, $mine));

    $recovered = $myOperations->once($now, $retryKey, 'recurring.create', $save);

    $check('lo stesso identificativo esegue davvero al tentativo seguente', false, $recovered['replayed']);
    $check('e la riga stavolta è rimasta', 3, $countNamed($pdo, $mySpace, 'Abbonamento'));

    $theirSent = $theirOperations->once($now, $theirKey, 'recurring.create', $theirSave);

    $check("l'altro proprietario salva con il proprio identificativo", false, $theirSent['replayed']);
    $check('e ha il suo ricordo', 1, $countOperations($pdo, $theirs));

    // La finestra di validità è la cancellazione.
    $check('una pulizia che non trova niente da togliere non è un fallimento', 0, $myOperations->purge($now));
    $check('e non toglie niente', 3, $countOperations($pdo, $mine));

    $later = $now + Idempotency::WINDOW_SECONDS + 1;
    $expired = $myOperations->once($later, $key, 'recurring.create', $save);

    $check('oltre la finestra lo stesso identificativo esegue di nuovo', false, $expired['replayed']);
    $check('e la riga nuova esiste', 4, $countNamed($pdo, $mySpace, 'Abbonamento'));
    $check('dei ricordi scaduti resta solo quello appena scritto', 1, $countOperations($pdo, $mine));
    $check("il ricordo dell'altro proprietario non è stato toccato", 1, $countOperations($pdo, $theirs));

    $check('la pulizia dice quante righe ha tolto', 1, $myOperations->purge($later + Idempotency::WINDOW_SECONDS + 1));
    $check('e le ha tolte solo al proprio proprietario', 0, $countOperations($pdo, $mine));
    $check("quello dell'altro è ancora lì", 1, $countOperations($pdo, $theirs));

    // Registrazione e conferma dell'indirizzo: il secondo passo non si salta.
    echo "\nRegistrazione e conferma dell'indirizzo\n";

    $logger = new Logger(sys_get_temp_dir(), 'prova', 'aaaaaaaa', 'origine');
    $events = new EventLog($pdo, $logger, 'impronta-di-prova');
    $tokens = new Tokens($pdo);
    $signup = new Signup($pdo, $tokens, $events);

    // Un istante nel passato: la pulizia dei collegamenti non ha proprietario e porterebbe via anche quelli altrui.
    $now = 1700000000;
    $tag = 'registrazione-' . bin2hex(random_bytes(4));
    $address = $tag . '@prova.invalid';
    $consent = [
        'purpose' => 'privacy_notice',
        'document' => 'privacy-notice.php',
        'hash' => str_repeat('a', 64),
        'channel' => 'signup_form',
    ];
    $first = Token::newToken();
    $link = [
        'print' => Token::fingerprint($first),
        'type' => Token::EMAIL_VERIFY,
        'expires' => $now + Token::EMAIL_VERIFY_SECONDS,
    ];

    /** Quante righe ha una tabella per una persona. */
    $countFor = static function (Connection $pdo, string $table, int $owner): int {
        $read = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE user_id = ?');
        $read->execute([$owner]);

        return (int) $read->fetchColumn();
    };

    /** Quante righe ha una tabella nello spazio di una persona. */
    $countInSpace = static function (Connection $pdo, string $table, int $owner): int {
        $read = $pdo->prepare(
            'SELECT COUNT(*) FROM ' . $table . ' t'
            . ' JOIN wf_memberships m ON m.workspace_id = t.workspace_id WHERE m.user_id = ?',
        );
        $read->execute([$owner]);

        return (int) $read->fetchColumn();
    };

    /** Una colonna della riga di una persona. */
    $columnOf = static function (Connection $pdo, string $column, int $owner): mixed {
        $read = $pdo->prepare('SELECT ' . $column . ' FROM wf_users WHERE id = ?');
        $read->execute([$owner]);

        return $read->fetchColumn();
    };

    $check("un indirizzo mai visto non risulta noto", null, $signup->lookup($address, $now));

    $born = $signup->create(
        ['email' => $address, 'name' => 'Persona Di Prova', 'hash' => 'derivazione-di-prova'],
        $consent,
        $link,
        $now,
    );
    $owners[] = $born;

    $check('il conto nasce', true, $born > 0);
    $check("nasce con l'indirizzo non confermato", null, $columnOf($pdo, 'email_verified_at', $born));
    $check('e non disattivato, che è un altro fatto', 1, (int) $columnOf($pdo, 'active', $born));
    $check('fonda il proprio spazio e lo possiede', Permissions::OWNER, Memberships::lookup($pdo, $born, time())?->role);
    $check('nasce con i parametri del proprio spazio', 1, $countInSpace($pdo, 'wf_settings', $born));
    $check('nasce con il consenso appena dato', 1, $countFor($pdo, 'wf_consents', $born));
    $check('e con un collegamento da usare', 1, $countFor($pdo, 'wf_tokens', $born));

    $consentRow = $pdo->prepare('SELECT purpose, document, text_hash, channel FROM wf_consents WHERE user_id = ?');
    $consentRow->execute([$born]);
    $check(
        'il consenso conserva finalità, documento, versione del testo e schermata',
        ['purpose' => 'privacy_notice', 'document' => 'privacy-notice.php', 'text_hash' => str_repeat('a', 64), 'channel' => 'signup_form'],
        $consentRow->fetch(),
    );

    $check('adesso quell\'indirizzo risulta noto e in attesa', ['id' => $born, 'verified' => false], $signup->lookup($address, $now));

    // Un secondo invio sullo stesso indirizzo non confermato riscrive la password e sostituisce il collegamento.
    $second = Token::newToken();
    $renewed = $signup->renew(
        $born,
        'derivazione-nuova',
        $consent,
        ['print' => Token::fingerprint($second), 'type' => Token::EMAIL_VERIFY, 'expires' => $now + Token::EMAIL_VERIFY_SECONDS],
        $now + 60,
    );

    $check('un secondo invio su un conto in attesa passa', true, $renewed);
    $check('e non crea un secondo conto', $born, $signup->lookup($address, $now)['id']);
    $check('la password diventa quella appena inviata', 'derivazione-nuova', $columnOf($pdo, 'password_hash', $born));
    $check('il collegamento precedente sparisce', 1, $countFor($pdo, 'wf_tokens', $born));
    $check('e ne resta traccia nel registro dei consensi', 2, $countFor($pdo, 'wf_consents', $born));

    $check(
        'il collegamento sostituito non conferma più niente',
        null,
        $signup->confirm(Token::fingerprint($first), Token::EMAIL_VERIFY, $now + 120),
    );
    $check("e l'indirizzo resta non confermato", null, $columnOf($pdo, 'email_verified_at', $born));

    $check(
        'un valore mai emesso non conferma niente',
        null,
        $signup->confirm(Token::fingerprint(Token::newToken()), Token::EMAIL_VERIFY, $now + 120),
    );

    $check(
        'un collegamento presentato per un altro passo non vale',
        null,
        $signup->confirm(Token::fingerprint($second), 'password_reset', $now + 120),
    );
    $check("e non lo consuma", null, $columnOf($pdo, 'email_verified_at', $born));

    $check(
        'oltre la scadenza il collegamento non vale',
        null,
        $signup->confirm(Token::fingerprint($second), Token::EMAIL_VERIFY, $now + 60 + Token::EMAIL_VERIFY_SECONDS + 1),
    );

    $check(
        'dentro la scadenza conferma, e dice di chi era',
        $born,
        $signup->confirm(Token::fingerprint($second), Token::EMAIL_VERIFY, $now + 120),
    );
    $check("adesso l'indirizzo è confermato", true, $columnOf($pdo, 'email_verified_at', $born) !== null);
    $check('e il conto risulta confermato', ['id' => $born, 'verified' => true], $signup->lookup($address, $now));

    $check(
        'lo stesso collegamento non conferma una seconda volta',
        null,
        $signup->confirm(Token::fingerprint($second), Token::EMAIL_VERIFY, $now + 180),
    );

    // Da qui il conto è attivo e un modulo pubblico non lo tocca più.
    $third = Token::newToken();
    $check(
        'su un conto confermato il secondo invio non cambia niente',
        false,
        $signup->renew(
            $born,
            'derivazione-di-un-estraneo',
            $consent,
            ['print' => Token::fingerprint($third), 'type' => Token::EMAIL_VERIFY, 'expires' => $now + 86400],
            $now + 240,
        ),
    );
    $check('la password resta quella di chi possiede la casella', 'derivazione-nuova', $columnOf($pdo, 'password_hash', $born));
    $check('e nessun collegamento nuovo è nato', 1, $countFor($pdo, 'wf_tokens', $born));
    $check('nemmeno un consenso in più', 2, $countFor($pdo, 'wf_consents', $born));

    // La pulizia toglie i collegamenti scaduti e lascia quelli validi.
    $fourth = Token::newToken();
    $tokens->issue($born, Token::EMAIL_VERIFY, Token::fingerprint($fourth), $now + 300 + 86400);

    $check(
        'la pulizia toglie il collegamento già usato quando anche la sua scadenza è passata',
        1,
        $tokens->purge($now + 60 + Token::EMAIL_VERIFY_SECONDS),
    );
    $check('e lascia quello che vale ancora', 1, $countFor($pdo, 'wf_tokens', $born));
    $check('la revoca toglie i collegamenti mai usati', 1, $tokens->revoke($born, Token::EMAIL_VERIFY));
    $check('e non ne resta nessuno', 0, $countFor($pdo, 'wf_tokens', $born));

    // Un indirizzo già preso non fa nascere un secondo conto: lo impedisce il database.
    $refuses(
        'lo stesso indirizzo non fa nascere un secondo conto',
        PDOException::class,
        static fn () => $signup->create(
            ['email' => $address, 'name' => 'Un Omonimo', 'hash' => 'derivazione-di-prova'],
            $consent,
            ['print' => Token::fingerprint(Token::newToken()), 'type' => Token::EMAIL_VERIFY, 'expires' => $now + 86400],
            $now + 360,
        ),
    );

    $orphans = $pdo->prepare('SELECT COUNT(*) FROM wf_users WHERE email = ?');
    $orphans->execute([$address]);
    $check('e non lascia niente a metà', 1, (int) $orphans->fetchColumn());

    // L'esenzione dal secondo fattore, data dal server: rimette a nuovo il conto che c'è, crea quello che manca.
    echo "\nEsenzione dal secondo fattore\n";

    $consentsBefore = $countFor($pdo, 'wf_consents', $born);
    $waived = $signup->waive(
        ['email' => $address, 'name' => 'Persona Esente', 'hash' => 'derivazione-esente'],
        $now + 400,
    );

    $check('il conto che c\'è già si rimette a nuovo', [WaiverOutcome::Restored, $born], [$waived['outcome'], $waived['user']]);
    $check('con la password nuova', 'derivazione-esente', $columnOf($pdo, 'password_hash', $born));
    $check('l\'indirizzo confermato resta quello di prima', true, $columnOf($pdo, 'email_verified_at', $born) !== null);
    $check('e l\'esenzione scritta', true, $columnOf($pdo, 'second_factor_waived_at', $born) !== null);
    $check('i consensi dati iscrivendosi restano', $consentsBefore, $countFor($pdo, 'wf_consents', $born));
    $check('e lo spazio pure, senza un secondo', 1, count(Memberships::ownedBy($pdo, $born)));

    $fresh = 'esente-' . bin2hex(random_bytes(4)) . '@prova.invalid';
    $created = $signup->waive(['email' => $fresh, 'name' => 'Persona Nuova', 'hash' => 'derivazione-nuova'], $now + 400);
    $owners[] = (int) $created['user'];

    $check('un indirizzo mai visto fa nascere il conto', WaiverOutcome::Created, $created['outcome']);
    $check('con l\'indirizzo già confermato', true, $columnOf($pdo, 'email_verified_at', (int) $created['user']) !== null);
    $check('esente', true, $columnOf($pdo, 'second_factor_waived_at', (int) $created['user']) !== null);
    $check('padrone del proprio spazio', Permissions::OWNER, Memberships::lookup($pdo, (int) $created['user'], time())?->role);
    $check('con i parametri dello spazio', 1, $countInSpace($pdo, 'wf_settings', (int) $created['user']));
    $check('e senza un consenso che la persona non ha dato', 0, $countFor($pdo, 'wf_consents', (int) $created['user']));

    $waiverFactor = new SecondFactor($pdo);
    $waiverFactor->propose($born, 'segreto-di-prova');
    $check('accendere il secondo fattore riesce anche da esente', true, $waiverFactor->arm($born, 1, $now + 500, []));
    $check('e toglie l\'esenzione: spegnerlo riporta all\'obbligo', null, $columnOf($pdo, 'second_factor_waived_at', $born));

    $armed = $signup->waive(['email' => $address, 'name' => 'Altro Nome', 'hash' => 'derivazione-altra'], $now + 600);
    $check('un conto con il secondo fattore in vigore non si esenta', WaiverOutcome::Armed, $armed['outcome']);
    $check('e resta com\'era', ['derivazione-esente', 'Persona Esente', null], [
        $columnOf($pdo, 'password_hash', $born),
        $columnOf($pdo, 'name', $born),
        $columnOf($pdo, 'second_factor_waived_at', $born),
    ]);

    $waiveEvents = $pdo->prepare('SELECT outcome FROM wf_events WHERE user_id = ? AND event = ? ORDER BY id');
    $waiveEvents->execute([$born, Signup::WAIVE_EVENT]);
    $check('ogni tentativo lascia la sua voce, anche il rifiuto', ['success', 'denied'], $waiveEvents->fetchAll(PDO::FETCH_COLUMN));

    // Un passo saltato di un flusso a più fasi: il rifiuto viene dallo stato della riga, non dalla richiesta.
    echo "\nFlussi a più fasi: un passo saltato viene rifiutato\n";

    $reset = new PasswordReset($pdo, $tokens, $events);
    $waiting = $makeOwner($pdo, 'passi-' . bin2hex(random_bytes(4)))['user'];
    $owners[] = $waiting;

    $hashOf = static fn (int $owner): mixed => $columnOf($pdo, 'password_hash', $owner);
    $resetLink = Token::newToken();
    $resetPrint = Token::fingerprint($resetLink);

    $check(
        'senza avere chiesto niente, un collegamento mai emesso non reimposta la password',
        null,
        $reset->complete($resetPrint, Token::PASSWORD_RESET, 'derivazione-di-chi-salta', $now),
    );
    $check('e la password conservata non è cambiata', 'non-una-password', $hashOf($waiting));

    // Il collegamento c'è, ma il conto non è ancora confermato.
    $tokens->issue($waiting, Token::PASSWORD_RESET, $resetPrint, $now + Token::PASSWORD_RESET_SECONDS);

    $check(
        'un conto fermo al passo della conferma non reimposta la password nemmeno con il collegamento giusto',
        null,
        $reset->complete($resetPrint, Token::PASSWORD_RESET, 'derivazione-di-chi-salta', $now + 60),
    );
    $check('e la password conservata non è cambiata', 'non-una-password', $hashOf($waiting));

    // Confermato l'indirizzo, lo stesso collegamento vale.
    $confirm = $pdo->prepare('UPDATE wf_users SET email_verified_at = NOW() WHERE id = ?');
    $confirm->execute([$waiting]);

    $check(
        'fatto il passo che mancava, lo stesso collegamento reimposta',
        $waiting,
        $reset->complete($resetPrint, Token::PASSWORD_RESET, 'derivazione-nuova-di-zecca', $now + 120),
    );
    $check('e adesso la password conservata è quella nuova', 'derivazione-nuova-di-zecca', $hashOf($waiting));

    $check(
        'lo stesso collegamento non reimposta una seconda volta',
        null,
        $reset->complete($resetPrint, Token::PASSWORD_RESET, 'derivazione-di-un-estraneo', $now + 180),
    );
    $check('e la password resta quella scelta al primo passaggio', 'derivazione-nuova-di-zecca', $hashOf($waiting));

    // Il cambio di indirizzo: confermare senza aver chiesto non cambia niente.
    $changing = new EmailChange($pdo, $waiting, Permissions::OWNER, $tokens);

    $check('nessuna richiesta in attesa prima di chiedere', null, $changing->pending());
    $check('e confermare senza avere chiesto non cambia niente', null, $changing->confirm($now));

    $wanted = 'indirizzo-nuovo-' . bin2hex(random_bytes(4)) . '@prova.invalid';
    $before = $columnOf($pdo, 'email', $waiting);
    $confirmLink = Token::newToken();

    $changing->request($wanted, Token::fingerprint($confirmLink), $now);

    $check("adesso l'indirizzo chiesto risulta in attesa", $wanted, $changing->pending());

    $check(
        'il collegamento che conferma non vale per un altro passo',
        null,
        $tokens->claim(Token::fingerprint($confirmLink), Token::PASSWORD_RESET, $now + 60),
    );
    $check("l'indirizzo in vigore non è cambiato", $before, $columnOf($pdo, 'email', $waiting));

    $check(
        'il collegamento che conferma vale per il proprio passo',
        $waiting,
        $tokens->claim(Token::fingerprint($confirmLink), EmailChange::CONFIRM_TYPE, $now + 120),
    );
    $check("e la conferma mette in vigore l'indirizzo chiesto, restituendo il vecchio", $before, $changing->confirm($now));
    $check("adesso l'indirizzo in vigore è quello chiesto", $wanted, $columnOf($pdo, 'email', $waiting));
    $check('e non resta niente in attesa', null, $changing->pending());
    $check('confermare una seconda volta non cambia niente', null, $changing->confirm($now));

    // Riprendere il conto: due cambi, e il ritorno al primo toglie anche il secondo.
    $points = new ReclaimPoints($pdo);
    $links = [Token::newToken(), Token::newToken()];
    $moved = 'altro-indirizzo-' . bin2hex(random_bytes(4)) . '@prova.invalid';

    foreach ([$wanted, $moved] as $index => $address) {
        $state = $points->capture($waiting);
        $points->keep($state, Token::fingerprint($links[$index]), $now + $index);
        $pdo->prepare('UPDATE wf_users SET email = ? WHERE id = ?')->execute([$index === 0 ? $moved : 'ultimo-' . $moved, $waiting]);
    }

    $check('il punto dice di chi è senza spendersi', $waiting, $points->holderOf(Token::fingerprint($links[0]), $now + 60));
    $check("l'indirizzo appena lasciato resta del conto che può tornarci", $waiting, $points->keeperOf($wanted, $now + 60));
    $check('e una registrazione lo trova occupato', $waiting, $signup->lookup($wanted, $now + 60)['id'] ?? null);
    $check('passata la finestra il punto non vale più', null, $points->holderOf(Token::fingerprint($links[0]), $now + ReclaimPoints::WINDOW_SECONDS + 60));
    $check('riprendere il conto dal primo avviso dice di chi è', $waiting, $points->restore(Token::fingerprint($links[0]), 'derivazione-di-nessuno', $now + 120));
    $check("l'indirizzo torna quello di prima dei due cambi", $wanted, $columnOf($pdo, 'email', $waiting));
    $check('la password diventa una che nessuno conosce', 'derivazione-di-nessuno', $hashOf($waiting));
    $check('il collegamento del secondo cambio non vale più', null, $points->holderOf(Token::fingerprint($links[1]), $now + 120));
    $check('e il primo vale una volta sola', null, $points->restore(Token::fingerprint($links[0]), 'altra-derivazione', $now + 180));

    // Il secondo fattore: lo stesso codice non entra due volte.
    echo "\nSecondo fattore: il codice vale una volta sola\n";

    $factorKey = base64_encode(random_bytes(32));
    $myFactor = new SecondFactor($pdo);
    $secret = Totp::newSecret();
    $sealed = SecretBox::seal($secret, SecretBox::SECOND_FACTOR, $factorKey);

    $check('un conto nasce senza secondo fattore', ['secret' => null, 'armed' => false, 'lastStep' => null], $myFactor->stateOf($mine));
    $check('il conto di un altro ha il suo stato, non il mio', ['secret' => null, 'armed' => false, 'lastStep' => null], $myFactor->stateOf($theirs));
    $check('un conto che non esiste non ha stato', null, $myFactor->stateOf(0));

    $check('il segreto proposto si registra', true, $myFactor->propose($mine, $sealed));
    $check('e non è ancora in vigore: solo il confermato si chiede all\'accesso', ['armed' => false, 'lastStep' => null], [
        'armed' => (bool) $myFactor->stateOf($mine)['armed'],
        'lastStep' => $myFactor->stateOf($mine)['lastStep'],
    ]);

    // Nella colonna ci sono byte cifrati, non il segreto.
    $stored = (string) $myFactor->stateOf($mine)['secret'];
    $check('la colonna non contiene il segreto in chiaro', false, str_contains($stored, $secret));
    $check('con la chiave della configurazione il segreto si rilegge', $secret, SecretBox::open($stored, SecretBox::SECOND_FACTOR, $factorKey));

    // Un momento fisso, perché la prova non dipenda da quando gira.
    $moment = 1893456000;
    $armingStep = (int) Totp::match($secret, (string) Totp::codeAt($secret, Totp::stepAt($moment)), $moment, null);

    $check('il codice del telefono mette in vigore il secondo fattore', true, $myFactor->arm($mine, $armingStep, $moment, array_map(
        static fn (string $code): string => RecoveryCodes::fingerprint((string) RecoveryCodes::presented($code)),
        $issued = RecoveryCodes::newBatch(),
    )));
    $check('adesso è in vigore, e l\'intervallo che lo ha confermato risulta già speso', ['armed' => true, 'lastStep' => $armingStep], [
        'armed' => (bool) $myFactor->stateOf($mine)['armed'],
        'lastStep' => $myFactor->stateOf($mine)['lastStep'],
    ]);
    $check('e nascono dieci codici di rientro', RecoveryCodes::BATCH_SIZE, $myFactor->remaining($mine));

    // Il codice entra la prima volta e non la seconda.
    $laterMoment = $moment + Totp::PERIOD_SECONDS;
    $appCode = (string) Totp::codeAt($secret, Totp::stepAt($laterMoment));

    $firstStep = Totp::match($secret, $appCode, $laterMoment, $myFactor->stateOf($mine)['lastStep']);
    $check('il codice generato dall\'applicazione di autenticazione è accettato', true, $firstStep !== null);
    $check('e la scrittura che lo consuma riesce', true, $myFactor->spendStep($mine, (int) $firstStep));

    $secondStep = Totp::match($secret, $appCode, $laterMoment, $myFactor->stateOf($mine)['lastStep']);
    $check('lo stesso codice riusato subito dopo è rifiutato', null, $secondStep);

    // Anche la sola scrittura rifiuta l'intervallo già speso, per due invii arrivati insieme.
    $check('la scrittura rifiuta l\'intervallo già speso anche senza il confronto', false, $myFactor->spendStep($mine, (int) $firstStep));

    // Un intervallo precedente non riporta indietro il contatore.
    $check('un intervallo precedente non riporta indietro il contatore', [false, (int) $firstStep], [
        $myFactor->spendStep($mine, (int) $firstStep - 1),
        $myFactor->stateOf($mine)['lastStep'],
    ]);

    $check('il codice dell\'intervallo successivo entra: il riuso si ferma, il fattore no', true, (static function () use ($secret, $laterMoment, $myFactor, $mine): bool {
        $next = $laterMoment + Totp::PERIOD_SECONDS;
        $step = Totp::match($secret, (string) Totp::codeAt($secret, Totp::stepAt($next)), $next, $myFactor->stateOf($mine)['lastStep']);

        return $step !== null && $myFactor->spendStep($mine, $step);
    })());

    echo "\nSecondo fattore: i codici di rientro\n";

    $mineCode = RecoveryCodes::fingerprint((string) RecoveryCodes::presented($issued[0]));

    $check('un codice di rientro si consuma una volta sola', [true, false], [
        $myFactor->spendRecovery($mine, $mineCode, $moment),
        $myFactor->spendRecovery($mine, $mineCode, $moment),
    ]);
    $check('e il conteggio di quelli rimasti lo dice', RecoveryCodes::BATCH_SIZE - 1, $myFactor->remaining($mine));
    $check('un codice mai emesso non apre niente', false, $myFactor->spendRecovery($mine, RecoveryCodes::fingerprint(RecoveryCodes::newCode()), $moment));
    $check('il codice di un altro non apre il mio conto', false, $myFactor->spendRecovery($theirs, RecoveryCodes::fingerprint((string) RecoveryCodes::presented($issued[1])), $moment));
    $check('e restare senza codici non ne lascia in giro di altri', 0, $myFactor->remaining($theirs));

    echo "\nSecondo fattore: quello in vigore non si sostituisce, si toglie\n";

    $check('un segreto nuovo non prende il posto di quello in vigore', false, $myFactor->propose($mine, SecretBox::seal(Totp::newSecret(), SecretBox::SECOND_FACTOR, $factorKey)));
    $check('e quello in vigore è rimasto quello di prima', $secret, SecretBox::open((string) $myFactor->stateOf($mine)['secret'], SecretBox::SECOND_FACTOR, $factorKey));
    $check('mettere in vigore due volte non riesce', false, $myFactor->arm($mine, $armingStep + 100, $moment, []));
    $check('e non ha toccato i codici di rientro', RecoveryCodes::BATCH_SIZE - 1, $myFactor->remaining($mine));

    $check('togliere il secondo fattore riesce una volta sola', [true, false], [$myFactor->disarm($mine), $myFactor->disarm($mine)]);
    $check('il segreto e i codici se ne vanno insieme', [null, false, null, 0], [
        $myFactor->stateOf($mine)['secret'],
        (bool) $myFactor->stateOf($mine)['armed'],
        $myFactor->stateOf($mine)['lastStep'],
        $myFactor->remaining($mine),
    ]);
    $check('un codice del gruppo tolto non apre più niente', false, $myFactor->spendRecovery($mine, RecoveryCodes::fingerprint((string) RecoveryCodes::presented($issued[2])), $moment));

    $check('senza un segreto proposto non si mette in vigore niente', [false, 0], [
        $myFactor->arm($theirs, 1, $moment, array_map(
            static fn (string $code): string => RecoveryCodes::fingerprint((string) RecoveryCodes::presented($code)),
            RecoveryCodes::newBatch(),
        )),
        $myFactor->remaining($theirs),
    ]);

    $check('e senza secondo fattore in vigore nessun intervallo si consuma', false, $myFactor->spendStep($mine, 999999999));

    // Cifratura dei campi e sostituzione della chiave: byte intatti nella colonna binaria, testa confrontabile in SQL e
    // riscrittura dei soli valori della chiave vecchia. I valori della sandbox, illeggibili per le chiavi di prova, si
    // contano una volta e si sommano.
    echo "\nCifratura dei campi e sostituzione della chiave\n";

    $keyInForce = base64_encode(random_bytes(32));
    $keyRetired = base64_encode(random_bytes(32));
    $keyLost = base64_encode(random_bytes(32));

    $inForce = new Encryption($keyInForce);
    $retired = new Encryption($keyRetired);
    $lost = new Encryption($keyLost);
    $duringChange = new Encryption($keyInForce, [$keyRetired]);

    $foreign = Rotation::rewrite($pdo, $inForce);
    $foreignNotes = (int) $pdo->query('SELECT COUNT(*) FROM wf_recurring_all WHERE notes IS NOT NULL')->fetchColumn();

    $check('una chiave che non apre i valori della sandbox non ne riscrive nessuno', 0, $foreign['rewritten']);
    $check(
        'e i valori della sandbox stanno in un lotto solo insieme ai tre della prova',
        true,
        $foreign['unreadable'] + 3 <= Rotation::BATCH,
    );

    $written = "Il contratto scade a giugno.\nDisdetta tre mesi prima.";
    $noteId = $myMovements->create(
        ['name' => 'Con una nota', 'amountCents' => 1500, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId, 'chargeDay' => null, 'chargeMonth' => null, 'startsOn' => null, 'endsOn' => null, 'sealedNotes' => $inForce->protect($written, Encryption::NOTES)],
    );

    $storedNote = static fn (int $id): string => (string) $myMovements->find($id)['notes'];

    $check('la colonna non contiene la nota in chiaro', false, str_contains($storedNote($noteId), 'giugno'));
    $check('e con la chiave la nota si rilegge identica', $written, $inForce->reveal($storedNote($noteId), Encryption::NOTES));

    // Il passaggio nella colonna binaria non cambia nemmeno un byte.
    $check(
        'i byte cifrati escono dalla colonna come ci sono entrati',
        Encryption::HEAD_LENGTH,
        strlen($inForce->head()),
    );
    $check(
        'e portano in testa la chiave che li ha prodotti',
        true,
        substr($storedNote($noteId), 0, Encryption::HEAD_LENGTH) === $inForce->head(),
    );

    $staleIds = [];

    // Non si usa $name, che porta il nome del database per tutto il file.
    foreach (['Nota vecchia uno', 'Nota vecchia due', 'Nota vecchia tre'] as $index => $label) {
        $staleIds[] = $myMovements->create(
            ['name' => $label, 'amountCents' => 1000 + $index, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId, 'chargeDay' => null, 'chargeMonth' => null, 'startsOn' => null, 'endsOn' => null, 'sealedNotes' => $retired->protect($label, Encryption::NOTES)],
        );
    }

    $lostId = $myMovements->create(
        ['name' => 'Nota perduta', 'amountCents' => 900, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId, 'chargeDay' => null, 'chargeMonth' => null, 'startsOn' => null, 'endsOn' => null, 'sealedNotes' => $lost->protect('Testo che nessuna chiave apre', Encryption::NOTES)],
    );
    $lostBefore = $storedNote($lostId);

    $secondSecret = Totp::newSecret();
    $myFactor->propose($mine, $retired->protect($secondSecret, Encryption::SECOND_FACTOR));

    // Il lotto è un tetto: le note della sandbox, più vecchie, lo occupano come illeggibili.
    $check(
        'un lotto riscrive fino al numero chiesto e non oltre',
        ['rewritten' => 2, 'unreadable' => $foreignNotes],
        Rotation::rewrite($pdo, $duringChange, $foreignNotes + 2),
    );

    $check(
        'i valori riscritti portano la chiave in vigore, quelli non ancora toccati no',
        [true, true, false],
        [
            substr($storedNote($staleIds[0]), 0, Encryption::HEAD_LENGTH) === $duringChange->head(),
            substr($storedNote($staleIds[1]), 0, Encryption::HEAD_LENGTH) === $duringChange->head(),
            substr($storedNote($staleIds[2]), 0, Encryption::HEAD_LENGTH) === $duringChange->head(),
        ],
    );

    $check(
        'e quello che era già a posto non è stato riscritto due volte',
        true,
        substr($storedNote($noteId), 0, Encryption::HEAD_LENGTH) === $duringChange->head(),
    );

    // L'ultimo giro: il valore che nessuna chiave apre si conta a parte.
    $check(
        'il giro successivo finisce il lavoro e conta a parte quello che non si apre',
        ['rewritten' => 2, 'unreadable' => $foreign['unreadable'] + 1],
        Rotation::rewrite($pdo, $duringChange),
    );

    $check('il contenuto di una nota riscritta non è cambiato', 'Nota vecchia tre',
        $duringChange->reveal($storedNote($staleIds[2]), Encryption::NOTES));

    $check('il segreto del secondo fattore è passato alla chiave in vigore', [true, $secondSecret], [
        substr((string) $myFactor->stateOf($mine)['secret'], 0, Encryption::HEAD_LENGTH) === $duringChange->head(),
        $duringChange->reveal((string) $myFactor->stateOf($mine)['secret'], Encryption::SECOND_FACTOR),
    ]);

    $check('il valore che nessuna chiave apre è rimasto intatto', true, $storedNote($lostId) === $lostBefore);

    $check(
        'a lavoro finito non resta niente da riscrivere, e chi non si apre si conta ancora',
        ['rewritten' => 0, 'unreadable' => $foreign['unreadable'] + 1],
        Rotation::rewrite($pdo, $duringChange),
    );

    // Tolta anche la chiave ritirata, tutto il riscritto resta leggibile.
    $check(
        'con la sola chiave in vigore le note riscritte si leggono ancora',
        ['Nota vecchia uno', $written],
        [
            $inForce->reveal($storedNote($staleIds[0]), Encryption::NOTES),
            $inForce->reveal($storedNote($noteId), Encryption::NOTES),
        ],
    );

    // L'identificativo con cui una riga si nomina fuori dal database.
    echo "Identificativo esterno\n";

    $myGoals = new Goals($pdo, $mineAs(Permissions::OWNER));
    $theirGoals = new Goals($pdo, $theirsAs(Permissions::OWNER));
    $myScenarios = new Scenarios($pdo, $mineAs(Permissions::OWNER));
    $theirScenarios = new Scenarios($pdo, $theirsAs(Permissions::OWNER));
    $myLoans = new Loans($pdo, $mineAs(Permissions::OWNER));
    $theirLoans = new Loans($pdo, $theirsAs(Permissions::OWNER));

    /** Le cinque entità che l'utente nomina dal browser, con due righe in sequenza e una di un altro proprietario. */
    $sequences = [
        'il conto' => [
            $myAccounts->find($myAccounts->create(['name' => 'Sequenza uno', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 2])),
            $myAccounts->find($myAccounts->create(['name' => 'Sequenza due', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 3])),
            $theirAccounts->find($theirAccounts->create(['name' => 'Sequenza altrui', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 2])),
            $myAccounts,
        ],
        'il movimento' => [
            $myMovements->find($myMovements->create(['name' => 'Sequenza uno', 'amountCents' => 100, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId])),
            $myMovements->find($myMovements->create(['name' => 'Sequenza due', 'amountCents' => 100, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId])),
            $theirMovements->find($theirMovements->create(['name' => 'Sequenza altrui', 'amountCents' => 100, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $theirAccountId])),
            $myMovements,
        ],
        "l'obiettivo" => [
            $myGoals->find($myGoals->create('Sequenza uno', 100, null, null)),
            $myGoals->find($myGoals->create('Sequenza due', 100, null, null)),
            $theirGoals->find($theirGoals->create('Sequenza altrui', 100, null, null)),
            $myGoals,
        ],
        'lo scenario' => [
            $myScenarios->find($myScenarios->create('Sequenza uno', [])),
            $myScenarios->find($myScenarios->create('Sequenza due', [])),
            $theirScenarios->find($theirScenarios->create('Sequenza altrui', [])),
            $myScenarios,
        ],
        'il finanziamento' => [
            $myLoans->find($myLoans->create(['name' => 'Sequenza uno', 'principalCents' => 100000, 'rateBp' => 300, 'termMonths' => 60, 'feesCents' => 0, 'startsOn' => $today])),
            $myLoans->find($myLoans->create(['name' => 'Sequenza due', 'principalCents' => 100000, 'rateBp' => 300, 'termMonths' => 60, 'feesCents' => 0, 'startsOn' => $today])),
            $theirLoans->find($theirLoans->create(['name' => 'Sequenza altrui', 'principalCents' => 100000, 'rateBp' => 300, 'termMonths' => 60, 'feesCents' => 0, 'startsOn' => $today])),
            $myLoans,
        ],
    ];

    foreach ($sequences as $what => [$first, $second, $foreign, $store]) {
        $one = (string) $first['public_id'];
        $two = (string) $second['public_id'];

        $check($what . ' nasce con un identificativo esterno ben formato', [true, true],
            [PublicId::valid($one), PublicId::valid($two)]);

        // Due righe create una dopo l'altra non hanno identificativi contigui.
        $check($what . ' non ha due identificativi contigui', [false, false],
            [PublicId::after($one) === $two, PublicId::after($two) === $one]);

        $check($what . " non si raggiunge sommando uno all'identificativo osservato", null,
            $store->findByPublicId((string) PublicId::after($one)));

        $check($what . ' si raggiunge dal proprio identificativo', (int) $first['id'],
            (int) $store->findByPublicId($one)['id']);

        // Anche con l'identificativo esterno la riga altrui resta come assente.
        $check($what . ' di un altro non si legge nemmeno per identificativo esterno', null,
            $store->findByPublicId((string) $foreign['public_id']));

        $check($what . ' non si legge da un identificativo malformato', null,
            $store->findByPublicId(strtolower($one)));
    }

    // Scritture incrociate su obiettivi, scenari e finanziamenti: riga assente per l'altro proprietario, rifiuto del permesso
    // per chi guarda, riga intatta in tutti e due i casi.
    echo "Scritture incrociate su obiettivi, scenari e finanziamenti\n";

    $foreignGoal = $sequences["l'obiettivo"][2];
    $foreignScenario = $sequences['lo scenario'][2];
    $foreignLoan = $sequences['il finanziamento'][2];
    $ownGoal = $sequences["l'obiettivo"][0];
    $ownScenario = $sequences['lo scenario'][0];
    $ownLoan = $sequences['il finanziamento'][0];

    $guestGoals = new Goals($pdo, $mineAs(Permissions::GUEST));
    $guestScenarios = new Scenarios($pdo, $mineAs(Permissions::GUEST));
    $guestLoans = new Loans($pdo, $mineAs(Permissions::GUEST));

    $crossedRows = static fn (): array => [
        $stateOf($pdo, 'wf_goals', (int) $foreignGoal['id']),
        $stateOf($pdo, 'wf_scenarios', (int) $foreignScenario['id']),
        $stateOf($pdo, 'wf_loans', (int) $foreignLoan['id']),
        $stateOf($pdo, 'wf_goals', (int) $ownGoal['id']),
        $stateOf($pdo, 'wf_scenarios', (int) $ownScenario['id']),
        $stateOf($pdo, 'wf_loans', (int) $ownLoan['id']),
    ];
    $untouched = $crossedRows();

    $refuses("modificare l'obiettivo altrui viene rifiutato", NotFoundError::class,
        static fn () => $myGoals->update((int) $foreignGoal['id'], (int) $foreignGoal['version'], ['name' => 'Rubato', 'amountCents' => 1, 'dueOn' => null, 'accountId' => null]));
    $refuses("chiudere l'obiettivo altrui viene rifiutato", NotFoundError::class,
        static fn () => $myGoals->setStatus((int) $foreignGoal['id'], (int) $foreignGoal['version'], Goals::REACHED));
    $refuses("cancellare l'obiettivo altrui viene rifiutato", NotFoundError::class,
        static fn () => $myGoals->delete((int) $foreignGoal['id'], (int) $foreignGoal['version'], $today . ' 00:00:00'));
    $refuses('modificare lo scenario altrui viene rifiutato', NotFoundError::class,
        static fn () => $myScenarios->update((int) $foreignScenario['id'], (int) $foreignScenario['version'], 'Rubato', []));
    $refuses('cancellare lo scenario altrui viene rifiutato', NotFoundError::class,
        static fn () => $myScenarios->delete((int) $foreignScenario['id'], (int) $foreignScenario['version'], $today . ' 00:00:00'));
    $refuses('modificare il finanziamento altrui viene rifiutato', NotFoundError::class,
        static fn () => $myLoans->update((int) $foreignLoan['id'], (int) $foreignLoan['version'], ['name' => 'Rubato', 'principalCents' => 1, 'rateBp' => 0, 'termMonths' => 1, 'feesCents' => 0, 'startsOn' => null]));
    $refuses('cancellare il finanziamento altrui viene rifiutato', NotFoundError::class,
        static fn () => $myLoans->delete((int) $foreignLoan['id'], (int) $foreignLoan['version'], $today . ' 00:00:00'));

    $refuses("l'ospite non crea un obiettivo", PermissionError::class,
        static fn () => $guestGoals->create('Obiettivo dell ospite', 100, null, null));
    $refuses("l'ospite non modifica un obiettivo del suo spazio", PermissionError::class,
        static fn () => $guestGoals->update((int) $ownGoal['id'], (int) $ownGoal['version'], ['name' => 'Rubato', 'amountCents' => 1, 'dueOn' => null, 'accountId' => null]));
    $refuses("l'ospite non chiude un obiettivo", PermissionError::class,
        static fn () => $guestGoals->setStatus((int) $ownGoal['id'], (int) $ownGoal['version'], Goals::REACHED));
    $refuses("l'ospite non cancella un obiettivo", PermissionError::class,
        static fn () => $guestGoals->delete((int) $ownGoal['id'], (int) $ownGoal['version'], $today . ' 00:00:00'));
    $refuses("l'ospite non crea uno scenario", PermissionError::class,
        static fn () => $guestScenarios->create('Scenario dell ospite', []));
    $refuses("l'ospite non modifica uno scenario", PermissionError::class,
        static fn () => $guestScenarios->update((int) $ownScenario['id'], (int) $ownScenario['version'], 'Rubato', []));
    $refuses("l'ospite non cancella uno scenario", PermissionError::class,
        static fn () => $guestScenarios->delete((int) $ownScenario['id'], (int) $ownScenario['version'], $today . ' 00:00:00'));
    $refuses("l'ospite non crea un finanziamento", PermissionError::class,
        static fn () => $guestLoans->create(['name' => 'Finanziamento dell ospite', 'principalCents' => 100000, 'rateBp' => 300, 'termMonths' => 60, 'feesCents' => 0, 'startsOn' => null]));
    $refuses("l'ospite non modifica un finanziamento", PermissionError::class,
        static fn () => $guestLoans->update((int) $ownLoan['id'], (int) $ownLoan['version'], ['name' => 'Rubato', 'principalCents' => 1, 'rateBp' => 0, 'termMonths' => 1, 'feesCents' => 0, 'startsOn' => null]));
    $refuses("l'ospite non cancella un finanziamento", PermissionError::class,
        static fn () => $guestLoans->delete((int) $ownLoan['id'], (int) $ownLoan['version'], $today . ' 00:00:00'));

    $check('le righe altrui e quelle dello spazio sono rimaste identiche', $untouched, $crossedRows());
    $check("l'ospite legge gli obiettivi, gli scenari e i finanziamenti che non tocca", [2, 2, 2], [
        count($guestGoals->page(null, null)['rows']),
        count($guestScenarios->page(null, null)['rows']),
        count($guestLoans->page(null, null)['rows']),
    ]);

    // Nessuna riga senza identificativo esterno e nessun doppione.
    foreach (['wf_accounts', 'wf_recurring', 'wf_goals', 'wf_scenarios', 'wf_loans'] as $table) {
        $counted = $pdo->query(
            'SELECT COUNT(*) AS rows_total, COUNT(DISTINCT public_id) AS ids_total FROM ' . $table
        )->fetch();

        $check('in ' . $table . " ogni riga ha un identificativo esterno suo", true,
            (int) $counted['rows_total'] === (int) $counted['ids_total']);
    }

    // La coda dei messaggi, con un sistema di posta finto: tetto, cinque tentativi e sospensione, ritorno in lavorazione.

    $queue = new MailQueue($pdo, new \Wf\Security\Encryption(base64_encode(random_bytes(32))));
    $silent = new Logger(sys_get_temp_dir(), 'prova', 'bbbbcccc', 'origine');
    $refusing = new RecordedTransport('mailbox unavailable');
    $postman = new Mailer('mittente@prova.invalid', $silent, null, $refusing);

    $mark = 'coda-' . bin2hex(random_bytes(4));
    $to = $mark . '@prova.invalid';
    $moment = 1700000000;
    $waitingBefore = $queue->waiting();

    $check('un messaggio entra in coda', Queue::ACCEPTED,
        $queue->queue(['to' => $to, 'subject' => 'Conferma', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment));
    $check('e la coda lo conta', $waitingBefore + 1, $queue->waiting());

    $check('un destinatario che non è un indirizzo non entra', Queue::UNUSABLE,
        $queue->queue(['to' => $mark . " @prova.invalid\nBcc: altro@prova.invalid", 'subject' => 'Conferma', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment));

    $due = $queue->due($moment, Queue::BATCH);
    $queued = array_values(array_filter($due, static fn (array $row): bool => $row['recipient'] === $to));

    $check('il messaggio è fra quelli da consegnare adesso', 1, count($queued));
    $check("e porta l'identificatore della richiesta che lo ha scritto", 'abcd1234', $queued[0]['correlation']);

    // La lingua viaggia con la riga e non si risolve alla consegna.
    $check('e la lingua in cui è scritto', Language::DEFAULT, $queued[0]['language']);

    $other = 'altra-' . bin2hex(random_bytes(4)) . '@prova.invalid';
    $queue->queue(['to' => $other, 'subject' => 'Conferma', 'body' => 'Hallo', 'language' => 'de'], 'abcd1234', $moment);
    $foreign = array_values(array_filter(
        $queue->due($moment, Queue::BATCH),
        static fn (array $row): bool => $row['recipient'] === $other,
    ));

    $check('un destinatario di un altra lingua se la porta dietro', 'de', $foreign[0]['language']);
    $queue->delivered($foreign[0]['id']);

    // Senza profilo la lingua è quella di partenza.
    $people = new Users($pdo);

    $check('una persona legge nella lingua di partenza', Language::DEFAULT, $people->languageOf($mine));
    $check('e anche una che non esiste', Language::DEFAULT, $people->languageOf(0));

    $id = $queued[0]['id'];
    $attempts = $queued[0]['attempts'];
    $states = [];

    // Cinque giri, ciascuno all'istante in cui la riga torna consegnabile.
    for ($round = 1; $round <= Queue::MAX_ATTEMPTS; $round++) {
        $ready = $queue->due($moment, Queue::BATCH);
        $found = array_values(array_filter($ready, static fn (array $row): bool => $row['id'] === $id));

        $check('al giro ' . $round . ' il messaggio è consegnabile', 1, count($found));

        $cause = $postman->send($found[0]['recipient'], $found[0]['subject'], $found[0]['body']);
        $states[] = $queue->settle($id, $found[0]['attempts'], $cause, $moment);
        $attempts = $found[0]['attempts'] + 1;
        $moment = Queue::retryAt($attempts, $moment, Queue::JITTER_SECONDS);
    }

    $check('i primi quattro fallimenti lasciano il messaggio in attesa',
        [Queue::PENDING, Queue::PENDING, Queue::PENDING, Queue::PENDING], array_slice($states, 0, 4));
    $check('il quinto lo sospende', Queue::SUSPENDED, $states[4]);
    $check('il doppio non ha consegnato niente', 0, $refusing->count());

    $held = array_values(array_filter(
        $queue->suspended(Queue::CAPACITY),
        static fn (array $row): bool => $row['id'] === $id,
    ));

    $check('il messaggio sospeso si consulta', 1, count($held));
    $check('con la causa che lo ha fermato', 'mailbox unavailable', $held[0]['cause']);
    $check('e con i tentativi spesi', Queue::MAX_ATTEMPTS, $held[0]['attempts']);
    $check('un messaggio sospeso non torna più fra quelli da consegnare', 0, count(array_filter(
        $queue->due($moment + Queue::AGE_LIMIT_SECONDS, Queue::CAPACITY),
        static fn (array $row): bool => $row['id'] === $id,
    )));

    $check('il ritorno in lavorazione lo rimette in coda', true, $queue->reprocess($id, $moment));
    $check('e ripetuto non fa niente, perché non è più sospeso', false, $queue->reprocess($id, $moment));

    $again = array_values(array_filter(
        $queue->due($moment, Queue::BATCH),
        static fn (array $row): bool => $row['id'] === $id,
    ));

    $check('il messaggio rimesso in coda è di nuovo consegnabile', 1, count($again));
    $check('e riparte da zero tentativi', 0, $again[0]['attempts']);

    // La posta torna a funzionare: il messaggio parte e la riga sparisce.
    $refusing->fails(null);
    $delivered = $postman->send($again[0]['recipient'], $again[0]['subject'], $again[0]['body']);

    $check('la consegna riuscita non ha una causa', null, $delivered);
    $check('e il messaggio esce dalla coda', null, $queue->settle($id, $again[0]['attempts'], $delivered, $moment));
    $check('la coda torna come era prima', $waitingBefore, $queue->waiting());

    // L'età del messaggio più vecchio misura il silenzio dell'innesco.
    $queue->queue(['to' => $to, 'subject' => 'Conferma', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment);
    $check('la coda non è in ritardo appena scritta', false,
        Queue::stalled($queue->oldestWait($moment)));
    $check('ma lo è quando il più vecchio ha passato il limite', true,
        Queue::stalled($queue->oldestWait($moment + Queue::AGE_LIMIT_SECONDS + 1)));

    // Il tetto: con il consumatore fermo la coda smette di accettare. Il riempimento sta in una transazione annullata alla fine.
    $pdo->beginTransaction();

    $room = Queue::CAPACITY - $queue->waiting() - 1;
    $filler = $pdo->prepare(
        'INSERT INTO wf_mail_queue (recipient, subject, body, correlation, queued_at, next_attempt_at)'
        . ' VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stamp = gmdate('Y-m-d H:i:s', $moment);

    for ($written = 0; $written < $room; $written++) {
        $filler->execute([$to, 'Riempimento', 'Ciao', 'abcd1234', $stamp, $stamp]);
    }

    $check('la coda arriva a un passo dal tetto', Queue::CAPACITY - 1, $queue->waiting());
    $check("l'ultimo posto si concede", Queue::ACCEPTED,
        $queue->queue(['to' => $to, 'subject' => 'Conferma', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment));
    $check('e da lì in avanti la coda rifiuta', Queue::FULL,
        $queue->queue(['to' => $to, 'subject' => 'Conferma', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment));
    $check('senza avere scritto la riga rifiutata', Queue::CAPACITY, $queue->waiting());

    $pdo->rollBack();

    // La conservazione dei sospesi.
    $old = gmdate('Y-m-d H:i:s', $moment - Queue::RETENTION_SECONDS - 1);
    $aged = $pdo->prepare(
        'INSERT INTO wf_mail_queue (recipient, subject, body, state, attempts, cause, correlation, queued_at, next_attempt_at)'
        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $aged->execute([$to, 'Vecchio', 'Ciao', Queue::SUSPENDED, Queue::MAX_ATTEMPTS, 'mailbox unavailable', 'abcd1234', $old, $old]);

    $check('un sospeso oltre la conservazione si conta', 1,
        $queue->expiring($moment - Queue::RETENTION_SECONDS));
    $check('e contarlo non lo toglie', 1, $queue->expiring($moment - Queue::RETENTION_SECONDS));
    $check('cancellarlo lo toglie', 1, $queue->purge($moment - Queue::RETENTION_SECONDS));
    $check('e la seconda cancellazione non trova più niente', 0,
        $queue->purge($moment - Queue::RETENTION_SECONDS));

    // La cassetta in uscita: il messaggio si scrive nella transazione del fatto e se ne va con lui.
    echo "La cassetta in uscita\n";

    // Si toglie il riempimento che ha portato la coda al tetto.
    $emptyFiller = $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient = ?');
    $emptyFiller->execute([$to]);

    $outbox = 'cassetta-' . bin2hex(random_bytes(4)) . '@prova.invalid';
    $before = $queue->waiting();

    $pdo->beginTransaction();
    $check('dentro una transazione il messaggio entra', Queue::ACCEPTED,
        $queue->queue(['to' => $outbox, 'subject' => 'Fatto', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment));
    $check('e la coda lo vede da dentro', $before + 1, $queue->waiting());
    $check('ma nessuno lo consegna mentre la transazione è aperta', [], $queue->due($moment, Queue::BATCH));
    $pdo->rollBack();

    $check('la transazione fallita non lascia nessun messaggio', $before, $queue->waiting());
    $check('e la coda non ne consegna nessuno di quel destinatario', 0, count(array_filter(
        $queue->due($moment, Queue::BATCH),
        static fn (array $row): bool => $row['recipient'] === $outbox,
    )));

    // Un blocco annidato che rinuncia disfa il suo lavoro e lascia proseguire chi lo contiene.
    $pdo->beginTransaction();
    $queue->queue(['to' => $outbox, 'subject' => 'Esterno', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment);
    $pdo->beginTransaction();
    $queue->queue(['to' => $outbox, 'subject' => 'Interno', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment);
    $pdo->rollBack();

    $check('la rinuncia del blocco interno toglie solo il suo', $before + 1, $queue->waiting());

    $pdo->commit();

    $check('e la conferma di quello esterno lascia il proprio', $before + 1, $queue->waiting());
    $check('la profondità torna a zero', 0, $pdo->transactionDepth());
    $check('e la coda torna a consegnare', 1, count(array_filter(
        $queue->due($moment, Queue::BATCH),
        static fn (array $row): bool => $row['recipient'] === $outbox,
    )));

    // Il verso opposto: chi contiene rinuncia, e il blocco interno se ne va con lui.
    $pdo->beginTransaction();
    $pdo->beginTransaction();
    $queue->queue(['to' => $outbox, 'subject' => 'Interno confermato', 'body' => 'Ciao', 'language' => Language::DEFAULT], 'abcd1234', $moment);
    $pdo->commit();
    $pdo->rollBack();

    $check('la rinuncia di chi contiene porta via anche il confermato dentro',
        $before + 1, $queue->waiting());

    $sweepOutbox = $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient = ?');
    $sweepOutbox->execute([$outbox]);

    $check('la cassetta torna come era prima', $before, $queue->waiting());

    // La riconciliazione: si introduce un disaccordo, lo si conta e si verifica che nessuno lo abbia corretto.
    echo "Riconciliazione degli accordi interni\n";

    $divergences = new Divergences($pdo);
    $quiet = $divergences->foreignAccounts();

    $graft = $pdo->prepare('UPDATE wf_recurring SET account_id = :account WHERE id = :id AND workspace_id = :owner');
    $crossing = ['account' => $theirAccountId, 'id' => $myMovementId, 'owner' => $mySpace];

    $refuses('il motore rifiuta un movimento attaccato al conto di un altro spazio', PDOException::class,
        static fn () => $graft->execute($crossing));

    $lend = $pdo->prepare('UPDATE wf_recurring SET loan_id = ? WHERE id = ? AND workspace_id = ?');
    $refuses('e una rata legata al finanziamento di un altro spazio', PDOException::class,
        static fn () => $lend->execute([(int) $foreignLoan['id'], $myMovementId, $mySpace]));

    $feed = $pdo->prepare('UPDATE wf_goals SET account_id = ? WHERE id = ? AND workspace_id = ?');
    $refuses('e un obiettivo che si alimenta dal conto di un altro spazio', PDOException::class,
        static fn () => $feed->execute([$theirAccountId, (int) $ownGoal['id'], $mySpace]));

    // Il disaccordo può nascere solo da una correzione a mano con i vincoli spenti.
    $pdo->exec('SET SESSION foreign_key_checks = 0');
    $graft->execute($crossing);
    $pdo->exec('SET SESSION foreign_key_checks = 1');

    $grafted = $divergences->foreignAccounts();

    $check('un movimento attaccato al conto di un altro si conta',
        $quiet['divergences'] + 1, $grafted['divergences']);
    $check('e il conteggio dice che riguarda almeno un proprietario',
        true, $grafted['owners'] >= 1);
    $check('contarlo una seconda volta dà lo stesso numero',
        $grafted, $divergences->foreignAccounts());

    $attached = $pdo->prepare('SELECT account_id FROM wf_recurring WHERE id = :id AND workspace_id = :owner');
    $attached->execute(['id' => $myMovementId, 'owner' => $mySpace]);

    $check('e il movimento è rimasto attaccato dov era, cioè nessuno lo ha corretto',
        $theirAccountId, (int) $attached->fetchColumn());

    $graft->execute(['account' => $myAccountId, 'id' => $myMovementId, 'owner' => $mySpace]);

    $check('rimesso a posto, il disaccordo sparisce dal conteggio',
        $quiet['divergences'], $divergences->foreignAccounts()['divergences']);

    // Il secondo accordo: importo corrente e ultima riga dello storico.
    $agreed = $divergences->amountHistory();
    $reading = $pdo->prepare('SELECT amount_cents FROM wf_recurring WHERE id = :id AND workspace_id = :owner');
    $amountOf = static function () use ($reading, $myMovementId, $mySpace): int {
        $reading->execute(['id' => $myMovementId, 'owner' => $mySpace]);

        return (int) $reading->fetchColumn();
    };
    $written = $amountOf();

    $shift = $pdo->prepare(
        'UPDATE wf_recurring SET amount_cents = amount_cents + 1 WHERE id = :id AND workspace_id = :owner'
    );
    $shift->execute(['id' => $myMovementId, 'owner' => $mySpace]);

    $shifted = $divergences->amountHistory();

    $check('un importo che lo storico non conferma si conta',
        $agreed['divergences'] + 1, $shifted['divergences']);
    $check('e contarlo non riporta indietro l importo',
        $shifted, $divergences->amountHistory());
    $check('che è rimasto quello scritto a mano', $written + 1, $amountOf());

    // Annotare l'importo nuovo rimette d'accordo le due cose, come farebbe una persona.
    $annotate = $pdo->prepare(
        'INSERT INTO wf_amount_history (recurring_id, amount_cents, valid_from, workspace_id)'
        . ' SELECT r.id, :amount, :from, r.workspace_id FROM wf_recurring r'
        . ' WHERE r.id = :id AND r.workspace_id = :owner'
    );
    $annotate->execute(['amount' => $written + 1, 'from' => $today, 'id' => $myMovementId, 'owner' => $mySpace]);

    $check('annotato lo storico, il disaccordo sparisce',
        $agreed['divergences'], $divergences->amountHistory()['divergences']);

    $shift->execute(['id' => $myMovementId, 'owner' => $mySpace]);
    $shift->execute(['id' => $myMovementId, 'owner' => $mySpace]);

    $check('e due importi di distanza contano come un disaccordo solo, non due',
        $agreed['divergences'] + 1, $divergences->amountHistory()['divergences']);

    $restore = $pdo->prepare(
        'UPDATE wf_recurring SET amount_cents = :amount WHERE id = :id AND workspace_id = :owner'
    );
    $restore->execute(['amount' => $written + 1, 'id' => $myMovementId, 'owner' => $mySpace]);

    $check('rimesso a posto l importo, i due tornano d accordo',
        $agreed['divergences'], $divergences->amountHistory()['divergences']);

    // Il terzo accordo: una sessione oltre la scadenza.
    $clock = 1800000000;
    $threshold = Reconciliation::sweptBy($clock);
    $swept = $divergences->expiredSessions($threshold);

    $session = $pdo->prepare(
        'INSERT INTO wf_sessions (id, user_id, created_at, last_activity_at, expires_at)'
        . ' VALUES (:id, :owner, :created, :seen, :expires)'
    );
    $fresh = gmdate('Y-m-d H:i:s', $threshold + 1);
    $session->execute([
        'id' => str_repeat('e', 64),
        'owner' => $mine,
        'created' => $fresh,
        'seen' => $fresh,
        'expires' => $fresh,
    ]);

    $check('una sessione scaduta da poco non è ancora un disaccordo',
        $swept['divergences'], $divergences->expiredSessions($threshold)['divergences']);

    $stale = gmdate('Y-m-d H:i:s', $threshold - 1);
    $age = $pdo->prepare('UPDATE wf_sessions SET expires_at = :expires WHERE id = :id AND user_id = :owner');
    $age->execute(['expires' => $stale, 'id' => str_repeat('e', 64), 'owner' => $mine]);

    $check('una che la pulizia avrebbe già dovuto togliere sì',
        $swept['divergences'] + 1, $divergences->expiredSessions($threshold)['divergences']);
    $check('e contarla non la toglie',
        $swept['divergences'] + 1, $divergences->expiredSessions($threshold)['divergences']);

    $left = $pdo->prepare('SELECT COUNT(*) FROM wf_sessions WHERE id = :id AND user_id = :owner');
    $left->execute(['id' => str_repeat('e', 64), 'owner' => $mine]);

    $check('la riga è ancora lì', 1, (int) $left->fetchColumn());

    // Il verbale si prova su un nome che l'applicazione non usa.
    $probe = 'probe.reconciliation';
    $divergences->record($probe, 3, 2, $clock);
    $recorded = $divergences->report()[$probe] ?? null;

    $check('il verbale conserva quanti disaccordi', 3, $recorded['divergences']);
    $check('e quanti proprietari', 2, $recorded['owners']);
    $check('e quando è stato contato', $clock, $recorded['checked']);

    $divergences->record($probe, 0, 0, $clock + 60);
    $rewritten = $divergences->report()[$probe] ?? null;

    $check('un giro successivo riscrive la stessa riga invece di aggiungerne una',
        ['divergences' => 0, 'owners' => 0, 'checked' => $clock + 60], $rewritten);

    $divergences->record($probe, 7, null, $clock + 120);

    $check('e un accordo che non parla di righe di qualcuno lascia il nullo',
        null, $divergences->report()[$probe]['owners']);

    // Il cestino: la riga sparisce dagli elenchi, torna intera e sparisce davvero a finestra finita.
    echo "Cestino e ritorno\n";

    $myTrash = new Trash($pdo, $mineAs(Permissions::OWNER));
    $theirTrash = new Trash($pdo, $theirsAs(Permissions::OWNER));
    $guestTrash = new Trash($pdo, $mineAs(Permissions::GUEST));

    // Un istante fisso, per provare la finestra senza aspettare.
    $binMoment = 1768471200;
    $binStamp = gmdate('Y-m-d H:i:s', $binMoment);

    $binned = $myMovements->create(['name' => 'Nel cestino', 'amountCents' => 4200, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId]);
    $binnedRow = $myMovements->find($binned);
    $binnedPublic = (string) $binnedRow['public_id'];

    // Una modifica d'importo aggiunge una riga di storico, che deve tornare dal cestino.
    $myMovements->update(
        $binned,
        (int) $binnedRow['version'],
        ['name' => 'Nel cestino', 'amountCents' => 4500, 'validFrom' => '2026-02-01', 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'other', 'essential' => 0, 'accountId' => $myAccountId],
    );

    $historyBefore = count($myMovements->history($binned)['rows']);
    $liveBefore = $myTrash->live(Trash::RECURRING);

    $check('prima di cancellarla la riga ha il suo storico', 2, $historyBefore);
    $check('e il cestino di chi la possiede è vuoto', [], $myTrash->items());

    $myMovements->delete($binned, (int) $myMovements->find($binned)['version'], $binStamp);

    $check('la riga cancellata non si legge più', null, $myMovements->find($binned));
    $check('e non si trova nemmeno per identificativo esterno', null, $myMovements->findByPublicId($binnedPublic));
    $check('non compare in nessun elenco', 0, count(array_filter(
        $myMovements->page(null, null, ['status' => null])['rows'],
        static fn (array $row): bool => (int) $row['id'] === $binned,
    )));
    $check('non consuma più il limite', $liveBefore - 1, $myTrash->live(Trash::RECURRING));
    $check('e il suo storico non si legge più', [], $myMovements->history($binned)['rows']);

    $inBin = $myTrash->items();

    $check('nel cestino c è una riga sola', 1, count($inBin));
    $check('con il nome che aveva', 'Nel cestino', $inBin[0]['name']);
    $check('e la specie che era', Trash::RECURRING, $inBin[0]['kind']);
    $check('nominata con l identificativo esterno e non con la chiave', $binnedPublic, $inBin[0]['item']);
    $check('il cestino di un altro non la vede', [], $theirTrash->items());

    $refuses('un altro proprietario non la riporta fuori', NotFoundError::class,
        static fn () => $theirTrash->restore(Trash::RECURRING, $binnedPublic));
    $refuses('chi guarda e non tocca nemmeno', PermissionError::class,
        static fn () => $guestTrash->restore(Trash::RECURRING, $binnedPublic));

    $check('e dopo i due rifiuti la riga è ancora nel cestino', 1, count($myTrash->items()));

    $check('il ritorno restituisce la riga che ha riportato fuori', $binned,
        $myTrash->restore(Trash::RECURRING, $binnedPublic));
    $check('la riga si legge di nuovo', 'Nel cestino', (string) $myMovements->find($binned)['name']);
    $check('con il suo storico intero', $historyBefore, count($myMovements->history($binned)['rows']));
    $check('torna a consumare il limite', $liveBefore, $myTrash->live(Trash::RECURRING));
    $check('e il cestino torna vuoto', [], $myTrash->items());

    $refuses('una riga che non è nel cestino non torna fuori', NotFoundError::class,
        static fn () => $myTrash->restore(Trash::RECURRING, $binnedPublic));

    // Gli esempi se ne vanno tutti, e un obiettivo vero che si alimentava da un conto di esempio resta, senza quel conto.
    $sampleAccount = $myAccounts->create(['name' => 'Conto di esempio', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 9], true);
    $realGoal = $myGoals->create('Obiettivo vero', 100, null, $sampleAccount);
    $uprooted = (new Onboarding($pdo, $mineAs(Permissions::OWNER)))->uproot();

    $check('tolti gli esempi, il conto di esempio non c è più', [1, null], [$uprooted['accounts'], $myAccounts->find($sampleAccount)]);
    $check('e l obiettivo vero resta, senza conto', ['Obiettivo vero', null],
        [$myGoals->find($realGoal)['name'] ?? '', $myGoals->find($realGoal)['account_id'] ?? null]);

    // Obiettivi, scenari e finanziamenti finiscono nello stesso cestino.
    $binnedGoal = $myGoals->create('Obiettivo nel cestino', 5000, null, null);
    $binnedScenario = $myScenarios->create('Scenario nel cestino', []);
    $binnedLoan = $myLoans->create(['name' => 'Finanziamento nel cestino', 'principalCents' => 100000, 'rateBp' => 300, 'termMonths' => 24, 'feesCents' => 0, 'startsOn' => null]);

    // Una rata viva di un finanziamento che sta per sparire.
    $lend->execute([$binnedLoan, $myMovementId, $mySpace]);

    $myGoals->delete($binnedGoal, (int) $myGoals->find($binnedGoal)['version'], $binStamp);
    $myScenarios->delete($binnedScenario, (int) $myScenarios->find($binnedScenario)['version'], $binStamp);
    $myLoans->delete($binnedLoan, (int) $myLoans->find($binnedLoan)['version'], $binStamp);
    $myMovements->delete($binned, (int) $myMovements->find($binned)['version'], $binStamp);

    $kinds = array_column($myTrash->items(), 'kind');
    sort($kinds);

    $check('le quattro specie finiscono nello stesso elenco',
        [Trash::GOAL, Trash::LOAN, Trash::RECURRING, Trash::SCENARIO], $kinds);
    $check('nessuna delle quattro si legge più dalla propria sezione',
        [null, null, null, null],
        [
            $myMovements->find($binned),
            $myGoals->find($binnedGoal),
            $myScenarios->find($binnedScenario),
            $myLoans->find($binnedLoan),
        ]);

    // Uno scenario nel cestino lascia libero il suo nome.
    $check('il nome di uno scenario nel cestino torna libero', false,
        $myScenarios->nameTaken('Scenario nel cestino'));

    // Durante la finestra la pulizia non toglie niente; dopo toglie quello che aveva contato, e una seconda volta niente.
    $beforeWindow = $binMoment + Trash::RETENTION_SECONDS - 1;
    $afterWindow = $binMoment + Trash::RETENTION_SECONDS;

    $check('dentro la finestra non c è niente da togliere', 0, Trash::pendingDue($pdo, $beforeWindow));
    $check('e infatti la pulizia non toglie niente', 0, Trash::purgeDue($pdo, $beforeWindow));
    $check('le quattro righe sono ancora nel cestino', 4, count($myTrash->items()));

    $expiring = Trash::pendingDue($pdo, $afterWindow);

    $check('passata la finestra ci sono le quattro righe e nessun altra', 4, $expiring);

    // La pulizia toglie le righe scadute di tutti: gira solo se le sole scadute sono quelle della prova.
    if ($expiring === 4) {
        $check('la pulizia toglie esattamente quelle che aveva contato', 4, Trash::purgeDue($pdo, $afterWindow));
        $check('il cestino resta vuoto', [], $myTrash->items());
        $check('e ripetuta non trova più niente', 0, Trash::purgeDue($pdo, $afterWindow));

        $gone = $pdo->prepare('SELECT COUNT(*) FROM wf_recurring WHERE workspace_id = ? AND id = ?');
        $gone->execute([$mySpace, $binned]);

        $check('la riga non è più in tabella, e non solo invisibile', 0, (int) $gone->fetchColumn());

        $orphans = $pdo->prepare('SELECT COUNT(*) FROM wf_amount_history WHERE recurring_id = ?');
        $orphans->execute([$binned]);

        $check('e il suo storico se n è andato con lei', 0, (int) $orphans->fetchColumn());

        $instalment = $pdo->prepare('SELECT deleted_at, loan_id FROM wf_recurring WHERE id = ?');
        $instalment->execute([$myMovementId]);

        $check('la rata del finanziamento sparito resta un movimento, senza il legame', ['deleted_at' => null, 'loan_id' => null],
            $instalment->fetch(PDO::FETCH_ASSOC));
    }

    // I membri di uno spazio.
    echo "\nMembri dello spazio\n";

    $guestPerson = $makeOwner($pdo, 'ospite-' . bin2hex(random_bytes(4)));
    $owners[] = $guest = $guestPerson['user'];

    // La persona nuova passa nello spazio del primo proprietario, come chi accetta un invito.
    $pdo->prepare('DELETE FROM wf_memberships WHERE user_id = ?')->execute([$guest]);
    $pdo->prepare('DELETE FROM wf_settings WHERE workspace_id = ?')->execute([$guestPerson['space']]);
    $pdo->prepare('DELETE FROM wf_workspaces WHERE id = ?')->execute([$guestPerson['space']]);

    $members = new Memberships($pdo, $mineAs(Permissions::OWNER));
    $joined = $members->join($guest, Permissions::GUEST);

    $seen = Memberships::lookup($pdo, $guest, time());

    $check('chi entra sta nello spazio di chi lo ha invitato', $mySpace, $seen?->workspaceId);
    $check('e ci sta con il ruolo dichiarato', Permissions::GUEST, $seen?->role);
    $check('lo spazio adesso ha due membri', 2, $members->total());

    // Il secondo membro vede lo stesso elenco del primo: le righe sono dello spazio.
    $guestAccounts = new Accounts($pdo, $seen);
    $ownerAccounts = $myAccounts->page(null, 50);
    $seenAccounts = $guestAccounts->page(null, 50);

    $check('il secondo membro vede gli stessi conti del primo', $ownerAccounts, $seenAccounts);

    $refuses('e non ne apre uno', PermissionError::class,
        static fn () => $guestAccounts->create(['name' => 'Conto dell ospite', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 1000, 'position' => 9]));
    $refuses('e non porta via lo spazio in un file', PermissionError::class,
        static fn () => (new Inventory($pdo, $seen))->counts(Inventory::ENTITIES));
    $check('ma le cose sue sì', Inventory::carriedBy($seen), array_keys((new Inventory($pdo, $seen))->counts(Inventory::carriedBy($seen))));

    $guestMembers = new Memberships($pdo, $seen);

    $check('legge chi altro sta nello spazio', 2, count($guestMembers->all(time())));
    $refuses('e non ci toglie nessuno', PermissionError::class,
        static fn () => $guestMembers->remove($joined, $now));

    // Chi guarda non gestisce lo spazio, e i proprietari di spazi diversi non toccano quelli altrui.
    $theirMembers = new Memberships($pdo, $theirsAs(Permissions::OWNER));
    $theirMembership = (int) $theirMembers->own();
    $theirMembershipVersion = (int) $theirMembers->find($theirMembership, time())['version'];
    $joinedVersion = (int) $members->find($joined, time())['version'];

    $myInvitations = new Wf\Data\Invitations($pdo, $mineAs(Permissions::OWNER));
    $guestInvitations = new Wf\Data\Invitations($pdo, $seen);
    $theirInvitations = new Wf\Data\Invitations($pdo, $theirsAs(Permissions::OWNER));
    $myApprovals = new Wf\Data\Approvals($pdo, $mineAs(Permissions::OWNER));
    $guestApprovals = new Wf\Data\Approvals($pdo, $seen);
    $theirApprovals = new Wf\Data\Approvals($pdo, $theirsAs(Permissions::OWNER));

    $invited = $myInvitations->send('invitato-' . bin2hex(random_bytes(4)) . '@prova.invalid', bin2hex(random_bytes(32)), $now);
    $asked = (int) $myApprovals->open(Wf\Domain\Approval::REMOVE_MEMBER, $joined, $now)['request']['id'];

    $governed = static fn (): array => [
        $stateOf($pdo, 'wf_memberships', $joined),
        $stateOf($pdo, 'wf_memberships', $theirMembership),
        $stateOf($pdo, 'wf_invitations', $invited),
        $stateOf($pdo, 'wf_approvals', $asked),
    ];
    $unchanged = $governed();

    $refuses("l'ospite non cambia il ruolo di nessuno", PermissionError::class,
        static fn () => $guestMembers->changeRole($joined, Permissions::OWNER, $joinedVersion));
    $refuses("l'ospite non invita", PermissionError::class,
        static fn () => $guestInvitations->send('altro-' . bin2hex(random_bytes(4)) . '@prova.invalid', bin2hex(random_bytes(32)), $now));
    $refuses("l'ospite non ritira un invito", PermissionError::class,
        static fn () => $guestInvitations->revoke($invited, $now));
    $refuses("l'ospite non chiede una conferma", PermissionError::class,
        static fn () => $guestApprovals->open(Wf\Domain\Approval::EXPORT, $mySpace, $now));
    $refuses("l'ospite non concede una conferma", PermissionError::class,
        static fn () => $guestApprovals->grant($asked, $now));
    $refuses("l'ospite non ritira una conferma", PermissionError::class,
        static fn () => $guestApprovals->withdraw($asked));

    $check('un altro spazio non cambia il ruolo di un membro di questo', false,
        $theirMembers->changeRole($joined, Permissions::OWNER, $joinedVersion));
    $check('e non lo toglie', false, $theirMembers->remove($joined, $now));
    $check('e non ritira un invito di questo spazio', false, $theirInvitations->revoke($invited, $now));
    $check('e non concede una conferma chiesta qui', false, $theirApprovals->grant($asked, $now));
    $check('e non la ritira', false, $theirApprovals->withdraw($asked));
    $check("questo spazio non cambia il ruolo di chi sta nell'altro", false,
        $members->changeRole($theirMembership, Permissions::GUEST, $theirMembershipVersion));
    $check('e non lo toglie', false, $members->remove($theirMembership, $now));

    $check('appartenenze, invito e conferma sono rimasti identici', $unchanged, $governed());

    // La proprietà a tempo: governa lo spazio e non decide di chi è.
    $clock = time();
    $versionOf = static fn (): int => (int) $members->find($joined, $clock)['version'];

    $check('il proprietario dà la proprietà per un giorno', true, $members->changeRole($joined, Permissions::OWNER, $versionOf(), $clock + 86400));

    $deputy = Memberships::lookup($pdo, $guest, $clock);
    $deputyMembers = new Memberships($pdo, $deputy);
    $mineIn = (int) $members->own();

    $check('chi la riceve governa lo spazio finché dura', Permissions::DEPUTY, $deputy?->role);
    $check('e dopo torna a guardare', Permissions::GUEST, Memberships::lookup($pdo, $guest, $clock + 86401)?->role);
    $check('fra chi decide resta solo chi possiede senza scadenza', [$mine], array_column($deputyMembers->owners(), 'user'));
    $refuses('non rende permanente la propria proprietà', PermissionError::class,
        static fn () => $deputyMembers->changeRole($joined, Permissions::OWNER, $versionOf()));
    $refuses('non declassa chi possiede lo spazio', PermissionError::class,
        static fn () => $deputyMembers->changeRole($mineIn, Permissions::GUEST, (int) $members->find($mineIn, $clock)['version']));
    $refuses('e non dà il secondo consenso', PermissionError::class,
        static fn () => (new Wf\Data\Approvals($pdo, $deputy))->grant($asked, $now));
    $check('nessuno decide il proprio ruolo, nemmeno chi possiede', false,
        $members->changeRole($mineIn, Permissions::OWNER, (int) $members->find($mineIn, $clock)['version']));

    // Un invito vale finché chi l'ha mandato governa lo spazio.
    $deputyInvitations = new Wf\Data\Invitations($pdo, $deputy);
    $doorPrint = bin2hex(random_bytes(32));
    $door = $deputyInvitations->send('porta-' . bin2hex(random_bytes(4)) . '@prova.invalid', $doorPrint, $clock);

    $check('l\'invito di chi governa apre lo spazio', $mySpace, Wf\Data\Invitations::open($pdo, $doorPrint, $clock)['workspace'] ?? null);
    $check('il ruolo scritto è quello dell\'ospite', Permissions::GUEST, $stateOf($pdo, 'wf_invitations', $door)['role']);
    $check('il proprietario toglie la proprietà', true, $members->changeRole($joined, Permissions::GUEST, $versionOf()));
    $check('e l\'invito mandato prima non apre più niente', null, Wf\Data\Invitations::open($pdo, $doorPrint, $clock));
    $check('nemmeno a chi aveva già la pagina aperta', false, Wf\Data\Invitations::consume($pdo, $door, $clock));
    $check('e sparisce dall\'elenco di quelli in attesa', false, in_array($door, array_column($myInvitations->pending($clock), 'id'), true));

    // Il tetto degli inviti conta anche quelli ritirati, che hanno già mandato la loro lettera.
    $check('finché ce n\'è, un invito parte', null, $myInvitations->obstacle($clock));

    for ($sent = 0; $sent < Wf\Data\Invitations::DAILY_MAX; $sent++) {
        $myInvitations->revoke($myInvitations->send('tanti-' . $sent . '@prova.invalid', bin2hex(random_bytes(32)), $clock), $clock);
    }

    $check('oltre il tetto del giorno no, anche se sono stati ritirati tutti', Wf\Data\InvitationObstacle::Daily, $myInvitations->obstacle($clock));
    $check('il giorno dopo sì', null, $myInvitations->obstacle($clock + 86401));

    // Un conto chiuso non riceve la proprietà, e non porta via uno spazio che non possiede.
    $closing = $pdo->prepare('UPDATE wf_users SET closed_at = ? WHERE id = ?');
    $closing->execute([Session::stamp($clock), $guest]);

    $check('chi ha chiuso il conto non riceve la proprietà', false, $members->changeRole($joined, Permissions::OWNER, $versionOf()));
    $check('l\'elenco lo dice', $clock, $members->find($joined, $clock)['closed']);

    // Anche con la proprietà a tempo scritta a mano, lo spazio resta a chi lo possiede.
    $byHand = $pdo->prepare('UPDATE wf_memberships SET role = ?, role_expires_at = ? WHERE id = ?');
    $byHand->execute([Permissions::OWNER, Session::stamp($clock + 86400), $joined]);

    $check('la chiusura di chi ha la proprietà a tempo non porta via niente', [], Memberships::ownedBy($pdo, $guest));

    $byHand->execute([Permissions::GUEST, null, $joined]);
    $closing->execute([null, $guest]);

    // L'ultimo proprietario non si toglie e non si declassa.
    $ownerMembership = null;

    foreach ($members->all(time()) as $row) {
        if ($row['role'] === Permissions::OWNER) {
            $ownerMembership = $row['id'];
        }
    }

    $found = $members->find((int) $ownerMembership, time());

    $check("l'ultimo proprietario non si declassa", false,
        $members->changeRole((int) $ownerMembership, Permissions::GUEST, (int) $found['version']));
    $check('e non si toglie di mezzo', false, $members->remove((int) $ownerMembership, $now));
    $check('il ruolo è rimasto quello di prima', Permissions::OWNER,
        Memberships::lookup($pdo, $mine, time())?->role);

    // Togliere un membro non toglie le righe dello spazio.
    $before = $countMine($pdo, $mySpace);

    $check('il secondo membro si toglie', true, $members->remove($joined, $now));
    $check('e adesso non sta in nessuno spazio', null, Memberships::lookup($pdo, $guest, time()));
    $check('le righe dello spazio sono rimaste tutte', $before, $countMine($pdo, $mySpace));
    $check('e la persona esiste ancora', true, (new Users($pdo))->nameOf($guest) !== '');

    // Letture e scritture su due destinazioni, qui lo stesso database dichiarato due volte: si contano due connessioni.
    echo "\nLetture e scritture su due destinazioni\n";

    $target = static fn (int $onPort): Destination => new Destination(
        Database::dsn($host, $onPort, $name),
        $user,
        $password,
        Database::DEFAULT_TIMEOUT_SECONDS,
    );

    $split = new Cluster($target($port), $target($port));

    $check('a connessioni chiuse i due conteggi sono a zero', [0, 0], [$split->reads(), $split->writes()]);

    $readingConnection = (int) $split->query('SELECT CONNECTION_ID()')->fetchColumn();

    $check('una lettura arriva alla destinazione di lettura', [1, 0], [$split->reads(), $split->writes()]);

    // Il deposito non sa niente della distribuzione: riceve un PDO.
    $splitAccounts = new Accounts($split, $mineAs(Permissions::OWNER));
    $splitAccounts->page(null, 10);

    // Due istruzioni: la dichiarazione dello spazio, una volta per connessione, e la lettura.
    $check('anche quella di un deposito, dichiarazione compresa', [3, 0], [$split->reads(), $split->writes()]);

    $created = $splitAccounts->create(['name' => 'Conto della copia', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 100, 'position' => 2]);

    $check('il conto è nato', true, $created > 0);
    $check('e la scrittura è andata dall\'altra parte', 3, $split->reads());
    $check('cioè alla destinazione di scrittura', true, $split->writes() >= 1);

    $written = $split->writes();
    $writingConnection = (int) $split->query('SELECT CONNECTION_ID()')->fetchColumn();

    $check('le due destinazioni sono due connessioni distinte', true, $readingConnection !== $writingConnection);
    $check('dopo una scrittura anche le letture vanno dove si è scritto', $written + 1, $split->writes());
    $check('e la destinazione di lettura resta al conteggio di prima', 3, $split->reads());

    // Una transazione vale come una scrittura anche prima di contenerne una.
    $inside = new Cluster($target($port), $target($port));
    $inside->beginTransaction();
    $inside->query('SELECT 1');
    $inside->rollBack();

    $check('la lettura dentro una transazione va dove si scrive', [0, 1], [$inside->reads(), $inside->writes()]);

    // Una lettura con lucchetto è una scrittura.
    $locking = new Cluster($target($port), $target($port));
    $locking->query('SELECT id FROM wf_workspaces WHERE id = ' . $mySpace . ' FOR UPDATE');

    $check('la lettura che prende un lucchetto va dove si scrive', [0, 1], [$locking->reads(), $locking->writes()]);

    // Senza destinazione di lettura c'è una connessione sola.
    $single = new Cluster($target($port));
    $single->query('SELECT 1');

    $check('senza destinazione di lettura si apre una connessione sola', [0, 1], [$single->reads(), $single->writes()]);

    // La destinazione di lettura che non risponde, e il ripiego.
    $closedPort = static function () use ($host): ?int {
        $socket = @stream_socket_server('tcp://' . $host . ':0');

        if ($socket === false) {
            return null;
        }

        $bound = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $separator = strrpos($bound, ':');

        return $separator === false ? null : (int) substr($bound, $separator + 1);
    };

    $nobodyAnswers = $closedPort();

    // Si controlla che la porta sia davvero chiusa.
    if ($nobodyAnswers !== null) {
        $occupied = @stream_socket_client('tcp://' . $host . ':' . $nobodyAnswers, $code, $why, 1);

        if ($occupied !== false) {
            fclose($occupied);
            $nobodyAnswers = null;
        }
    }

    $folder = $repositoryRoot . '/var/tmp/lettura-' . bin2hex(random_bytes(4));

    if ($nobodyAnswers === null || (!mkdir($folder . '/log', 0o770, true) && !is_dir($folder . '/log'))) {
        echo "  [saltato] nessuna porta chiusa o cartella di lavoro non creabile\n";
    } else {
        $noted = new Logger($folder . '/log', 'prova', 'ddddeeee', 'origine');
        $switches = new CircuitBreaker($folder, $noted, 1800000000);
        $degraded = new Cluster($target($port), $target($nobodyAnswers), $switches, $noted);

        $check('la lettura risponde comunque', '7', (string) $degraded->query('SELECT 7')->fetchColumn());
        $check('perché è passata da dove si scrive', [0, 1], [$degraded->reads(), $degraded->writes()]);

        // Il ripiego si prende una volta per richiesta.
        $degraded->query('SELECT 8');

        $check('e la seconda lettura non ritenta', [0, 2], [$degraded->reads(), $degraded->writes()]);

        // Il guasto si registra sulla copia di lettura, non su quella di scrittura.
        $check('il guasto è registrato sulla destinazione di lettura', true,
            is_file($folder . '/' . CircuitBreaker::file(CircuitBreaker::DATABASE_READ)));
        $check('e non su quella di scrittura', false,
            is_file($folder . '/' . CircuitBreaker::file(CircuitBreaker::DATABASE)));

        // Il ripiego lascia una riga nel registro.
        $written = (string) @file_get_contents($folder . '/log/' . Logger::FILE_NAME);

        $check('il ripiego lo dichiara il registro', true,
            str_contains($written, '"event":"' . Cluster::EVENT . '","outcome":"' . Cluster::FALLBACK . '"'));
        $check('e lo dichiara una volta sola', 1, substr_count($written, '"event":"' . Cluster::EVENT . '"'));

        foreach ([glob($folder . '/log/*'), glob($folder . '/*')] as $left) {
            foreach ($left ?: [] as $entry) {
                if (is_file($entry)) {
                    unlink($entry);
                }
            }
        }

        rmdir($folder . '/log');
        rmdir($folder);
    }

    // Un database che accetta la connessione e non risponde: una porta in ascolto che nessuno serve, con un'attesa di due
    // secondi che vale una volta sola.
    echo "\nUn database che accetta e non parla\n";

    $silent = @stream_socket_server('tcp://127.0.0.1:0', $silentCode, $silentWhy);

    if ($silent === false) {
        echo "  [saltato] nessuna porta in ascolto disponibile\n";
    } else {
        $silentName = stream_socket_get_name($silent, false);
        $silentPort = (int) substr($silentName, strrpos($silentName, ':') + 1);
        $patience = 2;

        $mute = new Cluster(new Destination(
            Database::dsn('127.0.0.1', $silentPort, $name),
            $user,
            $password,
            Database::DEFAULT_TIMEOUT_SECONDS,
            $patience,
        ));

        $first = microtime(true);
        $refused = $refusalOf(static fn () => $mute->query('SELECT 1'));
        $waited = microtime(true) - $first;

        $check('una destinazione che tace rifiuta invece di aspettare per sempre', true, str_contains($refused, DependencyError::class));
        $check('e rifiuta dopo l\'attesa dichiarata', true, $waited >= $patience && $waited < $patience + 8);

        // Il secondo tentativo non paga di nuovo l'attesa.
        $second = microtime(true);
        $again = $refusalOf(static fn () => $mute->query('SELECT 1'));
        $repeated = microtime(true) - $second;

        $check('la seconda istruzione riceve lo stesso rifiuto', $refused, $again);
        $check('e non lo paga una seconda volta', true, $repeated < 1.0);

        fclose($silent);
    }

    // La cancellazione di chi ha chiuso il conto: una persona oltre la finestra di ripensamento, una appena dentro.
    $closureNow = 1800000000;

    $goneOwner = $makeOwner($pdo, 'chiusura-a-' . bin2hex(random_bytes(4)));
    $stayingOwner = $makeOwner($pdo, 'chiusura-b-' . bin2hex(random_bytes(4)));
    $owners[] = $goneOwner['user'];
    $owners[] = $stayingOwner['user'];

    $closeAt = static function (int $userId, int $moment) use ($pdo): void {
        $close = $pdo->prepare('UPDATE wf_users SET closed_at = ?, active = 0 WHERE id = ?');
        $close->execute([Session::stamp($moment), $userId]);
    };

    // Un giorno oltre la finestra e un giorno dentro: i bordi contano.
    $closeAt($goneOwner['user'], $closureNow - Closure::GRACE_SECONDS - 86400);
    $closeAt($stayingOwner['user'], $closureNow - 86400);

    $goneMovements = new Recurring($pdo, new Membership($goneOwner['space'], $goneOwner['user'], Permissions::OWNER));
    $goneAccounts = new Accounts($pdo, new Membership($goneOwner['space'], $goneOwner['user'], Permissions::OWNER));
    $goneAccountId = $goneAccounts->create(['name' => 'Conto di chi se ne va', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 50000, 'position' => 1]);
    $goneMovements->create(['name' => 'Affitto di chi se ne va', 'amountCents' => 70000, 'validFrom' => $today, 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $goneAccountId]);

    $counts = static function (string $table, string $column, int $id) use ($pdo): int {
        $ask = $pdo->prepare('SELECT COUNT(*) AS total FROM `' . $table . '` WHERE `' . $column . '` = ?');
        $ask->execute([$id]);

        return (int) $ask->fetch()['total'];
    };

    $pending = Closure::pendingDue($pdo, $closureNow);

    $check('chi ha finito la finestra è uno solo', 1, $pending);

    // Contare non cancella.
    $check('e contarli non ne toglie nessuno', 1, $counts('wf_users', 'id', $goneOwner['user']));

    // La cancellazione vale per tutti: gira solo se l'unico conto scaduto è quello della prova.
    if ($pending === 1) {
        $check('la cancellazione ne porta via uno', 1, Closure::purgeDue($pdo, $closureNow));

        $check('la persona che aveva finito la finestra non c\'è più', 0, $counts('wf_users', 'id', $goneOwner['user']));
        $check('e nemmeno il suo spazio', 0, $counts('wf_workspaces', 'id', $goneOwner['space']));
        $check('e nemmeno i suoi movimenti', 0, $counts('wf_recurring', 'workspace_id', $goneOwner['space']));
        $check('e nemmeno i suoi conti', 0, $counts('wf_accounts', 'workspace_id', $goneOwner['space']));

        $check('chi è dentro la finestra resta', 1, $counts('wf_users', 'id', $stayingOwner['user']));
        $check('e resta anche il suo spazio', 1, $counts('wf_workspaces', 'id', $stayingOwner['space']));

        // Ripeterla non toglie altro.
        $check('ripassare non porta via nient\'altro', 0, Closure::purgeDue($pdo, $closureNow));
        $check('e non ha più niente da contare', 0, Closure::pendingDue($pdo, $closureNow));
    }

} finally {
    $sweep = $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient LIKE ?');
    $sweep->execute(['coda-%@prova.invalid']);

    // La riga del verbale ha un nome che l'applicazione non usa.
    $sweep = $pdo->prepare('DELETE FROM wf_reconciliation WHERE check_name = ?');
    $sweep->execute(['probe.reconciliation']);

    foreach ($owners as $id) {
        // Prima le righe con denaro, nell'ordine che le chiavi impongono, poi lo spazio con le sue cascate.
        $spaces = $pdo->prepare('SELECT workspace_id FROM wf_memberships WHERE user_id = ?');
        $spaces->execute([$id]);

        foreach (array_map(intval(...), $spaces->fetchAll(PDO::FETCH_COLUMN)) as $space) {
            Memberships::emptySpaces($pdo, [$space]);
            $pdo->prepare('DELETE FROM wf_workspaces WHERE id = ?')->execute([$space]);
        }

        // Il registro delle azioni non ha cascata verso la persona: le righe di prova si tolgono a mano.
        foreach (['wf_operations', 'wf_tokens', 'wf_consents', 'wf_recovery_codes', 'wf_events'] as $table) {
            $sweep = $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id = ?');
            $sweep->execute([$id]);
        }

        $sweep = $pdo->prepare('DELETE FROM wf_users WHERE id = ?');
        $sweep->execute([$id]);
    }
}

echo "\n";
printf("Casi passati: %d. Casi falliti: %d.\n", $passed, $failed);

exit($failed === 0 ? 0 : 1);
