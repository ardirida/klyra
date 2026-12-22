<?php
declare(strict_types=1);

/**
 * Il client dei flussi: esercita l'applicazione servita come un browser, senza browser, per il terzo piano delle prove.
 *
 * Variabili d'ambiente:
 *   WF_FLUSSO_URL      l'indirizzo dell'applicazione servita; senza, nessun flusso si registra
 *   WF_FLUSSO_DSN      il database usa e getta dell'applicazione servita, con un'identità che legge la coda
 *   WF_FLUSSO_UTENTE   della posta; mai la sandbox condivisa e mai la produzione
 *   WF_FLUSSO_PAROLA
 *   WF_FLUSSO_DOMINIO  il dominio degli indirizzi di prova, che deve ricevere posta; di solito flusso.localhost
 *   WF_FLUSSO_SEGRETO  il segreto dell'innesco, per le attività periodiche
 *   WF_FLUSSO_CHIAVE   la chiave di cifratura (security.encryption_key), per leggere i corpi in coda
 *
 * L'applicazione va servita con le registrazioni aperte, l'host dell'indirizzo ammesso, la macchina di prova fra i proxy
 * ammessi (ogni client manda un suo X-Forwarded-For) e la posta scritta su file, per esempio con
 * php -d sendmail_path='tee -a var/tmp/posta-flussi' -S ... Ogni flusso crea le sue persone.
 */

use Wf\Core\Routes;
use Wf\Http\Login;
use Wf\Http\Registration;
use Wf\Http\SecondFactorSetup;
use Wf\Http\Verification;
use Wf\Security\Csrf;
use Wf\Security\FormGate;
use Wf\Security\ProofOfWork;
use Wf\Security\SessionCookie;
use Wf\Security\Totp;

/** Una persona di prova: apre pagine, invia moduli, tiene i suoi cookie e legge la posta che le arriva. */
final class FlowClient
{
    public const URL = 'WF_FLUSSO_URL';
    public const DSN = 'WF_FLUSSO_DSN';
    public const USER = 'WF_FLUSSO_UTENTE';
    public const PASSWORD = 'WF_FLUSSO_PAROLA';
    public const KEY = 'WF_FLUSSO_CHIAVE';
    public const DOMAIN = 'WF_FLUSSO_DOMINIO';
    public const TRIGGER_SECRET = 'WF_FLUSSO_SEGRETO';

    /** Il dominio degli indirizzi di prova, se l'ambiente non ne dichiara uno. */
    public const DEFAULT_DOMAIN = 'flusso.localhost';

    /** I secondi in più sul minimo della trappola dei moduli pubblici: il marcatore conta secondi interi. */
    private const GATE_MARGIN_SECONDS = 1;

    /** Oltre questi tentativi la prova di lavoro è un difetto. */
    private const MAX_WORK = 1 << 24;

    /** Il separatore fra valore sorteggiato e soluzione, come nel browser. */
    private const WORK_JOIN = ':';

    /** @var array<string, string> */
    private array $cookies = [];

    /** L'indirizzo da cui il client dice di arrivare, sorteggiato nella rete per le prove (RFC 2544). */
    private readonly string $client;

    private ?PDO $database = null;

    /**
     * Riceve l'indirizzo dell'applicazione e il dominio delle persone di prova, e sorteggia un indirizzo di rete
     * finto.
     */
    private function __construct(
        private readonly string $origin,
        private readonly string $prefix,
        private readonly string $domain,
    ) {
        $this->client = '198.18.' . random_int(0, 255) . '.' . random_int(1, 254);
    }

    /** Il client descritto dall'ambiente, oppure null. */
    public static function fromEnvironment(): ?self
    {
        $base = (string) getenv(self::URL);

        if ($base === '') {
            return null;
        }

        $parts = parse_url(rtrim($base, '/'));

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException(self::URL . ' non è un indirizzo: ' . $base . '.');
        }

        $domain = (string) getenv(self::DOMAIN);

        return new self(
            $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''),
            $parts['path'] ?? '',
            $domain === '' ? self::DEFAULT_DOMAIN : $domain,
        );
    }

    /** Un altro browser verso la stessa applicazione, da un altro indirizzo e senza cookie in comune. */
    public function stranger(): self
    {
        return new self($this->origin, $this->prefix, $this->domain);
    }

    /** Un indirizzo di posta mai usato. */
    public function address(string $label): string
    {
        return $label . '-' . bin2hex(random_bytes(6)) . '@' . $this->domain;
    }

    /**
     * Apre una pagina.
     *
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function get(string $target, array $headers = []): array
    {
        return $this->send('GET', $target, null, $headers);
    }

    /**
     * Un invio di modulo, che come nel browser dichiara da quale origine parte.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function post(string $target, array $fields, array $headers = []): array
    {
        return $this->send('POST', $target, http_build_query($fields), $headers + [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Origin' => $this->origin,
        ]);
    }

    /**
     * Una richiesta, senza seguire la redirezione.
     *
     * @param string                $target un percorso di rotta, oppure un indirizzo intero
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function send(string $method, string $target, ?string $body = null, array $headers = []): array
    {
        $lines = ['User-Agent: klyra-flusso/1'];

        if (!isset($headers['Accept'])) {
            $lines[] = 'Accept: text/html';
        }

        if (!isset($headers['X-Forwarded-For'])) {
            $lines[] = 'X-Forwarded-For: ' . $this->client;
        }

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        if ($this->cookies !== []) {
            $pairs = [];

            foreach ($this->cookies as $name => $value) {
                $pairs[] = $name . '=' . $value;
            }

            $lines[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $url = preg_match('#^https?://#', $target) === 1 ? $target : $this->origin . $this->prefix . $target;
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $lines),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30.0,
        ]]);

        http_clear_last_response_headers();
        $received = @file_get_contents($url, false, $context);
        $raw = http_get_last_response_headers() ?? [];

        if ($received === false || $raw === []) {
            throw new RuntimeException('Nessuna risposta da ' . $method . ' ' . $url . '.');
        }

        $status = 0;
        $answered = [];

        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $found) === 1) {
                $status = (int) $found[1];
                $answered = [];

                continue;
            }

            $cut = strpos($line, ':');

            if ($cut !== false) {
                $answered[strtolower(trim(substr($line, 0, $cut)))][] = trim(substr($line, $cut + 1));
            }
        }

        foreach ($answered['set-cookie'] ?? [] as $cookie) {
            $this->remember($cookie);
        }

        return [
            'status' => $status,
            'headers' => $answered,
            'body' => $received,
            'location' => $answered['location'][0] ?? null,
        ];
    }

    /**
     * Segue le redirezioni come il browser dopo un invio riuscito.
     *
     * @param array{status: int, headers: array<string, list<string>>, body: string, location: ?string} $response
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function follow(array $response, int $hops = 5): array
    {
        while ($hops-- > 0 && in_array($response['status'], [301, 302, 303, 307, 308], true) && $response['location'] !== null) {
            $response = $this->get($this->absolute($response['location']));
        }

        return $response;
    }

    /** Il percorso di rotta di un indirizzo, senza cartella di montaggio e stringa di ricerca. */
    public function routeOf(?string $location): ?string
    {
        if ($location === null) {
            return null;
        }

        $path = (string) parse_url($location, PHP_URL_PATH);

        return $this->prefix !== '' && str_starts_with($path, $this->prefix) ? substr($path, strlen($this->prefix)) : $path;
    }

    /** Il valore di un parametro della stringa di ricerca. */
    public function queryOf(?string $location, string $name): ?string
    {
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        $value = $query[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Il corpo di una risposta letto come oggetto, null se non lo è.
     *
     * @param array{status: int, headers: array<string, list<string>>, body: string, location: ?string} $response
     * @return array<string, mixed>|null
     */
    public static function json(array $response): ?array
    {
        $decoded = json_decode($response['body'], true);

        return is_array($decoded) ? $decoded : null;
    }

    /** Il valore di un cookie, oppure null. */
    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    /** Mette nel browser un cookie scelto da chi prova. */
    public function plant(string $name, string $value): void
    {
        $this->cookies[$name] = $value;
    }

    /**
     * I campi che il browser manderebbe con il modulo verso quel percorso: nascosti, caselle accese, voci scelte.
     *
     * @return array<string, string>
     */
    public function fields(string $html, string $route, string $method = 'post'): array
    {
        $document = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);

        foreach ($document->querySelectorAll('form') as $form) {
            $action = (string) parse_url((string) $form->getAttribute('action'), PHP_URL_PATH);

            if ($action !== $this->prefix . $route || strtolower($form->getAttribute('method') ?? 'get') !== $method) {
                continue;
            }

            $fields = [];

            foreach ($form->querySelectorAll('input, select, textarea') as $control) {
                $name = (string) $control->getAttribute('name');

                if ($name === '' || $control->hasAttribute('disabled')) {
                    continue;
                }

                if ($control->localName === 'input') {
                    $type = strtolower($control->getAttribute('type') ?? 'text');

                    if (in_array($type, ['submit', 'button', 'image', 'reset', 'file'], true)) {
                        continue;
                    }

                    if (in_array($type, ['checkbox', 'radio'], true) && !$control->hasAttribute('checked')) {
                        continue;
                    }

                    $fields[$name] = $control->getAttribute('value') ?? (in_array($type, ['checkbox', 'radio'], true) ? 'on' : '');

                    continue;
                }

                if ($control->localName === 'select') {
                    $chosen = null;

                    foreach ($control->querySelectorAll('option') as $option) {
                        if ($chosen === null || $option->hasAttribute('selected')) {
                            $chosen = $option->getAttribute('value') ?? trim($option->textContent);
                        }
                    }

                    $fields[$name] = $chosen ?? '';

                    continue;
                }

                $fields[$name] = $control->textContent;
            }

            return $fields;
        }

        throw new RuntimeException('Nessun modulo ' . strtoupper($method) . ' verso ' . $route . ' nella pagina.');
    }

    /**
     * I valori di un elenco a scelta, nell'ordine della pagina, senza la voce vuota.
     *
     * @return list<string>
     */
    public function options(string $html, string $route, string $name): array
    {
        $document = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $values = [];

        foreach ($document->querySelectorAll('form') as $form) {
            if ((string) parse_url((string) $form->getAttribute('action'), PHP_URL_PATH) !== $this->prefix . $route) {
                continue;
            }

            foreach ($form->querySelectorAll('select') as $select) {
                if ($select->getAttribute('name') !== $name) {
                    continue;
                }

                foreach ($select->querySelectorAll('option') as $option) {
                    $value = $option->getAttribute('value') ?? trim($option->textContent);

                    if ($value !== '') {
                        $values[] = $value;
                    }
                }
            }
        }

        return $values;
    }

    /**
     * Apre la pagina e invia il modulo verso quel percorso, compilato come da una persona.
     *
     * @param array<string, string> $values  i campi che la persona scrive
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function submit(string $page, string $route, array $values = [], array $headers = []): array
    {
        $shown = $this->get($page);

        if ($shown['status'] !== 200) {
            throw new RuntimeException('La pagina ' . $page . ' risponde ' . $shown['status'] . ' invece di 200.');
        }

        return $this->answer($shown, $route, $values, $headers);
    }

    /**
     * Invia il modulo di una pagina già aperta, risolvendo la prova di lavoro e rispettando la trappola del tempo.
     *
     * @param array{status: int, headers: array<string, list<string>>, body: string, location: ?string} $shown
     * @param array<string, string> $values
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function answer(array $shown, string $route, array $values = [], array $headers = []): array
    {
        $fields = array_replace($this->fields($shown['body'], $route), $values);

        if (isset($fields[ProofOfWork::CHALLENGE_FIELD])) {
            $fields[ProofOfWork::SOLUTION_FIELD] = self::solve($fields[ProofOfWork::CHALLENGE_FIELD]);
        }

        if (isset($fields[FormGate::STAMP_FIELD])) {
            $ready = (int) strstr($fields[FormGate::STAMP_FIELD] . '.', '.', true) + FormGate::MIN_SECONDS + self::GATE_MARGIN_SECONDS;

            while (time() < $ready) {
                usleep(100_000);
            }
        }

        return $this->post($route, $fields, $headers);
    }

    /** La soluzione della prova di lavoro, trovata come nella pagina. */
    public static function solve(string $challenge): string
    {
        $parts = explode('.', $challenge);
        $bits = (int) ($parts[0] ?? 0);
        $nonce = $parts[2] ?? '';

        for ($counter = 0; $counter < self::MAX_WORK; $counter++) {
            if (ProofOfWork::zeroBits(hash('sha256', $nonce . self::WORK_JOIN . $counter, true)) >= $bits) {
                return (string) $counter;
            }
        }

        throw new RuntimeException('Prova di lavoro senza soluzione entro ' . self::MAX_WORK . ' tentativi: ' . $challenge . '.');
    }

    /** Il database usa e getta dell'applicazione servita, aperto alla prima domanda. */
    public function database(): PDO
    {
        if ($this->database === null) {
            $dsn = (string) getenv(self::DSN);

            if ($dsn === '') {
                throw new RuntimeException(self::DSN . ' non dichiarato: serve il database usa e getta dell\'applicazione servita.');
            }

            $this->database = new PDO($dsn, (string) getenv(self::USER), (string) getenv(self::PASSWORD), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }

        return $this->database;
    }

    /** Il corpo dell'ultimo messaggio in coda per un indirizzo, null se non c'è. */
    public function lastMailTo(string $address): ?string
    {
        $mails = $this->mailsTo($address);

        return $mails === [] ? null : $mails[array_key_last($mails)];
    }

    /**
     * I corpi dei messaggi in coda per un indirizzo, dal più vecchio.
     *
     * @return list<string>
     */
    public function mailsTo(string $address): array
    {
        $query = $this->database()->prepare('SELECT body FROM wf_mail_queue WHERE recipient = ? ORDER BY id');
        $query->execute([$address]);
        $key = (string) getenv(self::KEY);
        $encryption = $key === '' ? null : new \Wf\Security\Encryption($key);
        $mails = [];

        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $body) {
            $mails[] = \Wf\Data\MailQueue::bodyOf((string) $body, $encryption) ?? throw new RuntimeException(
                'Il corpo in coda per ' . $address . ' è cifrato e non si apre: serve ' . self::KEY . ' con la chiave dell\'applicazione servita.',
            );
        }

        return $mails;
    }

    /** Il percorso del collegamento a uso singolo che un messaggio porta per un ramo, o null se non c'è. */
    public static function linkIn(string $body, string $branch): ?string
    {
        return preg_match('#' . preg_quote($branch, '#') . '/[0-9a-f]{64}#', $body, $found) === 1 ? $found[0] : null;
    }

    /** Un altro browser con la stessa sessione aperta di questo, come quello di chi l'ha rubata. */
    public function thief(): self
    {
        $thief = $this->stranger();
        $thief->cookies = $this->cookies;

        return $thief;
    }

    /**
     * Registra una persona e conferma il suo indirizzo con la password, dal collegamento letto nella coda.
     *
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string} la pagina dell'indirizzo confermato
     */
    public function signUp(string $name, string $email, string $password): array
    {
        $sent = $this->submit(Routes::SIGN_UP, Routes::SIGN_UP, [
            Registration::NAME_FIELD => $name,
            Registration::EMAIL_FIELD => $email,
            Registration::EMAIL_CONFIRM_FIELD => $email,
            Registration::PASSWORD_FIELD => $password,
            Registration::CONSENT_FIELD => Registration::CONSENT_VALUE,
            Registration::AGE_FIELD => Registration::AGE_VALUE,
        ]);

        if ($sent['status'] !== 303 || $this->queryOf($sent['location'], Routes::OUTCOME) !== Routes::SENT) {
            throw new RuntimeException('La registrazione di ' . $email . ' risponde ' . $sent['status'] . ' verso ' . ($sent['location'] ?? 'nessun indirizzo') . '.');
        }

        $mail = (string) $this->lastMailTo($email);
        $link = '#' . preg_quote(Routes::VERIFY . '?' . Routes::TOKEN . '=', '#') . '([A-Za-z0-9_%-]+)#';

        if (preg_match($link, $mail, $found) !== 1) {
            throw new RuntimeException('Nessun collegamento di conferma in coda per ' . $email . '.');
        }

        return $this->submit(
            Routes::VERIFY . '?' . Routes::TOKEN . '=' . $found[1],
            Routes::VERIFY . '/' . $found[1],
            [Verification::PASSWORD_FIELD => $password],
        );
    }

    /**
     * Invia indirizzo e password dal modulo di accesso.
     *
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string} la risposta all'invio, senza seguirla
     */
    public function signIn(string $email, string $password): array
    {
        return $this->submit(Routes::SIGN_IN, Routes::SIGN_IN, [
            Login::EMAIL_FIELD => $email,
            Login::PASSWORD_FIELD => $password,
        ]);
    }

    /**
     * Il secondo passo dell'accesso con un codice di rientro, che non dipende dall'orologio.
     *
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function secondStep(string $recoveryCode): array
    {
        return $this->submit(
            Routes::SECOND_FACTOR . '?' . Routes::CODE_METHOD . '=' . Routes::CODE_RECOVERY,
            Routes::SECOND_FACTOR,
            [Login::CODE_FIELD => $recoveryCode],
        );
    }

    /**
     * Accende il secondo fattore con la password e restituisce i codici di rientro mostrati una volta sola.
     *
     * @return list<string>
     */
    public function arm(string $password): array
    {
        $page = $this->follow($this->submit(Routes::PROFILE_SECOND_FACTOR, Routes::PROFILE_SECOND_FACTOR, [
            SecondFactorSetup::PASSWORD_FIELD => $password,
        ]));

        if (preg_match('/id="factor-secret"[^>]*>([A-Z2-7 ]+)</', $page['body'], $secret) !== 1) {
            throw new RuntimeException('La pagina del secondo fattore non mostra il segreto proposto.');
        }

        $armed = $this->answer($page, Routes::PROFILE_SECOND_FACTOR_CONFIRM, [
            SecondFactorSetup::CODE_FIELD => (string) Totp::codeAt(str_replace(' ', '', $secret[1]), Totp::stepAt(time())),
            SecondFactorSetup::PASSWORD_FIELD => $password,
        ]);

        if ($armed['status'] !== 200 || preg_match_all('#<li class="wf-codes__item"><code>([2-9A-HJ-NP-Z-]+)</code></li>#', $armed['body'], $codes) < 1) {
            throw new RuntimeException('Il secondo fattore non si accende: la conferma risponde ' . $armed['status'] . '.');
        }

        return $codes[1];
    }

    /**
     * Una persona nuova pronta a usare il prodotto: registrata, confermata, entrata, con il secondo fattore acceso.
     *
     * @return array{email: string, password: string, codes: list<string>}
     */
    public function ready(string $label): array
    {
        $email = $this->address($label);
        $password = 'Prova-' . bin2hex(random_bytes(12));
        $confirmed = $this->signUp('Persona di prova', $email, $password);

        if ($confirmed['status'] !== 200) {
            throw new RuntimeException('La conferma di ' . $email . ' risponde ' . $confirmed['status'] . '.');
        }

        $entered = $this->signIn($email, $password);

        if ($entered['status'] !== 303 || $this->cookie(SessionCookie::NAME) === null) {
            throw new RuntimeException('L\'accesso di ' . $email . ' non apre una sessione.');
        }

        return ['email' => $email, 'password' => $password, 'codes' => $this->arm($password)];
    }

    /**
     * Esce dal modulo del menu.
     *
     * @return array{status: int, headers: array<string, list<string>>, body: string, location: ?string}
     */
    public function signOut(): array
    {
        return $this->submit(Routes::PROFILE, Routes::SIGN_OUT);
    }

    /** Il valore della prova di provenienza nei moduli di una pagina. */
    public function csrf(string $html): string
    {
        if (preg_match('/name="' . preg_quote(Csrf::FIELD, '/') . '" value="([^"]+)"/', $html, $found) !== 1) {
            throw new RuntimeException('La pagina non porta la prova di provenienza.');
        }

        return $found[1];
    }

    /** Ricorda un cookie come il browser, e lo dimentica quando la risposta lo toglie. */
    private function remember(string $header): void
    {
        $parts = explode(';', $header);
        $pair = explode('=', (string) array_shift($parts), 2);
        $name = trim($pair[0]);
        $value = trim($pair[1] ?? '');
        $gone = $value === '' || $value === 'deleted';

        foreach ($parts as $attribute) {
            $attribute = strtolower(trim($attribute));

            if ($attribute === 'max-age=0' || (str_starts_with($attribute, 'expires=') && (int) strtotime(substr($attribute, 8)) < time())) {
                $gone = true;
            }
        }

        if ($gone) {
            unset($this->cookies[$name]);

            return;
        }

        $this->cookies[$name] = $value;
    }

    /** L'indirizzo intero di una redirezione, anche quando la risposta ne scrive solo un pezzo. */
    private function absolute(string $location): string
    {
        if (preg_match('#^https?://#', $location) === 1) {
            return $location;
        }

        return str_starts_with($location, '/') ? $this->origin . $location : $this->origin . $this->prefix . '/' . $location;
    }
}
