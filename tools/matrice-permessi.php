<?php
declare(strict_types=1);

/**
 * La matrice di chi ottiene che cosa: rotte per soggetto, permessi per ruolo, campi riservati per ruolo.
 *
 * Uso, dalla radice del repository:
 *   php tools/matrice-permessi.php
 *   php -S localhost:8080 -t app-target/public tools/server-locale.php
 *   php tools/matrice-permessi.php http://localhost:8080
 *
 * Senza indirizzo controlla solo che la dichiarazione in matrice-permessi.tsv sia completa; con un indirizzo esegue
 * ogni combinazione e confronta l'esito con quello dichiarato. La dichiarazione la scrive una persona, mai il comando.
 * Gli invii portano un campo che nessuno schema accetta, quindi non cambiano dati.
 *
 * Uscita: 0 tutto torna, 1 una combinazione non torna o manca, 2 indirizzo inutilizzabile, 3 database non locale,
 * 6 database muto.
 */

use Wf\Core\AppError;
use Wf\Core\ClassMap;
use Wf\Core\Router;
use Wf\Core\Routes;
use Wf\Data\Accounts;
use Wf\Data\Connection;
use Wf\Data\Database;
use Wf\Data\Goals;
use Wf\Data\Loans;
use Wf\Data\Memberships;
use Wf\Data\Recurring;
use Wf\Data\Repository;
use Wf\Data\Scenarios;
use Wf\Security\Encryption;
use Wf\Security\Fields;
use Wf\Security\FormGate;
use Wf\Security\Password;
use Wf\Security\Pepper;
use Wf\Security\Permissions;
use Wf\Security\Totp;

const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

/** I tre soggetti della dimensione delle rotte. */
const ANONYMOUS = 'anonymous';
const HOLDER = 'holder';
const STRANGER = 'stranger';
const SUBJECTS = [ANONYMOUS, HOLDER, STRANGER];

/** Gli esiti che una rotta può dare, come insieme chiuso. */
const SERVED = 'served';
const SIGN_IN = 'sign_in';
const ELSEWHERE = 'elsewhere';
const SESSION = 'session';
const ORIGIN = 'origin';
const ABSENT = 'absent';
const GONE = 'gone';
const METHOD = 'method';
const SCHEMA = 'schema';
const THROTTLED = 'throttled';

const ROUTE_OUTCOMES = [SERVED, SIGN_IN, ELSEWHERE, SESSION, ORIGIN, ABSENT, GONE, METHOD, SCHEMA, THROTTLED];

/** Gli esiti che una coppia di ruolo e permesso può dare. */
const GRANTED = 'granted';
const DENIED = 'denied';
const PERMISSION_OUTCOMES = [GRANTED, DENIED];

/** Gli esiti che una coppia di ruolo e campo riservato può dare. */
const VISIBLE = 'visible';
const HIDDEN = 'hidden';
const FIELD_OUTCOMES = [VISIBLE, HIDDEN];

/** Le tre specie di riga della dichiarazione. */
const ROUTE_ROW = 'route';
const PERMISSION_ROW = 'permission';
const FIELD_ROW = 'field';

/** Il soggetto della dimensione dei campi che non è un proprietario: un ospite nello spazio del titolare. */
const GUEST_SUBJECT = 'guest';

/** Il campo che nessuno schema dichiara, e che ferma ogni invio sulla validazione. */
const UNDECLARED_FIELD = 'wf_matrice_campo_non_previsto';

/** Il valore con cui si riempie il segmento variabile che non è un identificativo. */
const OPAQUE_SEGMENT = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

/**
 * La dichiarazione, letta riga per riga.
 *
 * @return array{routes: array<string, string>, permissions: array<string, string>, fields: array<string, string>, errors: list<string>}
 */
function declaration(string $path): array
{
    $routes = [];
    $permissions = [];
    $fields = [];
    $errors = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES);

    if ($lines === false) {
        return ['routes' => [], 'permissions' => [], 'fields' => [], 'errors' => ['la dichiarazione non si legge: ' . $path]];
    }

    foreach ($lines as $number => $line) {
        $text = trim($line);

        if ($text === '' || str_starts_with($text, '#')) {
            continue;
        }

        $columns = preg_split('/\s+/', $text) ?: [];
        $place = 'riga ' . ($number + 1);

        if ($columns[0] === ROUTE_ROW && count($columns) === 5) {
            [, $subject, $method, $path_, $outcome] = $columns;

            if (!in_array($subject, SUBJECTS, true)) {
                $errors[] = $place . ': soggetto sconosciuto ' . $subject;

                continue;
            }

            if (!in_array($outcome, ROUTE_OUTCOMES, true)) {
                $errors[] = $place . ': esito sconosciuto ' . $outcome;

                continue;
            }

            $key = routeKey($subject, $method, $path_);

            if (isset($routes[$key])) {
                $errors[] = $place . ': combinazione dichiarata due volte';

                continue;
            }

            $routes[$key] = $outcome;

            continue;
        }

        if ($columns[0] === PERMISSION_ROW && count($columns) === 4) {
            [, $role, $permission, $outcome] = $columns;

            if (!in_array($outcome, PERMISSION_OUTCOMES, true)) {
                $errors[] = $place . ': esito sconosciuto ' . $outcome;

                continue;
            }

            $key = $role . ' ' . $permission;

            if (isset($permissions[$key])) {
                $errors[] = $place . ': combinazione dichiarata due volte';

                continue;
            }

            $permissions[$key] = $outcome;

            continue;
        }

        if ($columns[0] === FIELD_ROW && count($columns) === 4) {
            [, $role, $field, $outcome] = $columns;

            if (!in_array($outcome, FIELD_OUTCOMES, true)) {
                $errors[] = $place . ': esito sconosciuto ' . $outcome;

                continue;
            }

            $key = $role . ' ' . $field;

            if (isset($fields[$key])) {
                $errors[] = $place . ': combinazione dichiarata due volte';

                continue;
            }

            $fields[$key] = $outcome;

            continue;
        }

        $errors[] = $place . ': riga fuori forma';
    }

    return ['routes' => $routes, 'permissions' => $permissions, 'fields' => $fields, 'errors' => $errors];
}

/**
 * Ogni coppia di ruolo e campo riservato, con l'esito che la tabella dei campi le dà.
 *
 * @return array<string, string> chiave verso esito atteso dalla tabella
 */
function modelFields(): array
{
    $pairs = [];

    foreach (Fields::resources() as $resource) {
        foreach (Fields::reserved($resource) as $field) {
            foreach (Permissions::roles() as $role) {
                $pairs[$role . ' ' . $resource . '.' . $field] = Fields::visible($resource, $role, $field) ? VISIBLE : HIDDEN;
            }
        }
    }

    ksort($pairs);

    return $pairs;
}

/** La chiave con cui una combinazione di soggetto e rotta si nomina. */
function routeKey(string $subject, string $method, string $path): string
{
    return $subject . ' ' . $method . ' ' . $path;
}

/**
 * Ogni permesso dichiarato dalla classe dei permessi, anche quelli che nessun ruolo porta.
 *
 * @return list<string>
 */
function modelPermissions(): array
{
    $names = [];

    foreach ((new ReflectionClass(Permissions::class))->getConstants() as $value) {
        if (is_string($value) && str_contains($value, '.')) {
            $names[$value] = true;
        }
    }

    $found = array_keys($names);
    sort($found);

    return $found;
}

/**
 * Una richiesta da un'origine scelta, con il proprio barattolo di cookie.
 *
 * @param array<string, string> $headers
 * @param array<string, string> $cookies il barattolo, aggiornato sul posto
 * @return array{status: int, location: string, body: string, error: ?string}
 */
function request(
    string $url,
    string $method,
    array $headers,
    ?string $body,
    string $source,
    array &$cookies
): array {
    if ($cookies !== []) {
        $pairs = [];

        foreach ($cookies as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        $headers['Cookie'] = implode('; ', $pairs);
    }

    // Un browser dichiara da quale sito parte l'invio, e il prodotto rifiuta chi non lo dice.
    $parts = (array) parse_url($url);
    $headers += ['Origin' => $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')];

    $lines = ["Connection: close"];

    foreach ($headers as $name => $value) {
        $lines[] = $name . ': ' . $value;
    }

    if ($body !== null) {
        $lines[] = 'Content-Type: application/x-www-form-urlencoded';
        $lines[] = 'Content-Length: ' . strlen($body);
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $lines) . "\r\n",
            'content' => $body ?? '',
            'protocol_version' => 1.1,
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 20,
            'user_agent' => 'Klyra matrice',
        ],
        'socket' => ['bindto' => $source . ':0'],
    ]);

    $reason = null;
    set_error_handler(static function (int $code, string $text) use (&$reason): bool {
        $reason = $text;

        return true;
    });
    $received = file_get_contents($url, false, $context);
    $head = $http_response_header ?? [];
    restore_error_handler();

    if ($received === false) {
        return ['status' => 0, 'location' => '', 'body' => '', 'error' => $reason ?? 'nessuna risposta'];
    }

    $status = 0;
    $location = '';

    foreach ($head as $line) {
        if (preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $line, $found) === 1) {
            $status = (int) $found[1];

            continue;
        }

        $lower = strtolower($line);

        if (str_starts_with($lower, 'location:')) {
            $location = trim(substr($line, strlen('location:')));

            continue;
        }

        if (str_starts_with($lower, 'set-cookie:')) {
            $piece = trim(explode(';', substr($line, strlen('set-cookie:')), 2)[0]);
            $split = strpos($piece, '=');

            if ($split === false) {
                continue;
            }

            $name = trim(substr($piece, 0, $split));
            $value = substr($piece, $split + 1);

            if ($value === '') {
                unset($cookies[$name]);

                continue;
            }

            $cookies[$name] = $value;
        }
    }

    return ['status' => $status, 'location' => $location, 'body' => $received, 'error' => null];
}

/** L'esito osservato nell'insieme chiuso: un 303 verso l'accesso è un rifiuto, altrove è servito. */
function outcomeOf(int $status, string $location): string
{
    if ($status >= 200 && $status < 300) {
        return SERVED;
    }

    return match ($status) {
        303, 302 => str_starts_with($location, Routes::SIGN_IN . '?' . Routes::DESTINATION . '=')
            ? SIGN_IN
            : ELSEWHERE,
        401 => SESSION,
        403 => ORIGIN,
        404 => ABSENT,
        410 => GONE,
        405 => METHOD,
        422 => SCHEMA,
        429 => THROTTLED,
        default => 'stato_' . $status,
    };
}

/** Il primo valore della prova di provenienza che una pagina porta con sé. */
function tokenIn(string $body): ?string
{
    $pattern = '#<input\b[^>]*\bname="' . preg_quote(Wf\Security\Csrf::FIELD, '#') . '"[^>]*\bvalue="([0-9a-f]{64})"#i';

    return preg_match($pattern, $body, $found) === 1 ? $found[1] : null;
}

/** Il marcatore temporale che un modulo pubblico porta con sé. */
function stampIn(string $body): string
{
    $pattern = '#<input\b[^>]*\bname="' . preg_quote(FormGate::STAMP_FIELD, '#') . '"[^>]*\bvalue="([^"]*)"#i';

    return preg_match($pattern, $body, $found) === 1 ? $found[1] : '';
}

/** Accende il secondo fattore su un conto di comodo e restituisce il segreto dei codici. */
function armSecondFactor(PDO $pdo, int $userId, string $key): string
{
    $secret = Totp::newSecret();

    $arm = $pdo->prepare(
        'UPDATE wf_users SET totp_secret = ?, totp_confirmed_at = NOW(), totp_last_step = NULL WHERE id = ?',
    );
    $arm->execute([(new Encryption($key))->protect($secret, Encryption::SECOND_FACTOR), $userId]);

    return $secret;
}

/** Un'origine dell'anello di ritorno sorteggiata, con un conteggio vuoto. */
function freshOrigin(): string
{
    return sprintf('127.%d.%d.%d', random_int(1, 254), random_int(0, 255), random_int(1, 254));
}

// La dichiarazione e la sua completezza: senza rete né database.

$repositoryRoot = dirname(__DIR__);
$appRoot = $repositoryRoot . '/app-target';
$base = null;

foreach (array_slice($argv, 1) as $argument) {
    if (!str_starts_with($argument, '--')) {
        $base = rtrim($argument, '/');
    }
}

require $appRoot . '/src/Core/ClassMap.php';
ClassMap::register($appRoot . '/src');

$declared = declaration(__DIR__ . '/matrice-permessi.tsv');
$complaints = $declared['errors'];

// La tabella si legge nella forma più larga: ogni rotta possibile deve avere il suo esito.
$everyRoute = Routes::table(Wf\Core\RouteSwitches::standard()->with(Wf\Core\RouteFeature::Registrations, Wf\Core\RouteFeature::Library));

foreach ($everyRoute as $route) {
    foreach (SUBJECTS as $subject) {
        $key = routeKey($subject, (string) $route['method'], (string) $route['path']);

        if (!isset($declared['routes'][$key])) {
            $complaints[] = 'senza esito atteso: ' . $key;
        }
    }
}

$known = [];

foreach ($everyRoute as $route) {
    foreach (SUBJECTS as $subject) {
        $known[routeKey($subject, (string) $route['method'], (string) $route['path'])] = true;
    }
}

foreach (array_keys($declared['routes']) as $key) {
    if (!isset($known[$key])) {
        $complaints[] = 'dichiarata ma non in tabella: ' . $key;
    }
}

$permissions = modelPermissions();
$expectedPairs = [];

foreach (Permissions::roles() as $role) {
    foreach ($permissions as $permission) {
        $pair = $role . ' ' . $permission;
        $expectedPairs[$pair] = true;

        if (!isset($declared['permissions'][$pair])) {
            $complaints[] = 'senza esito atteso: ' . $pair;
        }
    }
}

foreach (array_keys($declared['permissions']) as $pair) {
    if (!isset($expectedPairs[$pair])) {
        $complaints[] = 'dichiarata ma non nel modello: ' . $pair;
    }
}

// Ogni coppia dei campi riservati ha la sua riga, e la riga dice quello che dice la tabella.
$modelFields = modelFields();

foreach ($modelFields as $pair => $outcome) {
    if (!isset($declared['fields'][$pair])) {
        $complaints[] = 'senza esito atteso: ' . $pair;
    } elseif ($declared['fields'][$pair] !== $outcome) {
        $complaints[] = 'dichiarata ' . $declared['fields'][$pair] . ' ma la tabella dei campi dice ' . $outcome . ': ' . $pair;
    }
}

foreach (array_keys($declared['fields']) as $pair) {
    if (!isset($modelFields[$pair])) {
        $complaints[] = 'dichiarata ma non nella tabella dei campi: ' . $pair;
    }
}

printf(
    "Dichiarazione: %d rotte per %d soggetti, %d ruoli per %d permessi, %d coppie di ruolo e campo riservato.\n",
    count($everyRoute),
    count(SUBJECTS),
    count(Permissions::roles()),
    count($permissions),
    count($modelFields),
);

if ($complaints !== []) {
    echo "\nLa dichiarazione non copre la tabella delle rotte e il modello dei permessi:\n";

    foreach ($complaints as $complaint) {
        echo '  ' . $complaint . "\n";
    }

    printf("\nCombinazioni senza esito atteso o di troppo: %d.\n", count($complaints));

    exit(1);
}

echo "Ogni combinazione ha il suo esito atteso.\n";

if ($base === null) {
    echo "Nessun indirizzo di base: le combinazioni non sono state eseguite.\n";

    exit(0);
}

// L'esecuzione: servono l'applicazione servita in locale e la sandbox.

$host = parse_url($base, PHP_URL_HOST);

if (!is_string($host) || ($host !== 'localhost' && !str_starts_with($host, '127.'))) {
    fwrite(STDERR, sprintf(
        "\nL'indirizzo di base deve stare nell'anello di ritorno, e %s non ci sta.\n"
        . "I tre soggetti si distinguono scegliendo l'indirizzo da cui la richiesta parte,\n"
        . "e questo comando fa nascere due conti di comodo nel database che l'applicazione\n"
        . "legge: nessuna delle due cose ha senso fuori da una sandbox.\n",
        $host === false || $host === null ? $base : $host,
    ));

    exit(2);
}

/** @var array<string, mixed> $config */
$config = require $appRoot . '/config/config.php';
$databaseHost = (string) $config['db.host'];

if (!in_array($databaseHost, LOCAL_HOSTS, true)) {
    fwrite(STDERR, "\nRIFIUTATO: '" . $databaseHost . "' non è un host locale.\n");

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
    fwrite(STDERR, "\n" . $failure->getMessage() . "\n");

    exit(6);
}

// Le rotte spente dalla configurazione restano dichiarate e si nominano alla fine.
$servedRoutes = Routes::table(Wf\Core\RouteSwitches::standard()->with(...array_values(array_filter([((bool) $config['app.open_registrations']) ? Wf\Core\RouteFeature::Registrations : null, ((bool) $config['app.development']) ? Wf\Core\RouteFeature::Library : null]))));

$cost = Password::cost(
    (int) $config['security.argon2_memory_kib'],
    (int) $config['security.argon2_iterations'],
    (int) $config['security.argon2_parallelism'],
);
$pepe = Pepper::fromValues(
    (string) $config['security.password_pepper'],
    (string) $config['security.password_pepper_previous'],
);

$tag = bin2hex(random_bytes(4));
$secret = 'matrice-' . bin2hex(random_bytes(16));
$owners = [];

/** Fa nascere un conto che può entrare davvero, e restituisce il suo identificativo. */
$makeAccount = static function (Connection $pdo, string $name, string $email, string $hash): int {
    $insert = $pdo->prepare(
        'INSERT INTO wf_users (username, name, email, password_hash, active, email_verified_at)'
        . ' VALUES (?, ?, ?, ?, 1, NOW())',
    );
    $insert->execute([$name, $name, $email, $hash]);
    $id = (int) $pdo->lastInsertId();

    $space = Memberships::found($pdo, $id, $name);

    $settings = $pdo->prepare('INSERT INTO wf_settings (workspace_id) VALUES (?)');
    $settings->execute([$space]);

    return $id;
};

$passed = 0;
$failed = 0;
$skipped = 0;
$problems = [];
$fatal = null;

// I conti di comodo si tolgono comunque vada: qui dentro niente termina il processo.
try {
    $hash = Password::hash($secret, $cost, $pepe);
    $owners[HOLDER] = $makeAccount($pdo, 'Matrice titolare ' . $tag, 'matrice-a-' . $tag . '@prova.invalid', $hash);
    $owners[STRANGER] = $makeAccount($pdo, 'Matrice estraneo ' . $tag, 'matrice-b-' . $tag . '@prova.invalid', $hash);

    $encryptionKey = (string) $config['security.encryption_key'];
    $factorSecrets = [
        HOLDER => armSecondFactor($pdo, $owners[HOLDER], $encryptionKey),
        STRANGER => armSecondFactor($pdo, $owners[STRANGER], $encryptionKey),
    ];

    // L'ospite sta nello spazio del titolare in sola lettura, come chi ha accettato un invito.
    $guestInsert = $pdo->prepare(
        'INSERT INTO wf_users (username, name, email, password_hash, active, email_verified_at)'
        . ' VALUES (?, ?, ?, ?, 1, NOW())',
    );
    $guestName = 'Matrice ospite ' . $tag;
    $guestInsert->execute([$guestName, $guestName, 'matrice-c-' . $tag . '@prova.invalid', $hash]);
    $guestId = (int) $pdo->lastInsertId();
    $factorSecrets[GUEST_SUBJECT] = armSecondFactor($pdo, $guestId, $encryptionKey);

    // Una riga del titolare per ogni entità che una rotta mostra per identificativo.
    $holder = $owners[HOLDER];
    $inside = Memberships::lookup($pdo, $holder, time());

    if ($inside === null) {
        throw new RuntimeException('Il titolare di prova non appartiene a nessuno spazio.');
    }

    $pdo->prepare('INSERT INTO wf_memberships (workspace_id, user_id, role) VALUES (?, ?, ?)')
        ->execute([$inside->workspaceId, $guestId, Permissions::GUEST]);

    $accountId = (new Accounts($pdo, $inside))
        ->create(['name' => 'Conto della matrice', 'type' => 'checking', 'liquid' => 1, 'currency' => 'EUR', 'balanceCents' => 150000, 'position' => 1]);
    $goalId = (new Goals($pdo, $inside))
        ->create('Obiettivo della matrice', 500000, null, $accountId);
    $scenarioId = (new Scenarios($pdo, $inside))
        ->create('Scenario della matrice', []);
    $loanId = (new Loans($pdo, $inside))
        ->create(['name' => 'Finanziamento della matrice', 'principalCents' => 1000000, 'rateBp' => 350, 'termMonths' => 60, 'feesCents' => 0, 'startsOn' => null]);
    $movementId = (new Recurring($pdo, $inside))
        ->create(['name' => 'Movimento della matrice', 'amountCents' => 90000, 'validFrom' => date('Y-m-d'), 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 1, 'accountId' => $accountId]);

    // La nota del movimento è il campo riservato da cercare nella risposta.
    $noteMarker = 'Nota riservata della matrice ' . $tag;
    $notedMovementId = (new Recurring($pdo, $inside))->create(
        ['name' => 'Movimento annotato della matrice', 'amountCents' => 12000, 'validFrom' => date('Y-m-d'), 'direction' => 'out', 'frequency' => 'monthly', 'categoryCode' => 'home', 'essential' => 0, 'accountId' => $accountId, 'chargeDay' => null, 'chargeMonth' => null, 'startsOn' => null, 'endsOn' => null, 'sealedNotes' => (new Encryption($encryptionKey))->protect($noteMarker, Encryption::NOTES)],
    );

    // Titolare ed estraneo chiedono lo stesso identificativo.
    $segments = [
        Routes::ACCOUNT => (string) $accountId,
        Routes::GOAL => (string) $goalId,
        Routes::SCENARIO => (string) $scenarioId,
        Routes::LOAN => (string) $loanId,
        Routes::MOVEMENT => (string) $movementId,
    ];

    $origins = [];
    $jars = [];
    $tokens = [];

    foreach ([...SUBJECTS, GUEST_SUBJECT] as $subject) {
        $origins[$subject] = freshOrigin();
        $jars[$subject] = [];
        $tokens[$subject] = null;
    }

    /** La prova di provenienza che questo soggetto può presentare, presa da una pagina che gliene dà una. */
    $harvestToken = static function (string $subject) use ($base, &$jars, $origins): ?string {
        foreach ([Routes::SIGN_IN, Routes::HOME, Routes::PROFILE] as $page) {
            $answer = request($base . $page, 'GET', [], null, $origins[$subject], $jars[$subject]);
            $token = tokenIn($answer['body']);

            if ($token !== null) {
                return $token;
            }
        }

        return null;
    };

    // L'anonimo prende prima il suo tagliando, senza il quale ogni rotta aperta lo rifiuterebbe.
    $tokens[ANONYMOUS] = $harvestToken(ANONYMOUS);

    /** Fa entrare un soggetto con le credenziali del conto che gli tocca. */
    $signIn = static function (string $subject, string $email) use ($base, &$jars, $origins, $secret, $factorSecrets): ?string {
        $form = request($base . Routes::SIGN_IN, 'GET', [], null, $origins[$subject], $jars[$subject]);
        $token = tokenIn($form['body']);

        if ($token === null) {
            return 'il modulo di accesso non porta la prova di provenienza';
        }

        $fields = [];

        if (preg_match_all('#<input\b[^>]*>#i', $form['body'], $inputs) !== false) {
            foreach ($inputs[0] as $input) {
                if (preg_match('#\bname="([^"]*)"#i', $input, $name) !== 1) {
                    continue;
                }

                $type = preg_match('#\btype="([^"]*)"#i', $input, $found) === 1 ? strtolower($found[1]) : 'text';
                $fields[$type] = html_entity_decode($name[1], ENT_QUOTES, 'UTF-8');
            }
        }

        if (!isset($fields['email'], $fields['password'])) {
            return "il modulo di accesso non porta i campi dell'indirizzo e della password";
        }

        $body = http_build_query([
            Wf\Security\Csrf::FIELD => $token,
            FormGate::STAMP_FIELD => stampIn($form['body']),
            $fields['email'] => $email,
            $fields['password'] => $secret,
        ]);

        $answer = request($base . Routes::SIGN_IN, 'POST', [], $body, $origins[$subject], $jars[$subject]);

        if ($answer['status'] !== 303) {
            return 'accesso rifiutato con stato ' . $answer['status'];
        }

        $challenge = request($base . Routes::SECOND_FACTOR, 'GET', [], null, $origins[$subject], $jars[$subject]);
        $codeToken = tokenIn($challenge['body']);

        if ($codeToken === null) {
            return 'la schermata del codice non porta la prova di provenienza';
        }

        $verified = request($base . Routes::SECOND_FACTOR, 'POST', [], http_build_query([
            Wf\Security\Csrf::FIELD => $codeToken,
            Wf\Http\Login::CODE_FIELD => (string) Totp::codeAt($factorSecrets[$subject], Totp::stepAt(time())),
        ]), $origins[$subject], $jars[$subject]);

        if ($verified['status'] !== 303) {
            return 'secondo fattore rifiutato con stato ' . $verified['status'];
        }

        return null;
    };

    foreach ([HOLDER => 'a', STRANGER => 'b', GUEST_SUBJECT => 'c'] as $subject => $letter) {
        $refusal = $signIn($subject, 'matrice-' . $letter . '-' . $tag . '@prova.invalid');

        if ($refusal !== null) {
            throw new RuntimeException('il soggetto ' . $subject . ' non è entrato: ' . $refusal);
        }

        $tokens[$subject] = $harvestToken($subject);
    }

    // Si azzerano solo i secchielli nati da questa corsa: quelli degli altri restano.
    $ownPrints = [];

    foreach ($origins as $origin) {
        $ownPrints[] = Wf\Security\Fingerprint::of($origin, Wf\Security\Fingerprint::ORIGIN, $encryptionKey);
        $network = Wf\Core\Inbound::network($origin);

        if ($network !== '') {
            $ownPrints[] = Wf\Security\Fingerprint::of($network, Wf\Security\Fingerprint::NETWORK, $encryptionKey);
        }
    }

    foreach ([$owners[HOLDER], $owners[STRANGER], $guestId] as $userId) {
        $ownPrints[] = Wf\Security\Fingerprint::of((string) $userId, Wf\Security\Fingerprint::USER, $encryptionKey);
    }

    foreach (['a', 'b', 'c'] as $letter) {
        $ownPrints[] = Wf\Security\Fingerprint::of(
            'matrice-' . $letter . '-' . $tag . '@prova.invalid',
            Wf\Security\Fingerprint::IDENTITY,
            $encryptionKey,
        );
    }

    $forget = $pdo->prepare(
        'DELETE FROM wf_attempts WHERE ' . implode(' OR ', array_fill(0, count($ownPrints), 'bucket_key LIKE ?')),
    );

    foreach ($ownPrints as $position => $print) {
        $forget->bindValue($position + 1, '%:' . $print);
    }

    printf("\nMatrice eseguita su %s\n", $base);
    printf(
        "Rotte servite da questa configurazione: %d su %d dichiarate.\n\n",
        count($servedRoutes),
        count($everyRoute),
    );

    // La dimensione delle rotte.

    $servedKeys = [];

    foreach ($servedRoutes as $route) {
        $servedKeys[(string) $route['method'] . ' ' . (string) $route['path']] = true;
    }

    foreach ($everyRoute as $route) {
        $method = (string) $route['method'];
        $path = (string) $route['path'];

        if (!isset($servedKeys[$method . ' ' . $path])) {
            $skipped += count(SUBJECTS);

            continue;
        }

        foreach (SUBJECTS as $subject) {
            $segment = $segments[$path] ?? OPAQUE_SEGMENT;
            $url = $base . Router::link($route, $segment);
            $headers = [];
            $body = null;

            if ($method === 'POST') {
                // Chi è entrato si guarda senza pagine pubbliche aperte: il loro tagliando vorrebbe la sua prova, non quella della sessione.
                if ($subject !== ANONYMOUS) {
                    unset($jars[$subject][Wf\Security\FormTicket::NAME]);
                }

                $token = $tokens[$subject];

                if ($token !== null) {
                    $headers['X-CSRF-Token'] = $token;
                }

                $body = http_build_query([UNDECLARED_FIELD => 'x']);
            }

            // La frequenza si azzera a ogni richiesta: le rotte contate insieme sono più del tetto.
            $forget->execute();

            $answer = request($url, $method, $headers, $body, $origins[$subject], $jars[$subject]);

            if ($answer['error'] !== null) {
                $failed++;
                $problems[] = sprintf('%s %s %s: %s', $subject, $method, $path, $answer['error']);

                continue;
            }

            $observed = outcomeOf($answer['status'], $answer['location']);
            $expected = $declared['routes'][routeKey($subject, $method, $path)];

            if ($observed === $expected) {
                $passed++;

                continue;
            }

            $failed++;
            $problems[] = sprintf(
                '%-9s %-4s %-28s atteso %-10s osservato %s (%d %s)',
                $subject,
                $method,
                $path,
                $expected,
                $observed,
                $answer['status'],
                $answer['location'],
            );
        }
    }

    // La dimensione dei permessi, sul deposito vero con un metodo che chiede solo il permesso.

    foreach (Permissions::roles() as $role) {
        $gate = new class ($pdo, $owners[HOLDER], $role) extends Repository {
            /** Chiede un permesso e nient'altro. */
            public function ask(string $permission): void
            {
                $this->permit($permission);
            }
        };

        foreach ($permissions as $permission) {
            $observed = GRANTED;

            try {
                $gate->ask($permission);
            } catch (Wf\Core\PermissionError $raised) {
                // Vale come no solo il rifiuto del permesso; ogni altro guasto ferma la corsa.
                $observed = DENIED;
            }

            $expected = $declared['permissions'][$role . ' ' . $permission];

            if ($observed === $expected) {
                $passed++;

                continue;
            }

            $failed++;
            $problems[] = sprintf('%-9s %-18s atteso %-8s osservato %s', $role, $permission, $expected, $observed);
        }
    }

    // La dimensione dei campi riservati: la stessa pagina per ogni ruolo, con il valore cercato nel testo.

    $fieldPages = [
        Fields::MOVEMENTS . '.' . Fields::MOVEMENT_NOTES => [
            'path' => Routes::MOVEMENTS . '/' . $notedMovementId,
            'marker' => $noteMarker,
        ],
        Fields::MEMBERS . '.' . Fields::MEMBER_EMAIL => [
            'path' => Routes::MEMBERS,
            'marker' => 'matrice-a-' . $tag . '@prova.invalid',
        ],
    ];
    $subjectOf = [Permissions::OWNER => HOLDER, Permissions::DEPUTY => GUEST_SUBJECT, Permissions::GUEST => GUEST_SUBJECT];
    $placed = $pdo->prepare('UPDATE wf_memberships SET role = ?, role_expires_at = ? WHERE user_id = ?');

    foreach ($modelFields as $pair => $unused) {
        [$role, $field] = explode(' ', $pair, 2);
        $page = $fieldPages[$field] ?? null;
        $subject = $subjectOf[$role] ?? null;

        if ($page === null || $subject === null) {
            $failed++;
            $problems[] = 'campo senza pagina o ruolo senza soggetto: ' . $pair;

            continue;
        }

        if ($subject === GUEST_SUBJECT) {
            $placed->execute($role === Permissions::DEPUTY
                ? [Permissions::OWNER, date('Y-m-d H:i:s', time() + 86400), $guestId]
                : [$role, null, $guestId]);
        }

        $forget->execute();
        $answer = request($base . $page['path'], 'GET', [], null, $origins[$subject], $jars[$subject]);

        if ($answer['error'] !== null || $answer['status'] !== 200) {
            $failed++;
            $problems[] = sprintf('%-9s %-24s la pagina %s ha risposto %s', $role, $field, $page['path'], $answer['error'] ?? (string) $answer['status']);

            continue;
        }

        // Un indirizzo può andare a capo dopo la chiocciola: si cerca nel testo come si legge, senza i punti in cui si spezza.
        $observed = str_contains(str_replace('<wbr>', '', $answer['body']), $page['marker']) ? VISIBLE : HIDDEN;
        $expected = $declared['fields'][$pair];

        if ($observed === $expected) {
            $passed++;

            continue;
        }

        $failed++;
        $problems[] = sprintf('%-9s %-24s atteso %-8s osservato %s', $role, $field, $expected, $observed);
    }
} catch (Throwable $raised) {
    $fatal = $raised->getMessage();
} finally {
    // L'ospite esce per primo: non possiede spazi.
    if (isset($guestId)) {
        $sweep = $pdo->prepare('DELETE FROM wf_memberships WHERE user_id = ?');
        $sweep->execute([$guestId]);

        foreach (['wf_tokens', 'wf_known_contexts', 'wf_recovery_codes', 'wf_sessions', 'wf_events'] as $table) {
            $sweep = $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id = ?');
            $sweep->execute([$guestId]);
        }

        // La coda della posta si svuota per indirizzo, finché il conto esiste.
        $sweep = $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient IN (SELECT email FROM wf_users WHERE id = ?)');
        $sweep->execute([$guestId]);

        $sweep = $pdo->prepare('DELETE FROM wf_users WHERE id = ?');
        $sweep->execute([$guestId]);
    }

    foreach ($owners as $id) {
        // Uno spazio si svuota nell'ordine delle sue chiavi, come fa il prodotto, e solo dopo si toglie.
        $held = $pdo->prepare('SELECT workspace_id FROM wf_memberships WHERE user_id = ?');
        $held->execute([$id]);
        $spaces = array_map(intval(...), $held->fetchAll(PDO::FETCH_COLUMN));
        Memberships::emptySpaces($pdo, $spaces);

        foreach ($spaces as $space) {
            $sweep = $pdo->prepare('DELETE FROM wf_workspaces WHERE id = ?');
            $sweep->execute([$space]);
        }

        foreach ([
            'wf_operations',
            'wf_tokens',
            'wf_consents',
            'wf_known_contexts',
            'wf_recovery_codes',
            'wf_sessions',
            'wf_events',
        ] as $table) {
            $sweep = $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id = ?');
            $sweep->execute([$id]);
        }

        // La coda della posta si svuota per indirizzo, finché il conto esiste.
        $sweep = $pdo->prepare('DELETE FROM wf_mail_queue WHERE recipient IN (SELECT email FROM wf_users WHERE id = ?)');
        $sweep->execute([$id]);

        $sweep = $pdo->prepare('DELETE FROM wf_users WHERE id = ?');
        $sweep->execute([$id]);
    }
}

if ($fatal !== null) {
    fwrite(STDERR, "\nLa matrice non è stata eseguita: " . $fatal . "\n");

    exit(1);
}

foreach ($problems as $problem) {
    echo '  [FALLITO] ' . $problem . "\n";
}

if ($problems !== []) {
    echo "\n";
}

printf("Combinazioni passate: %d. Fallite: %d. Fuori configurazione: %d.\n", $passed, $failed, $skipped);

exit($failed === 0 ? 0 : 1);
