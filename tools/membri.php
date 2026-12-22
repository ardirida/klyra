<?php
declare(strict_types=1);

/**
 * Prova dall'esterno i membri di uno spazio: invito, ruoli, schermate e invii negati.
 *
 * Uso, dalla radice del repository:
 *   php -S localhost:8099 -t app-target/public tools/server-locale.php
 *   php tools/membri.php http://localhost:8099
 *
 * Crea le proprie righe e le toglie alla fine; le altre righe della sandbox non le tocca.
 *
 * Uscita: 0 tutto passa, 1 qualcosa fallisce, 2 indirizzo non locale, 3 database non locale, 6 database muto.
 */

use Wf\Core\AppError;
use Wf\Core\ClassMap;
use Wf\Data\Accounts;
use Wf\Data\Database;
use Wf\Data\Memberships;
use Wf\Data\Recurring;
use Wf\Security\Encryption;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\Pepper;
use Wf\Security\Permissions;
use Wf\Security\Totp;

const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

$appRoot = dirname(__DIR__) . '/app-target';

require $appRoot . '/src/Core/ClassMap.php';

spl_autoload_register(static function (string $class) use ($appRoot): void {
    $path = ClassMap::MAP[$class] ?? null;

    if ($path !== null) {
        require $appRoot . '/src/' . $path;
    }
});

$base = $argv[1] ?? null;

if (!is_string($base) || $base === '') {
    fwrite(STDERR, "Serve l'indirizzo dell'applicazione servita in locale.\n");
    fwrite(STDERR, "  php -S localhost:8099 -t app-target/public tools/server-locale.php\n");
    fwrite(STDERR, "  php tools/membri.php http://localhost:8099\n");

    exit(2);
}

$host = parse_url($base, PHP_URL_HOST);

if (!is_string($host) || ($host !== 'localhost' && !str_starts_with($host, '127.'))) {
    fwrite(STDERR, sprintf(
        "L'indirizzo di base deve stare nell'anello di ritorno, e %s non ci sta.\n"
        . "Questo comando fa nascere conti di comodo nel database che l'applicazione\n"
        . "legge, e manda un invito: nessuna delle due cose ha senso fuori da una sandbox.\n",
        $host === false || $host === null ? $base : $host,
    ));

    exit(2);
}

/** @var array<string, mixed> $config */
$config = require $appRoot . '/config/config.php';
$databaseHost = (string) $config['db.host'];

if (!in_array($databaseHost, LOCAL_HOSTS, true)) {
    fwrite(STDERR, "RIFIUTATO: '" . $databaseHost . "' non è un host locale.\n");

    exit(3);
}

try {
    $pdo = Database::open(
        Database::dsn($databaseHost, (int) $config['db.port'], (string) $config['db.name']),
        (string) $config['db.user'],
        (string) $config['db.password'],
        (int) $config['db.timeout_seconds'],
    );
} catch (AppError $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");

    exit(6);
}

$passed = 0;
$failed = 0;
$check = static function (string $title, mixed $expected, mixed $observed) use (&$passed, &$failed): void {
    if ($expected === $observed) {
        $passed++;
        printf("  [ok]      %s\n", $title);

        return;
    }

    $failed++;
    printf("  [FALLITO] %s\n            atteso:   %s\n            ottenuto: %s\n",
        $title, var_export($expected, true), var_export($observed, true));
};

/** Un'origine mai usata, perché il limite di frequenza per origine non disturbi la prova. */
$freshOrigin = static function (): string {
    return sprintf('127.%d.%d.%d', random_int(1, 254), random_int(0, 255), random_int(1, 254));
};

/** Accende il secondo fattore su un conto di comodo e restituisce il segreto dei codici. */
$armSecondFactor = static function (PDO $pdo, int $userId, string $key): string {
    $secret = Totp::newSecret();

    $arm = $pdo->prepare(
        'UPDATE wf_users SET totp_secret = ?, totp_confirmed_at = NOW(), totp_last_step = NULL WHERE id = ?',
    );
    $arm->execute([(new Encryption($key))->protect($secret, Encryption::SECOND_FACTOR), $userId]);

    return $secret;
};

$call = static function (array $who, string $method, string $path, array $form = []): array {
    $handle = curl_init($GLOBALS['base'] . $path);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_COOKIEJAR => $who['jar'],
        CURLOPT_COOKIEFILE => $who['jar'],
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_INTERFACE => $who['origin'],
    ]);

    if ($method === 'POST') {
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($form));

        // Come un browser, ogni invio dichiara da quale origine parte.
        curl_setopt($handle, CURLOPT_HTTPHEADER, ['Origin: ' . rtrim($GLOBALS['base'], '/')]);
    }

    $raw = (string) curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    curl_close($handle);

    return [
        'status' => $status,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
    ];
};

/** Il valore di un campo nascosto di un modulo. */
$fieldOf = static function (string $body, string $name): string {
    return preg_match('/name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $body, $found) === 1
        ? html_entity_decode($found[1], ENT_QUOTES, 'UTF-8')
        : '';
};

/** Il secondo passo dell'accesso con il codice calcolato dal segreto; restituisce lo stato della risposta. */
$passSecondFactor = static function (array $who, string $secret) use ($call, $fieldOf): int {
    $page = $call($who, 'GET', '/accesso/codice');
    $answer = $call($who, 'POST', '/accesso/codice', [
        'csrf_token' => $fieldOf($page['body'], 'csrf_token'),
        'code' => (string) Totp::codeAt($secret, Totp::stepAt(time())),
    ]);

    return $answer['status'];
};

$tag = bin2hex(random_bytes(4));
$ownerEmail = 'proprietario-' . $tag . '@prova.invalid';
$guestEmail = 'ospite-' . $tag . '@prova.invalid';
$secret = 'una-frase-lunga-che-ricordo-' . $tag;
$cost = Password::cost(
    (int) $config['security.argon2_memory_kib'],
    (int) $config['security.argon2_iterations'],
    (int) $config['security.argon2_parallelism'],
);
$pepe = Pepper::fromValues(
    (string) $config['security.password_pepper'],
    (string) $config['security.password_pepper_previous'],
);
$hash = Password::hash($secret, $cost, $pepe);
$owner = null;
$jarOwner = ['jar' => sys_get_temp_dir() . '/wf-owner-' . $tag, 'origin' => $freshOrigin()];
$jarGuest = ['jar' => sys_get_temp_dir() . '/wf-guest-' . $tag, 'origin' => $freshOrigin()];

try {
    $insert = $pdo->prepare(
        'INSERT INTO wf_users (username, name, email, password_hash, active, email_verified_at)'
        . ' VALUES (?, ?, ?, ?, 1, NOW())',
    );
    $insert->execute(['Prova ' . $tag, 'Prova ' . $tag, $ownerEmail, $hash]);
    $owner = (int) $pdo->lastInsertId();
    $ownerFactor = $armSecondFactor($pdo, $owner, (string) $config['security.encryption_key']);
    $space = Memberships::found($pdo, $owner, 'Casa ' . $tag);
    $pdo->prepare('INSERT INTO wf_settings (workspace_id, net_income_cents) VALUES (?, 250000)')->execute([$space]);

    $inside = new Membership($space, $owner, Permissions::OWNER);
    $accountId = (new Accounts($pdo, $inside))
        ->create(['name' => 'Conto di casa', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 1234500, 'position' => 1]);
    (new Recurring($pdo, $inside))
        ->create(['name' => 'Affitto', 'amountCents' => 90000, 'validFrom' => date('Y-m-d'), 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $accountId]);

    echo "Il proprietario entra\n";
    $page = $call($jarOwner, 'GET', '/accesso');
    $signIn = $call($jarOwner, 'POST', '/accesso', [
        'csrf_token' => $fieldOf($page['body'], 'csrf_token'),
        'form_stamp' => $fieldOf($page['body'], 'form_stamp'),
        'email' => $ownerEmail,
        'password' => $secret,
    ]);
    $check('la password sola porta al codice', 303, $signIn['status']);
    $check('la sessione si apre con il secondo fattore', 303, $passSecondFactor($jarOwner, $ownerFactor));

    echo "\nLa schermata dei membri, vista da chi possiede lo spazio\n";
    $members = $call($jarOwner, 'GET', '/impostazioni/membri');
    $check('la schermata risponde', 200, $members['status']);
    $check('ci sta un membro solo, e sei tu', 1, substr_count($members['body'], 'Sei tu'));
    $check('il modulo che invita e in pagina', true, str_contains($members['body'], 'members-invite'));
    $check("e l'indirizzo degli altri e una colonna", true, str_contains($members['body'], 'Indirizzo'));

    echo "\nL'invito\n";
    $sent = $call($jarOwner, 'POST', '/impostazioni/membri/invita', [
        'csrf_token' => $fieldOf($members['body'], 'csrf_token'),
        'operation_id' => $fieldOf($members['body'], 'operation_id'),
        'email' => $guestEmail,
        'current_password' => $secret,
    ]);
    $check("l'invio e stato accettato", 303, $sent['status']);
    $check('e riporta all elenco con il proprio esito', true, str_contains($sent['headers'], 'esito=invitato'));

    $queued = $pdo->prepare('SELECT body FROM wf_mail_queue WHERE recipient = ? ORDER BY id DESC LIMIT 1');
    $queued->execute([$guestEmail]);
    $body = (string) Wf\Data\MailQueue::bodyOf(
        (string) ($queued->fetch()['body'] ?? ''),
        new Wf\Security\Encryption((string) $config['security.encryption_key'], array_values((array) $config['security.retired_keys'])),
    );
    preg_match('/token=([0-9a-f]{64})/', $body, $found);
    $token = $found[1] ?? '';

    $check("il messaggio e in coda con il proprio collegamento", 64, strlen($token));

    echo "\nChi accetta\n";
    $offer = $call($jarGuest, 'GET', '/invito?token=' . $token);
    $check('il collegamento apre la pagina', 200, $offer['status']);
    $check('che nomina lo spazio', true, str_contains($offer['body'], 'Casa ' . $tag));
    $check("e l'indirizzo con cui si entrera", true, str_contains($offer['body'], $guestEmail));
    $check('il ruolo e dichiarato prima di entrare', true, str_contains($offer['body'], 'Ospite'));

    $accepted = $call($jarGuest, 'POST', '/invito', [
        'csrf_token' => $fieldOf($offer['body'], 'csrf_token'),
        'form_stamp' => $fieldOf($offer['body'], 'form_stamp'),
        'token' => $token,
        'name' => 'Ospite ' . $tag,
        'password' => 'un-altra-frase-lunga-' . $tag,
        'consent' => 'si',
        'website' => '',
    ]);
    $check("l'invito si accetta", 303, $accepted['status']);
    $check('e porta al modulo di accesso', true, str_contains($accepted['headers'], 'esito=entrato'));

    $guestRow = $pdo->prepare('SELECT id FROM wf_users WHERE email = ?');
    $guestRow->execute([$guestEmail]);
    $guest = (int) ($guestRow->fetch()['id'] ?? 0);
    $membership = Memberships::lookup($pdo, $guest, time());

    $check('il conto nuovo sta nello spazio di chi ha invitato', $space, $membership?->workspaceId);
    $check('con il ruolo dichiarato nell invito', Permissions::GUEST, $membership?->role);

    $guestFactor = $armSecondFactor($pdo, $guest, (string) $config['security.encryption_key']);

    echo "\nIl secondo membro entra e guarda\n";
    $guestPage = $call($jarGuest, 'GET', '/accesso');
    $guestIn = $call($jarGuest, 'POST', '/accesso', [
        'csrf_token' => $fieldOf($guestPage['body'], 'csrf_token'),
        'form_stamp' => $fieldOf($guestPage['body'], 'form_stamp'),
        'email' => $guestEmail,
        'password' => 'un-altra-frase-lunga-' . $tag,
    ]);
    $check('entra', 303, $guestIn['status']);
    $check('e il suo codice apre la sessione', 303, $passSecondFactor($jarGuest, $guestFactor));

    $accounts = $call($jarGuest, 'GET', '/conti');
    $check('vede i conti dello spazio', 200, $accounts['status']);
    $check('con il conto che non ha scritto lui', true, str_contains($accounts['body'], 'Conto di casa'));
    $check('e con il patrimonio dello spazio', true, str_contains($accounts['body'], '12.345,00'));
    $check('il modulo che apre un conto non compare', false, str_contains($accounts['body'], 'id="account-new"'));

    $ownerAccounts = $call($jarOwner, 'GET', '/conti');
    $check('mentre per chi possiede lo spazio compare', true, str_contains($ownerAccounts['body'], 'id="account-new"'));

    $check('al suo posto il comando resta nominato', true, str_contains($accounts['body'], 'wf-denied'));
    $check('e dice di chi è quel comando', true, str_contains($accounts['body'], 'chi possiede lo spazio'));
    $check('e porta dove si chiede', true, str_contains($accounts['body'], 'href="/impostazioni/membri"'));
    $check('mentre chi lo porta non vede nessuna spiegazione', false, str_contains($ownerAccounts['body'], 'wf-denied'));

    $refused = $call($jarGuest, 'POST', '/conti/salva', [
        'csrf_token' => $fieldOf($accounts['body'], 'csrf_token'),
        'operation_id' => '7c9e6679-7425-40de-944b-e07fc1f90ae7',
        'name' => 'Conto scritto di nascosto',
        'type' => 'checking',
        'liquidity' => 'liquid',
        'currency' => 'EUR',
        'balance' => '10,00',
    ]);
    $check("e un invio costruito a mano viene negato", true, $refused['status'] >= 400);

    $written = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_accounts WHERE workspace_id = ? AND name = ?');
    $written->execute([$space, 'Conto scritto di nascosto']);
    $check('e non ha scritto niente', 0, (int) $written->fetch()['total']);

    foreach ([
        '/movimenti' => 'movement-new',
        '/obiettivi' => 'goal-new',
        '/scenari' => 'scenario-new',
        '/finanziamenti' => 'loan-new',
        '/cestino' => 'trash.restore',
    ] as $path => $formId) {
        $seen = $call($jarGuest, 'GET', $path);
        $check('la schermata ' . $path . ' si apre', 200, $seen['status']);
        $check('e non offre il comando che scrive', false, str_contains($seen['body'], 'id="' . $formId . '"'));
    }

    $detail = $call($jarGuest, 'GET', '/conti/' . $accountId);
    $check('la scheda di un conto si apre', 200, $detail['status']);
    $check('e non offre il modulo che la riscrive', false, str_contains($detail['body'], 'account-edit'));

    $guestMembers = $call($jarGuest, 'GET', '/impostazioni/membri');
    $check('legge chi altro sta nello spazio', 200, $guestMembers['status']);
    $check("e non vede il modulo che invita", false, str_contains($guestMembers['body'], 'members-invite'));
    $check("ne l'indirizzo degli altri", false, str_contains($guestMembers['body'], $ownerEmail));

    $check('e trova il modulo con cui chiede di poter scrivere', true, str_contains($guestMembers['body'], 'members-request'));

    $asked = $call($jarGuest, 'POST', '/impostazioni/membri/richiesta', [
        'csrf_token' => $fieldOf($guestMembers['body'], 'csrf_token'),
        'operation_id' => $fieldOf($guestMembers['body'], 'operation_id'),
    ]);
    $check('la domanda parte', 303, $asked['status']);
    $check('e lo riporta all elenco con il proprio esito', true, str_contains($asked['headers'], 'esito=accesso'));

    $queued = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_mail_queue WHERE recipient = ?');
    $queued->execute([$ownerEmail]);
    $check('la lettera a chi la può accogliere è in coda', 1, (int) $queued->fetch()['total']);

    $again = $call($jarGuest, 'GET', '/impostazioni/membri');
    $check('e adesso la schermata dice che aspetta', true, str_contains($again['body'], 'Hai chiesto di poter scrivere'));
    $check('senza offrire di chiederlo una seconda volta', false, str_contains($again['body'], 'members-request'));

    $twice = $call($jarGuest, 'POST', '/impostazioni/membri/richiesta', [
        'csrf_token' => $fieldOf($again['body'], 'csrf_token'),
        'operation_id' => $fieldOf($again['body'], 'operation_id'),
    ]);
    $check('una seconda domanda non manda una seconda lettera', true, str_contains($twice['headers'], 'esito=attesa'));

    $queued->execute([$ownerEmail]);
    $check('e la coda ne porta ancora una sola', 1, (int) $queued->fetch()['total']);

    $withRequest = $call($jarOwner, 'GET', '/impostazioni/membri');
    $check('chi possiede lo spazio la legge accanto al nome', true, str_contains($withRequest['body'], 'Ha chiesto di poter scrivere'));

    echo "\nGuardare con gli occhi di chi e stato invitato\n";

    // Il marcatore si cerca nel documento: il foglio critico in linea nomina la stessa classe.
    $declaration = 'wf-viewing';
    $ownerMembers = $call($jarOwner, 'GET', '/impostazioni/membri');
    preg_match('/action="\/impostazioni\/membri\/osserva"[^>]*>\s*<input[^>]*>\s*<input[^>]*value="(\d+)"/', $ownerMembers['body'], $foundObservable);
    $observable = $foundObservable[1] ?? '';

    $check('il comando che osserva compare una volta sola', 1, substr_count($ownerMembers['body'], '/impostazioni/membri/osserva'));
    $check('e nomina l appartenenza di chi e stato invitato', true, $observable !== '');

    $began = $call($jarOwner, 'POST', '/impostazioni/membri/osserva', [
        'csrf_token' => $fieldOf($ownerMembers['body'], 'csrf_token'),
        'member' => $observable,
    ]);
    $check('l osservazione comincia', 303, $began['status']);
    $check('e porta al quadro della situazione', true, str_contains($began['headers'], 'Location: /'));

    $senzaDichiarazione = [];

    foreach (['/', '/conti', '/movimenti', '/obiettivi', '/impostazioni', '/impostazioni/membri'] as $path) {
        $seen = $call($jarOwner, 'GET', $path);

        if ($seen['status'] !== 200
            || !str_contains($seen['body'], $declaration)
            || !str_contains($seen['body'], '/impostazioni/membri/torna')) {
            $senzaDichiarazione[] = $path;
        }
    }

    $check('ogni schermata dichiara che l osservazione e in corso', [], $senzaDichiarazione);

    $observedAccounts = $call($jarOwner, 'GET', '/conti');
    $check('e la dichiarazione nomina chi si sta guardando', true, str_contains($observedAccounts['body'], 'Ospite ' . $tag));
    $check('adesso i conti si vedono con i suoi occhi', false, str_contains($observedAccounts['body'], 'id="account-new"'));

    $bloccati = [];

    foreach ([
        '/conti/salva' => ['name' => 'Conto scritto mentre si guardava', 'type' => 'checking', 'liquidity' => 'liquid', 'currency' => 'EUR', 'balance' => '10,00'],
        '/impostazioni/membri/invita' => ['email' => 'terzo-' . $tag . '@prova.invalid'],
        '/impostazioni/membri/osserva' => ['member' => $observable],
    ] as $path => $form) {
        $denied = $call($jarOwner, 'POST', $path, $form + [
            'csrf_token' => $fieldOf($observedAccounts['body'], 'csrf_token'),
            'operation_id' => '7c9e6679-7425-40de-944b-e07fc1f90ae8',
        ]);

        if ($denied['status'] !== 403) {
            $bloccati[] = $path . ' -> ' . $denied['status'];
        }
    }

    $check('ogni invio e rifiutato', [], $bloccati);

    $written = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_accounts WHERE workspace_id = ? AND name = ?');
    $written->execute([$space, 'Conto scritto mentre si guardava']);
    $check('e non ha scritto niente', 0, (int) $written->fetch()['total']);

    $traccia = $pdo->prepare(
        'SELECT event, outcome, user_id, resource_id FROM wf_events'
        . ' WHERE user_id = ? AND event LIKE ? ORDER BY id',
    );
    $traccia->execute([$owner, 'impersonation.%']);
    $voci = $traccia->fetchAll();

    $check('l inizio ha lasciato la sua voce', 'impersonation.begin', $voci[0]['event'] ?? '');
    $check('con esito riuscito', 'success', $voci[0]['outcome'] ?? '');
    $check('e nomina chi ha guardato', $owner, (int) ($voci[0]['user_id'] ?? 0));
    $check('e chi e stato guardato', $guest, (int) ($voci[0]['resource_id'] ?? 0));

    $rifiuti = array_values(array_filter($voci, static fn (array $riga): bool => $riga['event'] === 'impersonation.refuse'));

    $check('i tre invii rifiutati hanno lasciato tre voci', 3, count($rifiuti));
    $check('ciascuna negata', 'denied', $rifiuti[0]['outcome'] ?? '');
    $check('e ciascuna nomina entrambi i soggetti', [$owner, $guest], [(int) ($rifiuti[0]['user_id'] ?? 0), (int) ($rifiuti[0]['resource_id'] ?? 0)]);

    $back = $call($jarOwner, 'POST', '/impostazioni/membri/torna', [
        'csrf_token' => $fieldOf($observedAccounts['body'], 'csrf_token'),
    ]);
    $check('il ritorno resta raggiungibile', 303, $back['status']);

    $afterwards = $call($jarOwner, 'GET', '/conti');
    $check('la dichiarazione se ne va', false, str_contains($afterwards['body'], $declaration));
    $check('e i conti tornano a essere tuoi', true, str_contains($afterwards['body'], 'id="account-new"'));

    $traccia->execute([$owner, 'impersonation.end']);
    $chiusura = $traccia->fetchAll();

    $check('la fine ha lasciato la sua voce', 1, count($chiusura));
    $check('e nomina anche lei entrambi i soggetti', [$owner, $guest], [(int) ($chiusura[0]['user_id'] ?? 0), (int) ($chiusura[0]['resource_id'] ?? 0)]);

    $ownMembership = $pdo->prepare('SELECT id FROM wf_memberships WHERE workspace_id = ? AND user_id = ?');
    $ownMembership->execute([$space, $owner]);
    $mine = (int) $ownMembership->fetch()['id'];

    $myself = $call($jarOwner, 'POST', '/impostazioni/membri/osserva', [
        'csrf_token' => $fieldOf($afterwards['body'], 'csrf_token'),
        'member' => (string) $mine,
    ]);
    $check('guardarsi con i propri occhi e rifiutato', 303, $myself['status']);

    $stillMine = $call($jarOwner, 'GET', '/conti');
    $check('e nessuna osservazione e cominciata', false, str_contains($stillMine['body'], $declaration));

    echo "\nIl secondo consenso, quando i proprietari sono due\n";
    $roleForm = $call($jarOwner, 'GET', '/impostazioni/membri');
    preg_match('/name="member" value="(\d+)"/', $roleForm['body'], $foundMember);
    $promoted = $call($jarOwner, 'POST', '/impostazioni/membri/ruolo', [
        'csrf_token' => $fieldOf($roleForm['body'], 'csrf_token'),
        'member' => $foundMember[1] ?? '',
        'role' => Permissions::OWNER,
        'current_password' => $secret,
        'confirm' => 'Ospite ' . $tag,
    ]);
    $check("l ospite diventa proprietario", true, str_contains($promoted['headers'], 'esito=ruolo'));

    $exportGate = $call($jarOwner, 'GET', '/impostazioni/conferme?operazione=data.export');
    $check("la porta dell esportazione si apre", 200, $exportGate['status']);
    $check("e adesso aspetta un altro proprietario", true, str_contains($exportGate['body'], 'aspetta il consenso di un altro proprietario'));
    $check("senza chiedere più la password", false, str_contains($exportGate['body'], 'name="current_password"'));

    $refused = $call($jarOwner, 'POST', '/impostazioni/esportazione', [
        'csrf_token' => $fieldOf($exportGate['body'], 'csrf_token'),
        'current_password' => $secret,
    ]);
    $check("l esportazione senza consenso non consegna niente", 303, $refused['status']);
    $check('e lo dice con il proprio esito', true, str_contains($refused['headers'], 'esito=consenso'));

    $asked = $call($jarOwner, 'POST', '/impostazioni/conferme/chiedi', [
        'csrf_token' => $fieldOf($exportGate['body'], 'csrf_token'),
        'operation' => 'data.export',
    ]);
    $check('la richiesta si apre', true, str_contains($asked['headers'], 'esito=chiesto'));

    $queued = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_mail_queue WHERE recipient = ?');
    $queued->execute([$guestEmail]);
    $check("e l altro proprietario riceve un messaggio", true, (int) $queued->fetch()['total'] > 0);

    $mine = $call($jarOwner, 'GET', '/impostazioni/conferme');
    preg_match('/name="request" value="(\d+)"/', $mine['body'], $foundRequest);
    $requestId = $foundRequest[1] ?? '';
    $check('la richiesta compare nell elenco', true, $requestId !== '');
    $check('e chi l ha chiesta non la può concedere', false, str_contains($mine['body'], '/impostazioni/conferme/concedi'));

    $selfGrant = $call($jarOwner, 'POST', '/impostazioni/conferme/concedi', [
        'csrf_token' => $fieldOf($mine['body'], 'csrf_token'),
        'request' => $requestId,
    ]);
    $check('nemmeno costruendo l invio a mano', true, str_contains($selfGrant['headers'], 'esito=sparita'));

    $theirs = $call($jarGuest, 'GET', '/impostazioni/conferme');
    $check("l altro proprietario la vede", true, str_contains($theirs['body'], '/impostazioni/conferme/concedi'));

    $granted = $call($jarGuest, 'POST', '/impostazioni/conferme/concedi', [
        'csrf_token' => $fieldOf($theirs['body'], 'csrf_token'),
        'request' => $requestId,
    ]);
    $check('e la concede', true, str_contains($granted['headers'], 'esito=concesso'));

    $ready = $call($jarOwner, 'GET', '/impostazioni/conferme?operazione=data.export');
    $file = $call($jarOwner, 'POST', '/impostazioni/esportazione', [
        'csrf_token' => $fieldOf($ready['body'], 'csrf_token'),
        'current_password' => $secret,
    ]);
    $check('adesso il file arriva', 200, $file['status']);
    $check('ed e un archivio', true, str_starts_with($file['body'], "PK"));

    $spent = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_approvals WHERE workspace_id = ?');
    $spent->execute([$space]);
    $check('e il consenso e stato speso', 0, (int) $spent->fetch()['total']);

    $demotion = [
        'csrf_token' => $fieldOf($ready['body'], 'csrf_token'),
        'member' => $foundMember[1] ?? '',
        'role' => Permissions::GUEST,
        'current_password' => $secret,
    ];
    $alone = $call($jarOwner, 'POST', '/impostazioni/membri/ruolo', $demotion);
    $check('la proprietà non si toglie senza il consenso dell altro', true, str_contains($alone['headers'], 'esito=consenso'));

    $call($jarOwner, 'POST', '/impostazioni/conferme/chiedi', [
        'csrf_token' => $fieldOf($ready['body'], 'csrf_token'),
        'operation' => 'owner.demote',
        'member' => $foundMember[1] ?? '',
    ]);
    $asking = $call($jarGuest, 'GET', '/impostazioni/conferme');
    $call($jarGuest, 'POST', '/impostazioni/conferme/concedi', [
        'csrf_token' => $fieldOf($asking['body'], 'csrf_token'),
        'request' => $fieldOf($asking['body'], 'request'),
    ]);

    $demoted = $call($jarOwner, 'POST', '/impostazioni/membri/ruolo', $demotion);
    $check('dato il consenso, il secondo proprietario torna ospite', true, str_contains($demoted['headers'], 'esito=ruolo'));

    echo "\nLa rimozione, e quello che la autorizza\n";
    $reload = $call($jarOwner, 'GET', '/impostazioni/membri');
    preg_match('/name="member" value="(\d+)"/', $reload['body'], $found);
    $memberId = $found[1] ?? '';

    $check('nessuno si toglie dall elenco', false, str_contains($reload['body'], 'action="/impostazioni/membri/togli"'));

    $bare = $call($jarOwner, 'POST', '/impostazioni/membri/togli', [
        'csrf_token' => $fieldOf($reload['body'], 'csrf_token'),
        'member' => $memberId,
    ]);
    $check('un invio senza conferma non toglie niente', 303, $bare['status']);
    $check('e lo manda dove la conferma si legge', true, str_contains($bare['headers'], '/impostazioni/conferme'));
    $check('dicendo che il nome non e stato riscritto', true, str_contains($bare['headers'], 'esito=attuale'));

    $stillThere = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_memberships WHERE id = ?');
    $stillThere->execute([(int) $memberId]);
    $check('il membro e ancora dentro', 1, (int) $stillThere->fetch()['total']);

    $gate = $call($jarOwner, 'GET', '/impostazioni/conferme?operazione=member.remove&id=' . $memberId);
    $check('la schermata che governa il gesto si apre', 200, $gate['status']);
    $check('dichiara che manca un secondo proprietario', true, str_contains($gate['body'], 'il proprietario sei soltanto tu'));
    $check('e chiede il nome da riscrivere', true, str_contains($gate['body'], 'name="confirm"'));

    $wrongName = $call($jarOwner, 'POST', '/impostazioni/membri/togli', [
        'csrf_token' => $fieldOf($gate['body'], 'csrf_token'),
        'member' => $memberId,
        'current_password' => $secret,
        'confirm' => 'un nome che non e il suo',
    ]);
    $check('il nome sbagliato non toglie niente', true, str_contains($wrongName['headers'], 'esito=attuale'));

    $gate = $call($jarOwner, 'GET', '/impostazioni/conferme?operazione=member.remove&id=' . $memberId);

    $removed = $call($jarOwner, 'POST', '/impostazioni/membri/togli', [
        'csrf_token' => $fieldOf($gate['body'], 'csrf_token'),
        'member' => $memberId,
        'current_password' => $secret,
        'confirm' => 'Ospite ' . $tag,
    ]);
    $check('il membro si toglie', 303, $removed['status']);
    $check('e l elenco lo dice', true, str_contains($removed['headers'], 'esito=tolto'));

    $after = $call($jarGuest, 'GET', '/conti');
    $check('alla richiesta successiva la sua sessione non apre più niente', 303, $after['status']);
    $check('e lo porta al modulo di accesso', true, str_contains($after['headers'], '/accesso'));

    // Il codice di poco fa sta nella stessa finestra di trenta secondi: si azzera l'intervallo speso.
    $pdo->prepare('UPDATE wf_users SET totp_last_step = NULL WHERE id = ?')->execute([$guest]);

    $rientro = $call($jarGuest, 'GET', '/accesso');
    $again = $call($jarGuest, 'POST', '/accesso', [
        'csrf_token' => $fieldOf($rientro['body'], 'csrf_token'),
        'form_stamp' => $fieldOf($rientro['body'], 'form_stamp'),
        'email' => $guestEmail,
        'password' => 'un-altra-frase-lunga-' . $tag,
    ]);
    $check('la password giusta lo porta solo fino al codice', 303, $again['status']);
    $check('il codice giusto lo porta in uno spazio suo', 303, $passSecondFactor($jarGuest, $guestFactor));

    $his = $call($jarGuest, 'GET', '/conti');
    $check('dove i conti di prima non ci sono', [200, false], [$his['status'], str_contains($his['body'], 'Conto di casa')]);

    $left = $pdo->prepare('SELECT COUNT(*) AS total FROM wf_accounts WHERE workspace_id = ?');
    $left->execute([$space]);
    $check('quello che c era nello spazio e rimasto', 1, (int) $left->fetch()['total']);
} finally {
    if ($owner !== null) {
        foreach ([$ownerEmail, $guestEmail] as $address) {
            $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient = ?')->execute([$address]);
        }

        $ids = $pdo->prepare('SELECT id FROM wf_users WHERE email IN (?, ?)');
        $ids->execute([$ownerEmail, $guestEmail]);

        foreach ($ids->fetchAll() as $row) {
            $id = (int) $row['id'];
            $spaces = $pdo->prepare('SELECT workspace_id FROM wf_memberships WHERE user_id = ?');
            $spaces->execute([$id]);

            foreach (array_map(intval(...), $spaces->fetchAll(PDO::FETCH_COLUMN)) as $own) {
                Memberships::emptySpaces($pdo, [$own]);
                $pdo->prepare('DELETE FROM wf_workspaces WHERE id = ?')->execute([$own]);
            }

            foreach (['wf_operations', 'wf_tokens', 'wf_consents', 'wf_known_contexts',
                      'wf_recovery_codes', 'wf_sessions', 'wf_events'] as $table) {
                $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id = ?')->execute([$id]);
            }

            $pdo->prepare('DELETE FROM wf_users WHERE id = ?')->execute([$id]);
        }
    }

    @unlink($jarOwner['jar']);
    @unlink($jarGuest['jar']);
}

printf("\nCasi passati: %d. Casi falliti: %d.\n", $passed, $failed);

exit($failed === 0 ? 0 : 1);
