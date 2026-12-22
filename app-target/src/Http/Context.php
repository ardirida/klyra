<?php
declare(strict_types=1);

namespace Wf\Http;

use RuntimeException;
use Throwable;
use Wf\Core\Cache\Chain;
use Wf\Core\Cache\SharedClient;
use Wf\Core\CircuitBreaker;
use Wf\Core\Failure;
use Wf\Core\Config;
use Wf\Core\ConfigSchema;
use Wf\Core\Idempotency;
use Wf\Core\Inbound;
use Wf\Core\Language;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Mail\Resolver;
use Wf\Core\Mail\SystemResolver;
use Wf\Core\Mail\Letter;
use Wf\Core\Mail\Mailer;
use Wf\Core\Queue;
use Wf\Core\Release;
use Wf\Core\Response;
use Wf\Core\Router;
use Wf\Core\Url;
use Wf\Core\Routes;
use Wf\Core\Scheduled;
use Wf\Core\Secrets;
use Wf\Core\SecurityHeaders;
use Wf\Core\Slowest;
use Wf\Security\Validator;
use Wf\Data\ApiTokens;
use Wf\Data\Cluster;
use Wf\Data\Divergences;
use Wf\Data\EventLog;
use Wf\Data\MailQueue;
use Wf\Data\Memberships;
use Wf\Data\Settings;
use Wf\Data\Users;
use Wf\Data\Accounts as AccountStore;
use Wf\Data\Quantities;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Repository;
use Wf\Domain\CalendarDate;
use Wf\Domain\Schedule;
use Wf\Domain\Device;
use Wf\Security\Counters;
use Wf\Security\Csrf;
use Wf\Security\Encryption;
use Wf\Security\Fingerprint;
use Wf\Security\Impersonation;
use Wf\Security\Password;
use Wf\Security\FormTicket;
use Wf\Security\Membership;
use Wf\Security\Pepper;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;
use Wf\Security\Session;
use Wf\Security\SessionCookie;
use Wf\Security\SessionStore;
use Wf\Security\SharedCounters;
use Wf\Security\Throttle;
use Wf\Security\Totp;
use Wf\View\Asset;
use Wf\View\Component;
use Wf\View\Formatter;
use Wf\View\Navigation;
use Wf\View\Palette;
use Wf\View\Preferences;
use Wf\View\Colophon;
use Wf\View\Share;
use Wf\View\Shortcuts;
use Wf\View\Speculation;
use Wf\View\Text;
use Wf\View\Tips;

/**
 * Tutto ciò che una richiesta ha a disposizione, costruito al più una volta.
 * Le dipendenze nascono nel punto di ingresso e qui si consegnano con un elenco chiuso. Il database si apre al primo
 * uso, l'istante si legge una volta sola.
 */
final class Context
{
    /** Giorni entro cui un movimento in arrivo diventa un avviso. */
    private const ALERT_DAYS = 7;

    /** Avvisi al più per tipo. */
    private const ALERT_MAX = 5;

    /** Prefisso delle voci del glossario nel catalogo. */
    private const GLOSSARY_TEXT = 'glossary.';

    /** Le radici delle chiavi dei consigli per risparmiare e delle loro aree. */
    public const ADVICE_TEXT = 'advice.tip.';
    public const ADVICE_AREA_TEXT = 'advice.area.';

    /** Secondi in un minuto, per dire quanto resta dell'osservazione. */
    private const MINUTE_SECONDS = 60;

    /** Quante cifre dell'impronta bastano alla scheda per accorgersi che è entrato un altro conto. */
    private const HOLDER_MARK_LENGTH = 16;

    /** Aiuti composti finora, per dare a ciascuno un identificativo. */
    private int $glossaryCount = 0;

    private ?Cluster $pdo = null;
    private ?Mailer $mailer = null;
    private ?MailQueue $queue = null;
    private ?Resolver $resolver = null;
    private ?Divergences $divergences = null;
    private ?EventLog $events = null;
    private ?SessionStore $sessions = null;
    private ?RateLimit $limit = null;
    private ?Counters $counters = null;
    private ?Throttle $throttle = null;
    private ?Encryption $encryption = null;
    private ?Settings $settings = null;

    /** Se gli importi si scrivono velati, letto una volta dal cookie. */
    private ?bool $concealed = null;

    /** Se l'appartenenza è già stata risolta. */
    private bool $membershipKnown = false;

    private ?Membership $membership = null;

    /** Se il proprio posto nello spazio è già stato risolto. */
    private bool $ownMembershipKnown = false;

    private ?Membership $ownMembership = null;

    /** Appartenenza e ambiti di una chiamata dell'API; nulli su ogni altra richiesta. */
    private ?Membership $apiClient = null;

    /** @var list<string> */
    private array $apiScopes = [];

    /** Se l'osservazione in corso è già stata letta. */
    private bool $impersonationKnown = false;

    /** @var array{user: int, membership: int, until: int, role: string, name: string}|null */
    private ?array $impersonation = null;

    /** @var array<string, string>|null */
    private ?array $preferences = null;

    /** Se la sessione è già stata risolta. */
    private bool $sessionKnown = false;

    /** L'identificativo che ha sostituito quello presentato, se c'è. */
    private ?string $replacement = null;

    /** Se la sessione è stata chiusa durante questa richiesta. */
    private bool $ended = false;

    /** @var array<string, mixed>|null */
    private ?array $session = null;

    /**
     * I valori accettati dal confine, gruppo per gruppo. Null finché il punto di ingresso non li consegna:
     * senza lo schema della rotta il controller si ferma.
     *
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $checked = null;

    private readonly Config $config;

    /** Da quale delle due forme è stata letta la configurazione. */
    private readonly Secrets $secrets;

    private readonly Logger $logger;

    private readonly Chain $cache;

    /** La connessione al deposito condiviso, anche assente. */
    private readonly SharedClient $shared;

    private readonly Scheduled $scheduled;

    private readonly CircuitBreaker $breaker;

    private readonly Slowest $slowest;

    /** Il manifesto della versione in servizio, se c'è. */
    private readonly ?Release $release;

    /** Il catalogo dei testi della lingua in servizio. */
    private readonly Text $text;

    /**
     * Riceve ciò che il punto di ingresso ha preparato: configurazione, servizi, rotte, schemi e richiesta.
     *
     * @param array{config: Config, secrets: Secrets, logger: Logger, release: ?Release, text: Text} $boot
     * @param array{cache: Chain, shared: SharedClient, scheduled: Scheduled, breaker: CircuitBreaker, slowest: Slowest} $services
     * @param list<array<string, mixed>> $routes
     * @param string $schemas
     * @param array<string, mixed> $request
     */
    public function __construct(
        array $boot,
        array $services,
        private readonly array $routes,
        private readonly string $schemas,
        private readonly array $request,
    ) {
        $this->config = $boot['config'];
        $this->secrets = $boot['secrets'];
        $this->logger = $boot['logger'];
        $this->release = $boot['release'];
        $this->text = $boot['text'];
        $this->cache = $services['cache'];
        $this->shared = $services['shared'];
        $this->scheduled = $services['scheduled'];
        $this->breaker = $services['breaker'];
        $this->slowest = $services['slowest'];
    }

    /** La configurazione dell'installazione. */
    public function config(): Config
    {
        return $this->config;
    }

    /** Da dove è stata letta la configurazione in questa esecuzione. */
    public function secrets(): Secrets
    {
        return $this->secrets;
    }

    /** Il registro tecnico. */
    public function logger(): Logger
    {
        return $this->logger;
    }

    /** Il deposito dei risultati costosi, dal punto di composizione. */
    public function cache(): Chain
    {
        return $this->cache;
    }

    /** La connessione al deposito condiviso, aperta o no, per la sonda di prontezza. */
    public function shared(): SharedClient
    {
        return $this->shared;
    }

    /** Le attività periodiche e il lucchetto che le fa girare una alla volta. */
    public function scheduled(): Scheduled
    {
        return $this->scheduled;
    }

    /** La memoria della richiesta più lenta di oggi. */
    public function slowest(): Slowest
    {
        return $this->slowest;
    }

    /** La versione del codice in servizio; null sulla macchina di sviluppo. */
    public function release(): ?Release
    {
        return $this->release;
    }

    /**
     * Le rotte che esistono in questa installazione.
     *
     * @return list<array<string, mixed>>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * La frase di una chiave con i valori al posto dei segnaposto. È l'unica strada dei testi verso le pagine.
     *
     * @param array<string, string|int> $values
     */
    public function text(string $key, array $values = []): string
    {
        return $this->text->t($key, $values);
    }

    /**
     * La frase per una quantità, nella forma che la quantità richiede.
     *
     * @param array<string, string|int> $values
     */
    public function plural(string $key, int $count, array $values = []): string
    {
        return $this->text->tp($key, $count, $values);
    }

    /** L'ora della richiesta: una sola per tutto il lavoro, così due calcoli non cadono in due giorni diversi. */
    public function now(): int
    {
        return (int) $this->request['now'];
    }

    /**
     * Riceve i valori accettati dallo schema della rotta. Si chiama dopo l'autorizzazione e prima del controller.
     *
     * @param array<string, array<string, mixed>> $groups
     */
    public function accept(array $groups): void
    {
        $this->checked = $groups;
    }

    /** Il corpo grezzo della richiesta. Vuoto tranne sulle rotte di raccolta; resta testo non fidato. */
    public function body(): string
    {
        return (string) ($this->request['body'] ?? '');
    }

    /** Un campo del modulo, oppure null se non è arrivato come testo. */
    public function form(string $field): ?string
    {
        $value = $this->accepted(Validator::FORM)[$field] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Tutti i campi dell'invio, così come sono arrivati.
     *
     * @return array<string, mixed>
     */
    public function submission(): array
    {
        return $this->accepted(Validator::FORM);
    }

    /**
     * Il file caricato con un campo, oppure null se non è utilizzabile. Si controlla la struttura, non il contenuto.
     *
     * @return array{name: string, tmp: string, size: int, error: int}|null
     */
    public function upload(string $field): ?array
    {
        $file = ((array) ($this->request['files'] ?? []))[$field] ?? null;

        if (
            !is_array($file)
            || !is_string($file['tmp_name'] ?? null)
            || !is_string($file['name'] ?? null)
            || !is_int($file['error'] ?? null)
            || !is_int($file['size'] ?? null)
        ) {
            return null;
        }

        return [
            'name' => $file['name'],
            'tmp' => $file['tmp_name'],
            'size' => $file['size'],
            'error' => $file['error'],
        ];
    }

    /**
     * Non manda niente: la risposta parte intera con il codice del suo esito.
     *
     * @param array<string, string>|null $preferences
     */
    public function streamHead(?array $preferences = null): void
    {
        // La risposta parte intera da Response::send.
    }

    /** Il nonce degli script in linea di questa richiesta; vuoto per attività e strumenti. */
    public function nonce(): string
    {
        return (string) ($this->request['nonce'] ?? '');
    }

    /** Il percorso della richiesta, come lo ha normalizzato il router. */
    public function path(): string
    {
        return (string) $this->request['path'];
    }

    /**
     * Il menu laterale pronto da stampare, con l'uscita e le parti comuni a ogni schermata.
     *
     * @return array{nonce: string, speculation: ?string, label: string, skip: string, toggle: string, brand: string, trail: string, home: array{path: string, label: string}, dockLabel: string, regions: array{label: string, back: string}, shortcuts: array{id: string, title: string, text: string, rule: string, close: string, open: string, columns: array{keys: string, what: string, where: string}, scopes: array{global: string, layer: string}, entries: list<array{keys: string, label: string, scope: string, inFields: bool}>}, palette: ?array{id: string, module: string, title: string, label: string, hint: string, placeholder: string, close: string, empty: string, none: string, one: string, many: string, kinds: array{recent: string, section: string, action: string}, recent: int, entries: list<array{path: string, label: string, icon: string, kind: string}>, search: array{path: string, field: string, label: string}}, entries: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>, groups: list<array{label: string, entries: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>}>, dock: list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>, person: ?array{label: string, name: string, initial: string, where: string, entries: list<array<string, mixed>>}, search: ?array{path: string, label: string, keys: string, keysOther: string}, alerts: ?array{label: string, title: string, empty: string, items: list<array{kind: string, title: string, text: string, path: string}>}, additions: ?array{label: string, title: string, entries: list<array{path: string, label: string, icon: string}>}, period: ?array{label: string, choices: list<array{path: string, label: string, current: bool}>}, signOut: ?array{path: string, label: string, token: string, tokenField: string, holder: string, left: string, changed: bool, probe: string, expired: string, elsewhere: string, warning: string, stay: string, refresh: string}, privacy: ?array{path: string, label: string, on: bool, token: string, tokenField: string, destinationField: string, destination: string, queryField: string, query: string}, viewing: ?array{label: string, text: string, stop: string, path: string, token: string, tokenField: string}, offline: array{received: string, label: string, frozen: string, back: string, code: string, refusedTitle: string, refusedText: string, shell: string, base: string}, sharing: array{label: string, copied: string, failed: string, fileFailed: string, filePreparing: string}, fresh: array{one: string, many: string, changed: string, show: string, check: string, none: string, checking: string, failed: string}, moment: array{received: string, moment: string, minute: string, minutes: string, hour: string, hours: string, stale: string, changed: string, reload: string}, choices: array{help: string, none: string, one: string, many: string}, install: array{title: string, text: string, accept: string, refuse: string}, beacon: ?array{path: string, token: string, tokenField: string, pathField: string, millisField: string, widthField: string, degradationsField: string, blockingField: string}}
     */
    public function navigation(): array
    {
        $unlocked = $this->secondFactorSettled();
        $session = $this->session();
        $entries = $this->menuEntries($unlocked);
        $groups = $this->menuGroups($entries);
        $token = $this->csrfToken();
        $observed = $this->impersonation();

        return [
            'nonce' => $this->nonce(),
            'speculation' => $this->speculation($entries),
        ] + $this->shellLabels() + [
            'palette' => $this->palette($entries),
            'entries' => $entries,
            'groups' => $groups,
            'dock' => Navigation::dock($entries),
            'person' => $this->personCard($entries, $unlocked),
            'search' => $unlocked ? [
                'path' => Routes::SEARCH,
                'label' => $this->text('nav.search'),
                'keys' => $this->text('topbar.search.keys'),
                'keysOther' => $this->text('topbar.search.keys.other'),
            ] : null,
            'alerts' => $this->alerts($unlocked),
            'additions' => $this->additions($unlocked),
            'period' => null,
            'signOut' => $this->signOutControl($token, $session),
            'privacy' => $this->privacyControl($token, $session),
            'viewing' => $this->viewingNotice($token, $observed),
            'offline' => $this->offlineTexts(),
        ] + $this->liveTexts() + $this->promptTexts() + [
            'beacon' => $this->beacon($token, $unlocked, $observed),
        ];
    }

    /**
     * Le voci del menu.
     *
     * @return list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string, count?: ?int}>
     */
    private function menuEntries(bool $unlocked): array
    {
        $entries = [];
        $counts = $this->quantities($unlocked);

        foreach (Navigation::entries($this->routes, $this->path(), $unlocked) as $entry) {
            $entries[] = [
                'path' => $entry['path'],
                'label' => $this->text($entry['key']),
                'short' => $this->text($entry['short']),
                'icon' => $entry['icon'],
                'group' => $entry['group'],
                'current' => $entry['current'],
                'count' => $counts[$entry['path']] ?? null,
            ];
        }

        return $entries;
    }

    /**
     * I contatori accanto alle voci: conti aperti, movimenti, obiettivi in corso. Senza spazio o permesso, niente.
     *
     * @return array<string, int>
     */
    private function quantities(bool $unlocked): array
    {
        $membership = $this->membership();

        if (!$unlocked || $membership === null || !Permissions::allows($membership->role, Permissions::GOALS_READ)) {
            return [];
        }

        $counts = (new Quantities($this->database(), $membership))->counts();

        return [
            Routes::ACCOUNTS => $counts['accounts'],
            Routes::MOVEMENTS => $counts['movements'],
            Routes::GOALS => $counts['goals'],
        ];
    }

    /**
     * La scheda della persona in fondo alla barra: nome, iniziale, ruolo e le sue voci.
     * Null finché il conto non raggiunge il prodotto.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return array{label: string, name: string, initial: string, where: string, entries: list<array<string, mixed>>}|null
     */
    private function personCard(array $entries, bool $unlocked): ?array
    {
        $membership = $this->membership();
        $identity = $this->identity();

        if (!$unlocked || $membership === null || $identity === null) {
            return null;
        }

        $name = (new Users($this->database()))->nameOf($identity);
        $space = Permissions::allows($membership->role, Permissions::MEMBERS_READ)
            ? (new Memberships($this->database(), $membership))->workspaceName()
            : '';
        $role = $this->text('members.role.' . $membership->role);
        $where = $space === '' || mb_strtolower(trim($space)) === mb_strtolower(trim($name))
            ? $role
            : $this->text('nav.person.where', ['role' => $role, 'space' => $space]);

        return [
            'label' => $this->text('nav.person.label', ['name' => $name]),
            'name' => $name,
            'initial' => mb_strtoupper(mb_substr($name, 0, 1)),
            'where' => $where,
            'entries' => Navigation::person($entries),
        ];
    }

    /**
     * Gli avvisi della barra alta: movimenti dei prossimi giorni e conti sotto zero.
     * Null finché il conto non raggiunge il prodotto.
     *
     * @return array{label: string, title: string, empty: string, items: list<array{kind: string, title: string, text: string, path: string}>}|null
     */
    private function alerts(bool $unlocked): ?array
    {
        $membership = $this->membership();

        if (!$unlocked || $membership === null || !Permissions::allows($membership->role, Permissions::RECURRING_READ)) {
            return null;
        }

        $today = CalendarDate::today($this->now());
        $currency = $this->settings()?->currency() ?? \Wf\Domain\Money::DEFAULT_CURRENCY;
        $due = [];

        foreach ((new RecurringStore($this->database(), $membership))->scheduled()['rows'] as $row) {
            $date = Schedule::nextCharge($today, $row['frequency'], $row['day'], $row['month'], $row['startsOn'], $row['endsOn']);

            if ($date === null || !Schedule::within($today, $date, self::ALERT_DAYS)) {
                continue;
            }

            $due[] = [$date, $row];
        }

        usort($due, static fn (array $a, array $b): int => [$a[0], $a[1]['id']] <=> [$b[0], $b[1]['id']]);
        $items = [];

        foreach (array_slice($due, 0, self::ALERT_MAX) as [$date, $row]) {
            $days = (int) Schedule::daysBetween($today, $date);
            $items[] = [
                'kind' => 'due',
                'title' => $row['name'],
                'text' => $this->text('alerts.due.' . match (true) {
                    $days === 0 => 'today',
                    $days === 1 => 'tomorrow',
                    default => 'days',
                }, [
                    'days' => (string) $days,
                    'amount' => ($row['outgoing'] ? '' : '+') . $this->amount($row['amount'], $currency),
                ]),
                'path' => Routes::MOVEMENTS . '/' . $row['id'],
            ];
        }

        foreach ((new AccountStore($this->database(), $membership))->overdrawn(self::ALERT_MAX) as $account) {
            $items[] = [
                'kind' => 'overdrawn',
                'title' => $account['name'],
                'text' => $this->text('alerts.overdrawn', ['amount' => $this->amount($account['balance'], $account['currency'])]),
                'path' => Routes::ACCOUNTS . '/' . $account['id'],
            ];
        }

        return [
            'label' => $items === []
                ? $this->text('alerts.label.none')
                : $this->plural('alerts.label', count($items)),
            'title' => $this->text('alerts.title'),
            'empty' => $this->text('alerts.empty'),
            'items' => $items,
        ];
    }

    /**
     * Il comando che aggiunge un movimento, un conto o un obiettivo. Non c'è per chi non può scrivere.
     *
     * @return array{label: string, title: string, entries: list<array{path: string, label: string, icon: string}>}|null
     */
    private function additions(bool $unlocked): ?array
    {
        $membership = $this->membership();

        if (!$unlocked || $membership === null || !Permissions::allows($membership->role, Permissions::RECURRING_WRITE)) {
            return null;
        }

        return [
            'label' => $this->text('topbar.add'),
            'title' => $this->text('topbar.add.title'),
            'entries' => [
                ['path' => Routes::MOVEMENTS . '#' . Recurring::CREATE_FORM, 'label' => $this->text('topbar.add.movement'), 'icon' => 'movements'],
                ['path' => Routes::ACCOUNTS . '#' . Accounts::CREATE_FORM, 'label' => $this->text('topbar.add.account'), 'icon' => 'accounts'],
                ['path' => Routes::GOALS . '#' . Goals::CREATE_FORM, 'label' => $this->text('topbar.add.goal'), 'icon' => 'goals'],
            ],
        ];
    }

    /**
     * I gruppi del menu.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return list<array{label: string, entries: list<array<string, mixed>>}>
     */
    private function menuGroups(array $entries): array
    {
        $groups = [];

        foreach (Navigation::groups($entries) as $group) {
            $groups[] = [
                'label' => $this->text($group['key']),
                'entries' => $group['entries'],
            ];
        }

        return $groups;
    }

    /**
     * Le regole con cui il browser può preparare le destinazioni del menu.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     */
    private function speculation(array $entries): ?string
    {
        $reachable = [Routes::HOME];

        foreach ($entries as $entry) {
            $reachable[] = $entry['path'];
        }

        return Speculation::rules(
            $reachable,
            $this->routes,
            ($this->preferences()[Preferences::EFFECTS] ?? '') === Preferences::EFFECTS_REDUCED,
        );
    }

    /**
     * Le parole fisse del guscio.
     *
     * @return array<string, mixed>
     */
    private function shellLabels(): array
    {
        return [
            'label' => $this->text('nav.label'),
            'skip' => $this->text('nav.skip'),
            'toggle' => $this->text('nav.open'),
            'brand' => $this->text('app.name'),
            'trail' => $this->text('nav.trail'),
            'home' => ['path' => Routes::HOME, 'label' => $this->text('nav.home')],
            'dockLabel' => $this->text('nav.dock'),
            'regions' => ['label' => $this->text('nav.regions'), 'back' => $this->text('nav.back')],
            'shortcuts' => [
                'id' => Shortcuts::MAP_ID,
                'title' => $this->text('shortcut.title'),
                'text' => $this->text('shortcut.text'),
                'rule' => $this->text('shortcut.rule'),
                'close' => $this->text('shortcut.close'),
                'open' => $this->text('shortcut.open'),
                'columns' => [
                    'keys' => $this->text('shortcut.column.keys'),
                    'what' => $this->text('shortcut.column.what'),
                    'where' => $this->text('shortcut.column.where'),
                ],
                'scopes' => [
                    'global' => $this->text('shortcut.scope.global'),
                    'layer' => $this->text('shortcut.scope.layer'),
                ],
                'entries' => Shortcuts::all(fn (string $key): string => $this->text($key)),
            ],
        ];
    }

    /**
     * Il pannello dei comandi; null senza voci di menu.
     *
     * @param list<array{path: string, label: string, short: string, icon: string, group: string, current: ?string}> $entries
     * @return array<string, mixed>|null
     */
    private function palette(array $entries): ?array
    {
        return $entries === [] ? null : [
            'id' => Palette::PANEL_ID,
            'module' => Asset::url(Palette::MODULE),
            'title' => $this->text('palette.title'),
            'label' => $this->text('palette.label'),
            'hint' => $this->text('palette.hint'),
            'placeholder' => $this->text('palette.placeholder'),
            'close' => $this->text('palette.close'),
            'empty' => $this->text('palette.empty'),
            'none' => $this->text('palette.none'),
            'one' => $this->text('palette.one'),
            'many' => $this->text('palette.many'),
            'kinds' => [
                'recent' => $this->text('palette.kind.recent'),
                'section' => $this->text('palette.kind.section'),
                'action' => $this->text('palette.kind.action'),
            ],
            'recent' => Palette::RECENT_SIZE,
            'entries' => Palette::entries($entries, $this->routes, fn (string $key): string => $this->text($key)),

            'search' => ['path' => Routes::SEARCH, 'field' => Routes::SEARCH_TEXT, 'label' => $this->text('palette.search')],
        ];
    }

    /**
     * Il comando di uscita con il tempo che resta; null senza sessione o gettone.
     *
     * @param array<string, mixed>|null $session
     * @return array{path: string, label: string, token: string, tokenField: string, holder: string, left: string, changed: bool, probe: string, expired: string, elsewhere: string, warning: string, stay: string, refresh: string}|null
     */
    private function signOutControl(string $token, ?array $session): ?array
    {
        return $token === '' || $session === null ? null : [
            'path' => Routes::SIGN_OUT,
            'label' => $this->text('nav.signout'),
            'token' => $token,
            'tokenField' => Csrf::FIELD,
            'holder' => substr($this->userPrint((int) $session['user']), 0, self::HOLDER_MARK_LENGTH),
            'left' => (string) Session::secondsLeft((int) $session['expires'], (int) $session['idles_at'], $this->now()),
            'changed' => $this->query(Routes::OUTCOME) !== null,
            'probe' => Routes::SESSION,
            'expired' => Routes::SIGN_IN
                . '?' . Routes::OUTCOME . '=' . Routes::SESSION_EXPIRED
                . '&' . Routes::DESTINATION . '=' . rawurlencode($this->path()),
            'elsewhere' => Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::CLOSED_ELSEWHERE,
            'warning' => $this->text('nav.session.warning'),
            'stay' => $this->text('nav.session.stay'),
            'refresh' => Routes::HOME,
        ];
    }

    /**
     * Il comando che nasconde gli importi; null senza sessione o gettone.
     *
     * @param array<string, mixed>|null $session
     * @return array<string, mixed>|null
     */
    private function privacyControl(string $token, ?array $session): ?array
    {
        return $token === '' || $session === null ? null : [
            'path' => Routes::SETTINGS_PRIVACY,
            'label' => $this->text('nav.privacy'),
            'on' => $this->concealed(),
            'token' => $token,
            'tokenField' => Csrf::FIELD,
            'destinationField' => Routes::DESTINATION,
            'destination' => $this->path(),
            'queryField' => Routes::BACK_QUERY,
            'query' => $this->acceptedQuery(),
        ];
    }

    /**
     * L'avviso dell'osservazione in corso; null se nessuno osserva o senza gettone.
     *
     * @param array<string, mixed>|null $observed
     * @return array<string, mixed>|null
     */
    private function viewingNotice(string $token, ?array $observed): ?array
    {
        return $observed === null || $token === '' ? null : [
            'label' => $this->text('nav.viewing.label'),
            'text' => $this->plural('nav.viewing.text', (int) ceil(Impersonation::remaining($observed, $this->now()) / self::MINUTE_SECONDS), [
                'name' => $observed['name'],
            ]),
            'stop' => $this->text('nav.viewing.stop'),
            'path' => Routes::MEMBERS_RESTORE,
            'token' => $token,
            'tokenField' => Csrf::FIELD,
        ];
    }

    /**
     * I testi per la rete assente, con l'istante della pagina e il guscio conservato.
     *
     * @return array<string, mixed>
     */
    private function offlineTexts(): array
    {
        return [
            'received' => gmdate('c', $this->now()),
            'label' => $this->text('offline.label'),
            'frozen' => $this->text('offline.frozen'),
            'back' => $this->text('offline.back'),
            'code' => Failure::OFFLINE,
            'refusedTitle' => $this->text('offline.refused.title'),
            'refusedText' => $this->text('offline.refused.text'),
            'shell' => (string) json_encode(Asset::shell(), JSON_UNESCAPED_SLASHES),
            'base' => Url::base(),
        ];
    }

    /**
     * I testi che lo script usa mentre la pagina resta aperta.
     *
     * @return array<string, mixed>
     */
    private function liveTexts(): array
    {
        return [
            'sharing' => [
                'label' => $this->text('share.page'),
                'copied' => $this->text('share.copied'),
                'failed' => $this->text('share.failed'),
                'fileFailed' => $this->text('share.file_failed'),
                'filePreparing' => $this->text('share.file_preparing'),
            ],
            'fresh' => [
                'one' => $this->text('fresh.one'),
                'many' => $this->text('fresh.many'),
                'changed' => $this->text('fresh.changed'),
                'show' => $this->text('fresh.show'),
                'check' => $this->text('fresh.check'),
                'none' => $this->text('fresh.none'),
                'checking' => $this->text('fresh.checking'),
                'failed' => $this->text('fresh.failed'),
            ],
            'moment' => $this->momentTexts(),
        ];
    }

    /**
     * Le frasi che dicono a quando risalgono i numeri.
     *
     * @return array<string, string>
     */
    private function momentTexts(): array
    {
        return [
            'received' => gmdate('c', $this->now()),
            'at' => $this->text('when.instant', [
                'date' => Formatter::date(gmdate('Y-m-d H:i:s', $this->now())) ?? gmdate('Y-m-d', $this->now()),
                'clock' => gmdate('H:i', $this->now()),
            ]),
            'moment' => $this->text('moment.moment'),
            'minute' => $this->text('moment.minute'),
            'minutes' => $this->text('moment.minutes'),
            'hour' => $this->text('moment.hour'),
            'hours' => $this->text('moment.hours'),
            'stale' => $this->text('moment.stale'),
            'changed' => $this->text('moment.changed'),
            'reload' => $this->text('moment.reload'),
        ];
    }

    /**
     * I testi del selettore con ricerca e dell'invito a installare.
     *
     * @return array<string, mixed>
     */
    private function promptTexts(): array
    {
        return [
            'choices' => [
                'help' => $this->text('choices.search.help'),
                'none' => $this->text('choices.results.none'),
                'one' => $this->text('choices.results.one'),
                'many' => $this->text('choices.results.many'),
            ],
            'install' => [
                'title' => $this->text('install.title'),
                'text' => $this->text('install.text'),
                'accept' => $this->text('install.accept'),
                'refuse' => $this->text('install.refuse'),
            ],
        ];
    }

    /**
     * Il rilievo dei tempi della pagina; null senza gettone, senza secondo fattore o durante un'osservazione.
     *
     * @param array<string, mixed>|null $observed
     * @return array<string, string>|null
     */
    private function beacon(string $token, bool $unlocked, ?array $observed): ?array
    {
        return $token === '' || !$unlocked || $observed !== null ? null : [
            'path' => Routes::METRICS_REPORT,
            'token' => $token,
            'tokenField' => Csrf::FIELD,
            'pathField' => Routes::MEASURED_PATH,
            'millisField' => Routes::MEASURED_MILLIS,
            'widthField' => Routes::SCREEN_WIDTH,
            'degradationsField' => Routes::DEGRADATIONS,
            'blockingField' => Routes::BLOCKED_MILLIS,
        ];
    }

    /**
     * La scheda che mostra chi condivide un collegamento, uguale su ogni pagina.
     *
     * @return array{site: string, title: string, description: string, imageAlt: string, url: string, image: string, imageWidth: string, imageHeight: string, type: string, locale: string, card: string}|null
     */
    public function share(): ?array
    {
        return Share::card($this->config->text(ConfigSchema::APP_BASE_URL), $this->text->all());
    }

    /**
     * Il piè di pagina, uguale su ogni schermata.
     *
     * @return array{label: string, entries: list<array{path: string, label: string}>}
     */
    public function colophon(): array
    {
        $config = $this->config();
        $parts = array_filter([
            $config->text(ConfigSchema::OPERATOR_NAME),
            $config->text(ConfigSchema::OPERATOR_ADDRESS),
            $config->text(ConfigSchema::OPERATOR_VAT_ID) === '' ? '' : 'P. IVA ' . $config->text(ConfigSchema::OPERATOR_VAT_ID),
            $config->text(ConfigSchema::OPERATOR_TAX_CODE) === '' ? '' : 'C.F. ' . $config->text(ConfigSchema::OPERATOR_TAX_CODE),
            $config->text(ConfigSchema::OPERATOR_REA) === '' ? '' : 'REA ' . $config->text(ConfigSchema::OPERATOR_REA),
            $config->text(ConfigSchema::OPERATOR_SHARE_CAPITAL) === '' ? '' : 'Cap. soc. ' . $config->text(ConfigSchema::OPERATOR_SHARE_CAPITAL),
            $config->text(ConfigSchema::OPERATOR_PEC) === '' ? '' : 'PEC ' . $config->text(ConfigSchema::OPERATOR_PEC),
        ], static fn (string $v): bool => $v !== '');

        return Colophon::of($this->text->all(), implode(' · ', $parts));
    }

    /**
     * Lo schema di una rotta, per il custode dell'API.
     *
     * @return array<string, mixed>
     */
    public function schemaFor(string $controller, string $action): array
    {
        return Validator::schemaFor($this->schemas, $controller, $action);
    }

    /**
     * I parametri dell'indirizzo, così come sono arrivati.
     *
     * @return array<string, mixed>
     */
    public function rawQuery(): array
    {
        return (array) ($this->request['query'] ?? []);
    }

    /** Il valore dell'intestazione di autorizzazione, oppure null. Si guardano i due nomi con cui può arrivare. */
    public function authorization(): ?string
    {
        $server = (array) ($this->request['server'] ?? []);

        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $name) {
            $value = $server[$name] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** Un parametro della ricerca, oppure null se non è arrivato come testo. */
    public function query(string $field): ?string
    {
        $value = $this->accepted(Validator::QUERY)[$field] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Gli attributi di un campo, letti dallo schema dell'invio. Un campo che lo schema non conosce ferma la pagina.
     *
     * @param string $path
     * @return array{type: string, inputmode: ?string, autocomplete: ?string, maxlength: ?int}
     */
    public function attributesFor(string $path, string $field): array
    {
        $route = Router::resolve($this->routes, 'POST', $path);

        if ($route === null) {
            throw new RuntimeException('Modulo diretto a un percorso che non è un invio: ' . $path . '.');
        }

        $schema = Validator::schemaFor($this->schemas, (string) $route['controller'], (string) $route['action']);
        $declaration = $schema[Validator::FORM][$field] ?? null;

        if (!is_array($declaration)) {
            throw new RuntimeException('Campo non dichiarato dallo schema di ' . $path . ': ' . $field . '.');
        }

        return Validator::attributes($declaration);
    }

    /**
     * Il riepilogo degli errori di un modulo rifiutato, con un collegamento a ogni campo.
     *
     * @param string $formId
     * @param array<string, string> $errors
     * @return array{title: string, items: list<array{field: string, message: string}>}|null
     */
    public function formSummary(string $formId, array $errors): ?array
    {
        if ($errors === []) {
            return null;
        }

        return [
            'title' => $this->text(count($errors) === 1 ? 'form.summary.one' : 'form.summary.many', ['number' => (string) count($errors)]),
            'items' => array_map(
                fn (string $field, string $key): array => [
                    'field' => $formId . '-' . $field,
                    'message' => $this->text($key),
                ],
                array_keys($errors),
                array_values($errors),
            ),
        ];
    }

    /**
     * Il posto di un comando che il ruolo non porta: nome, chi lo ha e come chiederlo; null se il ruolo lo porta.
     *
     * @param string $permission
     * @param string $labelKey
     * @param int $level
     */
    public function denied(string $permission, string $labelKey, int $level = 2): ?string
    {
        $membership = $this->membership();

        if ($membership === null || $membership->allows($permission)) {
            return null;
        }

        return Component::render(Component::DENIED, [
            'label' => $this->text($labelKey),
            'level' => $level,
            'text' => $this->text('denied.text', ['holders' => $this->holdersOf($permission)]),
            'ask' => [
                'label' => $this->text('denied.ask'),
                'path' => Routes::MEMBERS,
            ],
        ]);
    }

    /** Chi porta un permesso, detto in una frase. */
    private function holdersOf(string $permission): string
    {
        $names = [];

        foreach (Permissions::holders($permission) as $role) {
            $names[] = $this->text('denied.holder.' . $role);
        }

        return implode($this->text('denied.holder.join'), array_unique($names));
    }

    /**
     * Il campo per scegliere una password, con le regole scritte sotto.
     *
     * @param array{id: string, name: string, labelKey: string, hintKey: string} $field
     * @param bool $autofocus
     * @param ?string $describedBy
     * @return array{id: string, name: string, label: string, hint: string, min: int, max: int, autofocus: bool, describedBy: ?string, rulesLabel: string, rules: list<array{key: ?string, min: ?int, text: string, note: ?string, met: string, unmet: string, announceMet: string, announceUnmet: string}>, reveal: string}
     */
    public function passwordChoice(array $field, bool $autofocus, ?string $describedBy): array
    {
        $length = $this->text('password.rule.length', ['number' => (string) Password::MIN_LENGTH]);
        $common = $this->text('password.rule.common');

        return [
            'id' => $field['id'],
            'name' => $field['name'],
            'label' => $this->text($field['labelKey']),
            'hint' => $this->text($field['hintKey']),
            'min' => Password::MIN_LENGTH,
            'max' => Password::MAX_LENGTH,
            'autofocus' => $autofocus,
            'describedBy' => $describedBy,
            'rulesLabel' => $this->text('password.rules.label'),
            'rules' => [
                [
                    'key' => 'length',
                    'min' => Password::MIN_LENGTH,
                    'text' => $length,
                    'note' => null,
                    'met' => $this->text('password.rule.state.met'),
                    'unmet' => $this->text('password.rule.state.unmet'),
                    'announceMet' => $this->text('password.rule.announce.met', ['rule' => $length]),
                    'announceUnmet' => $this->text('password.rule.announce.unmet', ['rule' => $length]),
                ],
                [
                    'key' => null,
                    'min' => null,
                    'text' => $common,
                    'note' => $this->text('password.rule.common.note'),
                    'met' => $this->text('password.rule.state.met'),
                    'unmet' => $this->text('password.rule.state.unmet'),
                    'announceMet' => $this->text('password.rule.announce.met', ['rule' => $common]),
                    'announceUnmet' => $this->text('password.rule.announce.unmet', ['rule' => $common]),
                ],
            ],
            'reveal' => $this->text('password.reveal'),
        ];
    }

    /**
     * Il campo del codice a sei cifre, con la lunghezza presa dalla costante che lo genera.
     *
     * @param array{id: string, name: string, labelKey: string, hintKey: string} $field
     * @param bool $autofocus
     * @param ?string $describedBy
     * @return array{id: string, name: string, label: string, hint: string, length: int, autofocus: bool, describedBy: ?string}
     */
    public function passcodeField(array $field, bool $autofocus, ?string $describedBy): array
    {
        return [
            'id' => $field['id'],
            'name' => $field['name'],
            'label' => $this->text($field['labelKey']),
            'hint' => $this->text($field['hintKey']),
            'length' => Totp::DIGITS,
            'autofocus' => $autofocus,
            'describedBy' => $describedBy,
        ];
    }

    /**
     * I valori di un gruppo accettati dal confine.
     *
     * @return array<string, mixed>
     */
    private function accepted(string $group): array
    {
        if ($this->checked === null) {
            throw new RuntimeException('Ingresso letto prima che lo schema della rotta lo abbia accettato.');
        }

        return (array) ($this->checked[$group] ?? []);
    }

    /** La ricerca di questa pagina, ricomposta dai soli valori accettati dal confine. */
    private function acceptedQuery(): string
    {
        if ($this->checked === null) {
            return '';
        }

        $accepted = [];

        foreach ((array) ($this->checked[Validator::QUERY] ?? []) as $field => $value) {
            if (is_string($value) && $value !== '') {
                $accepted[$field] = $value;
            }
        }

        return http_build_query($accepted);
    }

    /** Il valore del segmento variabile della rotta, oppure null. */
    public function segment(): ?string
    {
        $value = $this->request['segment'] ?? null;

        return is_string($value) ? $value : null;
    }

    /** Se chi invia ha chiesto dati invece di una pagina. */
    public function asksData(): bool
    {
        return Inbound::asksData((array) $this->request['server']);
    }

    /**
     * I cookie arrivati con la richiesta.
     *
     * @return array<string, mixed>
     */
    public function cookies(): array
    {
        return (array) $this->request['cookies'];
    }

    /** Le due destinazioni del database. Apre una connessione alla prima istruzione. */
    public function database(): Cluster
    {
        return $this->pdo ??= Cluster::fromConfig($this->config, $this->breaker, $this->logger);
    }

    /**
     * Quante istruzioni ha emesso la richiesta e quanto tempo hanno preso.
     *
     * @return array{statements: int, millis: float}
     */
    public function queryProfile(): array
    {
        return $this->pdo instanceof Cluster
            ? ['statements' => $this->pdo->statements(), 'millis' => $this->pdo->millis()]
            : ['statements' => 0, 'millis' => 0.0];
    }

    /** Chi manda una email, uno per richiesta. */
    public function mailer(?Logger $logger = null): Mailer
    {
        if ($logger !== null) {
            return new Mailer($this->config->text(ConfigSchema::EMAIL_SENDER), $logger, $this->breaker, null, $this->letter());
        }

        return $this->mailer ??= new Mailer($this->config->text(ConfigSchema::EMAIL_SENDER), $this->logger, $this->breaker, null, $this->letter());
    }

    /** La forma HTML dei messaggi. */
    private function letter(): Letter
    {
        return new Letter(
            $this->config->text(ConfigSchema::APP_BASE_URL),
            $this->text('app.name'),
            $this->text('email.letter.action'),
            $this->text('email.letter.tagline'),
        );
    }

    /** La coda dei messaggi, con la chiave che cifra i corpi e il conteggio per casella e genere di messaggio. */
    public function mailQueue(): MailQueue
    {
        return $this->queue ??= new MailQueue(
            $this->database(),
            $this->encryption(),
            fn (string $to, int $now, MailKind $kind): int => $this->rateLimit()->spend(
                RateLimit::MAIL_RECIPIENT . '.' . $kind->value,
                [RateLimit::IDENTITY => $this->identityPrint(strtolower($to))],
                $now,
                Queue::RECIPIENT_WINDOW_SECONDS,
            )[RateLimit::IDENTITY],
        );
    }

    /** Chi sa dire se un dominio riceve posta, uno per richiesta perché ricorda le risposte. */
    public function mailDomains(): Resolver
    {
        return $this->resolver ??= new SystemResolver($this->logger, $this->breaker);
    }

    /** Le interrogazioni che contano i disaccordi interni, su tutta l'installazione. */
    public function divergences(): Divergences
    {
        return $this->divergences ??= new Divergences($this->database());
    }

    /**
     * Esegue un lavoro tutto o niente, compreso il messaggio che lo annuncia.
     * La transazione più esterna si ripete dopo uno stallo; il guasto si rilancia.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function atomically(callable $work): mixed
    {
        $database = $this->database();
        $once = static function () use ($database, $work): mixed {
            $database->beginTransaction();

            try {
                $result = $work();
                $database->commit();

                return $result;
            } catch (Throwable $failure) {
                if ($database->inTransaction()) {
                    $database->rollBack();
                }

                throw $failure;
            }
        };

        return $database->inTransaction() ? $once() : Repository::retried($once);
    }

    /**
     * Mette un messaggio in coda e lascia le sue tracce.
     *
     * @return string uno degli esiti di Queue: chi manda un messaggio che non può mancare lo guarda
     */
    public function queueMail(string $to, string $subject, string $body, MailKind $kind, ?string $language = null): string
    {
        $outcome = $this->mailQueue()->queue(
            ['to' => $to, 'subject' => $subject, 'body' => $body, 'language' => $language ?? $this->language()],
            $this->logger->correlation(),
            $this->now(),
            $kind,
        );
        $accepted = $outcome === Queue::ACCEPTED;

        $this->logger->write(
            $accepted ? Logger::INFO : Logger::ERROR,
            Queue::EVENT,
            $accepted ? EventLog::SUCCESS : EventLog::FAILURE,
            'Messaggio in coda: ' . $outcome . '.',
        );
        $this->events()->record(Queue::EVENT, $accepted ? EventLog::SUCCESS : EventLog::FAILURE, $this->identity());

        return $outcome;
    }


    /** La lingua di chi chiede: quella del profilo, altrimenti quella di partenza. */
    public function language(): string
    {
        $user = $this->identity();

        if ($user === null) {
            return Language::DEFAULT;
        }

        return (new Users($this->database()))->languageOf($user);
    }

    /** Il registro delle azioni, costruito alla prima richiesta. */
    public function events(): EventLog
    {
        return $this->events ??= new EventLog($this->database(), $this->logger, $this->originPrint());
    }

    /** Il registro delle azioni sotto l'identificatore di un'altra richiesta, per il lavoro differito. */
    public function eventsFor(Logger $logger): EventLog
    {
        return new EventLog($this->database(), $logger, $this->originPrint());
    }

    /** Le sessioni aperte, di tutti. */
    public function sessions(): SessionStore
    {
        return $this->sessions ??= new SessionStore($this->database(), $this->events());
    }

    /**
     * Chiude ogni accesso aperto a nome di una persona: le sessioni su tutti i dispositivi e le chiavi dell'API.
     *
     * @return int quante sessioni si sono chiuse
     */
    public function closeAccesses(int $userId): int
    {
        $this->revokeKeys($userId);

        return $this->sessions()->revokeAll($userId);
    }

    /** Revoca le chiavi dell'API create da una persona e lascia la voce nel registro, se ce n'erano. */
    public function revokeKeys(int $userId): void
    {
        if ((new ApiTokens($this->database()))->revokeAllOf($userId, $this->now()) > 0) {
            $this->events()->record(ApiTokens::REVOKE_EVENT, EventLog::SUCCESS, $userId);
        }
    }

    /** Il contatore dei tentativi, costruito alla prima richiesta. */
    public function rateLimit(): RateLimit
    {
        return $this->limit ??= new RateLimit($this->database(), $this->events());
    }

    /** Dove si contano le richieste: il deposito condiviso se c'è, altrimenti la tabella. */
    public function counters(): Counters
    {
        return $this->counters ??= new SharedCounters(
            $this->shared,
            $this->logger,
            fn (): Counters => $this->rateLimit(),
        );
    }

    /** Il pepe delle password, con quello di prima della rotazione. Si ricava ogni volta, senza tenerne copia. */
    public function pepper(): Pepper
    {
        return Pepper::fromValues(
            $this->config->text(ConfigSchema::SECURITY_PASSWORD_PEPPER),
            $this->config->text(ConfigSchema::SECURITY_PASSWORD_PEPPER_PREVIOUS),
        );
    }

    /** Il conteggio delle richieste per rotta, diverso dal conteggio dei tentativi falliti. */
    public function throttle(): Throttle
    {
        return $this->throttle ??= new Throttle($this->counters(), $this->events());
    }

    /** La cifratura dei campi, con le chiavi ritirate per aprire i valori scritti prima di una sostituzione. */
    public function encryption(): Encryption
    {
        return $this->encryption ??= new Encryption(
            $this->key(),
            $this->config->items(ConfigSchema::SECURITY_RETIRED_KEYS),
        );
    }

    /** Lo spazio e il ruolo di chi è entrato; null se nessuno è riconosciuto. */
    public function membership(): ?Membership
    {
        if ($this->membershipKnown) {
            return $this->membership;
        }

        $this->membershipKnown = true;
        $own = $this->ownMembership();

        if ($own === null) {
            return null;
        }

        $observed = $this->impersonation();

        if ($observed === null) {
            return $this->membership = $own;
        }

        return $this->membership = new Membership($own->workspaceId, $observed['user'], $observed['role']);
    }

    /** Il proprio posto nello spazio, senza l'osservazione di mezzo. */
    public function ownMembership(): ?Membership
    {
        if ($this->ownMembershipKnown) {
            return $this->ownMembership;
        }

        $this->ownMembershipKnown = true;
        $identity = $this->identity();

        if ($identity === null) {
            return null;
        }

        return $this->ownMembership = Memberships::lookup($this->database(), $identity, $this->now());
    }

    /**
     * Segna la richiesta come chiamata dell'API, con il solo ruolo di lettura e gli ambiti della chiave.
     *
     * @param list<string> $scopes
     */
    public function asApiClient(int $userId, int $workspaceId, array $scopes): void
    {
        $this->apiClient = new Membership($workspaceId, $userId, Permissions::GUEST);
        $this->apiScopes = $scopes;
    }

    /** L'appartenenza di una chiamata dell'API, oppure null. */
    public function apiMembership(): ?Membership
    {
        return $this->apiClient;
    }

    /**
     * Chi si sta osservando adesso, oppure null.
     *
     * @return array{user: int, membership: int, until: int, role: string, name: string}|null
     */
    public function impersonation(): ?array
    {
        if ($this->impersonationKnown) {
            return $this->impersonation;
        }

        $this->impersonationKnown = true;
        $session = $this->session();

        if ($session === null) {
            return null;
        }

        $active = Impersonation::active((array) $session['data'], $this->now());

        if ($active === null) {
            return null;
        }

        $own = $this->ownMembership();

        if ($own === null || !$own->allows(Permissions::MEMBERS_WRITE)) {
            return null;
        }

        $found = (new Memberships($this->database(), $own))->find($active['membership'], $this->now());

        if (
            $found === null
            || $found['user'] !== $active['user']
            || Permissions::allows($found['role'], Permissions::MEMBERS_WRITE)
        ) {
            return null;
        }

        return $this->impersonation = [
            'user' => $active['user'],
            'membership' => $active['membership'],
            'until' => $active['until'],
            'role' => $found['role'],
            'name' => $found['name'],
        ];
    }

    /**
     * Comincia a guardare lo spazio con gli occhi di un invitato. Lo stato vive nella riga di questa sessione.
     *
     * @param array{user: int, membership: int, until: int} $observation
     * @return bool
     */
    public function observe(array $observation): bool
    {
        return $this->rewriteSession(Impersonation::stored($this->sessionData(), $observation));
    }

    /** Smette di osservare. */
    public function stopObserving(): bool
    {
        return $this->rewriteSession(Impersonation::cleared($this->sessionData()));
    }

    /**
     * I dati della sessione, vuoti se non c'è.
     *
     * @return array<string, mixed>
     */
    private function sessionData(): array
    {
        $session = $this->session();

        return $session === null ? [] : (array) $session['data'];
    }

    /**
     * Riscrive i dati della sessione e aggiorna la copia già letta.
     *
     * @param array<string, mixed> $data
     */
    private function rewriteSession(array $data): bool
    {
        $session = $this->session();

        if ($session === null) {
            return false;
        }

        if (!$this->sessions()->store((string) $session['id'], $data)) {
            return false;
        }

        $session['data'] = $data;
        $this->session = $session;
        $this->impersonationKnown = false;
        $this->impersonation = null;

        return true;
    }

    /** I parametri dello spazio, oppure null senza appartenenza. */
    public function settings(): ?Settings
    {
        $membership = $this->membership();

        if ($membership === null) {
            return null;
        }

        return $this->settings ??= new Settings($this->database(), $membership);
    }

    /** Se gli importi si scrivono velati, dal solo cookie. */
    public function concealed(): bool
    {
        return $this->concealed ??= Preferences::of($this->cookies())[Preferences::PRIVACY] === Preferences::PRIVACY_ON;
    }

    /** Un importo come lo vede chi guarda: la cifra con la valuta, o il velo. */
    public function amount(int $cents, string $currency): string
    {
        return $this->concealed() ? Formatter::veil($currency) : Formatter::amount($cents, $currency);
    }

    /**
     * Le preferenze visive della pagina: prima il cookie, poi il profilo.
     *
     * @return array<string, string>
     */
    public function preferences(): array
    {
        if ($this->preferences !== null) {
            return $this->preferences;
        }

        $presented = Preferences::presented($this->cookies());

        if ($presented !== null) {
            return $this->preferences = $presented;
        }

        $identity = $this->identity();

        if ($identity === null) {
            return $this->preferences = Preferences::fallback();
        }

        $preferences = Preferences::withProfile(
            Preferences::fallback(),
            (new Users($this->database()))->appearanceOf($identity),
        );

        Response::cookie(
            Preferences::COOKIE,
            Preferences::value($preferences),
            Preferences::options($this->now() + Preferences::LIFETIME_SECONDS),
        );

        return $this->preferences = $preferences;
    }

    /**
     * Il modulo delle preferenze visive, pronto da stampare.
     *
     * @return array{title: string, intro: string, submit: string, path: string, token: string, tokenField: string, groups: list<array{field: string, legend: string, hint: string, options: list<array{value: string, label: string, chosen: bool}>}>}
     */
    public function appearance(): array
    {
        $current = $this->preferences();
        $groups = [];

        foreach (Preferences::FORM_ORDER as $field) {
            $allowed = Preferences::VALUES[$field];
            $options = [];

            foreach ($allowed as $value) {
                $options[] = [
                    'value' => $value,
                    'label' => $this->text('view.' . $field . '.' . $value),
                    'chosen' => $current[$field] === $value,
                ];
            }

            $groups[] = [
                'field' => $field,
                'legend' => $this->text('view.' . $field . '.legend'),
                'hint' => $this->text('view.' . $field . '.hint'),
                'options' => $options,
            ];
        }

        return [
            'title' => $this->text('view.title'),
            'intro' => $this->text('view.intro'),
            'submit' => $this->text('view.submit'),
            'path' => Routes::SETTINGS_APPEARANCE,
            'token' => $this->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'groups' => $groups,
        ];
    }

    /**
     * L'aiuto che spiega un termine, da mettere accanto al punto in cui compare.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    public function glossary(string $term): array
    {
        $word = $this->text(self::GLOSSARY_TEXT . $term . '.term');
        $this->glossaryCount++;

        return [Component::GLOSSARY, [
            'id' => 'gloss-' . $term . '-' . $this->glossaryCount,
            'term' => $word,
            'definition' => $this->text(self::GLOSSARY_TEXT . $term . '.definition'),
            'label' => $this->text('glossary.open', ['term' => $word]),
        ]];
    }

    /** Il consiglio della settimana di un'area, già reso, oppure vuoto se l'area non ne ha. */
    public function advice(string $area): string
    {
        $tip = Tips::ofTheWeek($area, CalendarDate::today($this->now()));

        if ($tip === null) {
            return '';
        }

        return Component::render(Component::ADVICE, [
            'id' => 'advice-' . $area . '-' . $tip,
            'eyebrow' => $this->text('advice.card.eyebrow'),
            'title' => $this->text(self::ADVICE_TEXT . $area . '.' . $tip . '.title'),
            'text' => $this->text(self::ADVICE_TEXT . $area . '.' . $tip . '.text'),
            'more' => [
                'label' => $this->text(self::ADVICE_AREA_TEXT . $area . '.more'),
                'path' => Routes::ADVICE . '#' . Tips::anchorOf($area),
            ],
        ]);
    }

    /**
     * Le parole del glossario con la loro spiegazione, in ordine alfabetico.
     *
     * @return list<array{term: string, definition: string}>
     */
    public function glossaryEntries(): array
    {
        $entries = [];

        foreach ($this->text->all() as $key => $term) {
            if (!str_starts_with($key, self::GLOSSARY_TEXT) || !str_ends_with($key, '.term')) {
                continue;
            }

            $entries[] = [
                'term' => $term,
                'definition' => $this->text(substr($key, 0, -strlen('.term')) . '.definition'),
            ];
        }

        usort($entries, static fn (array $left, array $right): int => strcmp(mb_strtolower($left['term']), mb_strtolower($right['term'])));

        return $entries;
    }

    /** La prova di provenienza per i moduli di chi è entrato, oppure vuota. */
    public function csrfToken(): string
    {
        $session = $this->session();

        return $session === null ? '' : Csrf::tokenFor((string) $session['id'], $this->key());
    }

    /** Gli attributi delle preferenze visive, per l'elemento radice. */
    public function viewAttributes(): string
    {
        return Preferences::attributes($this->preferences(), $this->documentLanguage());
    }

    /** La lingua dell'installazione, quella del catalogo. */
    public function documentLanguage(): string
    {
        $language = Language::normalise($this->config->text(ConfigSchema::APP_LANGUAGE));

        return is_file(__DIR__ . '/../View/text/' . $language . '.php') ? $language : Language::DEFAULT;
    }

    /**
     * La sessione riconosciuta, oppure null. Aprirla conta come attività, salvo le letture passive.
     *
     * @return array<string, mixed>|null
     */
    public function session(): ?array
    {
        if ($this->sessionKnown) {
            return $this->session;
        }

        $this->sessionKnown = true;
        $presented = SessionCookie::presented($this->cookies());

        if ($presented !== null) {
            $this->session = $this->sessions()->open(
                $presented,
                $this->now(),
                !Routes::observesSession($this->path()) && !Session::passive((array) $this->request['server']),
                $this->userAgentPrint(),
            );
        }

        return $this->session;
    }

    /** Segna che l'identificativo di sessione è stato sostituito. Il cookie lo scrive il punto di ingresso. */
    public function replaceSession(string $identifier): void
    {
        $this->replacement = $identifier;
    }

    /** Segna che la sessione è finita. Il cookie lo scrive il punto di ingresso. */
    public function endSession(): void
    {
        $this->ended = true;
    }

    /** Se la sessione di questa richiesta è stata chiusa. */
    public function sessionEnded(): bool
    {
        return $this->ended;
    }

    /** L'identificativo che il browser deve tenere alla fine della richiesta. */
    public function sessionIdentifier(string $presented): string
    {
        return $this->replacement ?? $presented;
    }

    /** La persona che ha la sessione aperta, oppure null. */
    public function identity(): ?int
    {
        $session = $this->session();

        return $session === null ? null : (int) $session['user'];
    }

    /** Se chi chiede è chi gestisce l'installazione, cioè chi riceve gli allarmi. Mai durante un'osservazione. */
    public function operator(): bool
    {
        $identity = $this->identity();
        $operator = strtolower(trim($this->config->text(ConfigSchema::OPS_ALERT_EMAIL)));

        if ($identity === null || $operator === '' || $this->impersonation() !== null) {
            return false;
        }

        return hash_equals($operator, strtolower((new Users($this->database()))->emailOf($identity)));
    }

    /** Se il conto ha passato il varco del secondo fattore: in vigore, oppure esente. Senza sessione, no. */
    public function secondFactorSettled(): bool
    {
        $session = $this->session();

        return $session !== null
            && (($session['armed'] ?? false) === true || ($session['waived'] ?? false) === true);
    }

    /** Il valore da cui si ricava la prova di provenienza: la sessione, il tagliando del modulo, oppure null. */
    public function csrfSubject(): ?string
    {
        $session = $this->session();

        if ($session !== null) {
            return (string) $session['id'];
        }

        $ticket = FormTicket::presented($this->cookies());

        return $ticket === null ? null : FormTicket::fingerprint($ticket);
    }

    /** L'identificativo dell'operazione dell'invio, già controllato nella forma, oppure null. */
    public function operationKey(): ?string
    {
        return Idempotency::presented(
            $this->accepted(Validator::FORM),
            (array) $this->request['server'],
        );
    }

    /** Il tagliando dei moduli pubblici, riusato se ancora valido. */
    public function formTicket(): string
    {
        $presented = FormTicket::presented($this->cookies());

        if ($presented !== null) {
            return $presented;
        }

        $ticket = FormTicket::newTicket();
        Response::cookie(
            FormTicket::NAME,
            $ticket,
            FormTicket::options($this->now() + FormTicket::LIFETIME_SECONDS),
        );

        return $ticket;
    }

    /** Il segreto dell'installazione. */
    public function key(): string
    {
        return $this->config->text(ConfigSchema::SECURITY_ENCRYPTION_KEY);
    }

    /**
     * Le chiavi ritirate, ancora valide per riconoscere un'impronta di prima.
     *
     * @return list<string>
     */
    public function retiredKeys(): array
    {
        return $this->config->items(ConfigSchema::SECURITY_RETIRED_KEYS);
    }

    /** L'impronta dell'indirizzo da cui arriva la richiesta. */
    public function originPrint(): string
    {
        return $this->fingerprintOf(
            Inbound::client((array) $this->request['server'], $this->config->items(ConfigSchema::APP_ALLOWED_PROXIES)),
            Fingerprint::ORIGIN,
        );
    }

    /** L'impronta della rete da cui arriva la richiesta, vuota se l'indirizzo non si riconosce. */
    public function networkPrint(): string
    {
        $network = Inbound::network(
            Inbound::client((array) $this->request['server'], $this->config->items(ConfigSchema::APP_ALLOWED_PROXIES)),
        );

        return $network === '' ? '' : $this->fingerprintOf($network, Fingerprint::NETWORK);
    }

    /** L'impronta di un indirizzo di posta, anche se non c'è un conto. */
    public function identityPrint(string $email): string
    {
        return $this->fingerprintOf($email, Fingerprint::IDENTITY);
    }

    /** L'impronta di chi ha una sessione, per seguirlo anche se cambia rete. */
    public function userPrint(int $userId): string
    {
        return $this->fingerprintOf((string) $userId, Fingerprint::USER);
    }

    /** L'impronta della stringa del browser, oppure null. */
    public function userAgentPrint(): ?string
    {
        $agent = $this->userAgent();

        return $agent === null ? null : $this->fingerprintOf($agent, Fingerprint::USER_AGENT);
    }

    /**
     * Il dispositivo di chi chiede in tre parole di insiemi chiusi.
     *
     * @return array{browser: string, platform: string, kind: string}
     */
    public function device(): array
    {
        return Device::describe($this->userAgent());
    }

    /**
     * Il dispositivo detto in una frase.
     *
     * @param array{browser: string, platform: string, kind: string} $device
     */
    public function deviceText(array $device): string
    {
        if (
            !Device::known(Device::BROWSER, $device[Device::BROWSER])
            && !Device::known(Device::PLATFORM, $device[Device::PLATFORM])
            && !Device::known(Device::KIND, $device[Device::KIND])
        ) {
            return $this->text('sessions.device.unknown');
        }

        return $this->text('sessions.device', [
            'browser' => $this->text('sessions.browser.' . $device[Device::BROWSER]),
            'platform' => $this->text('sessions.platform.' . $device[Device::PLATFORM]),
            'kind' => $this->text('sessions.kind.' . $device[Device::KIND]),
        ]);
    }

    /** Il nome con cui il browser si presenta, oppure null. */
    private function userAgent(): ?string
    {
        $agent = ((array) $this->request['server'])['HTTP_USER_AGENT'] ?? null;

        return is_string($agent) && $agent !== '' ? $agent : null;
    }

    /** L'impronta con chiave di un valore, per ricordarlo senza conservarlo. */
    private function fingerprintOf(string $value, string $context): string
    {
        return Fingerprint::of($value, $context, $this->key());
    }
}
