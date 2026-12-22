<?php
declare(strict_types=1);

namespace Wf\Core;

use RuntimeException;

/** La tabella delle rotte: un percorso che non c'è dà 404, e ogni rotta dichiara permesso e frequenza senza predefiniti. */
final class Routes
{
    public const OPEN = RoutePermission::Open->value;
    public const AUTHENTICATED = RoutePermission::Authenticated->value;

    /** Il permesso dell'innesco delle attività periodiche: niente sessione, l'autorità è un segreto. */
    public const TRIGGER = RoutePermission::Trigger->value;

    /** Il permesso di un punto di raccolta dei rilievi del browser: niente sessione e niente token. */
    public const COLLECTION = RoutePermission::Collection->value;

    /** Il permesso di una rotta dell'API pubblica, autenticata da una chiave e non da una sessione. */
    public const API = RoutePermission::Api->value;

    /** I soli permessi che una rotta può dichiarare. */
    public const PERMISSIONS = [self::OPEN, self::AUTHENTICATED, self::TRIGGER, self::COLLECTION, self::API];

    /** La radice dell'API pubblica, con la versione nel percorso. */
    public const API_ROOT = '/api';
    public const API_V1 = self::API_ROOT . '/v1';
    public const API_ACCOUNTS = self::API_V1 . '/conti';
    public const API_MOVEMENTS = self::API_V1 . '/movimenti';
    public const API_GOALS = self::API_V1 . '/obiettivi';
    public const API_EXPENSES = self::API_V1 . '/spese';

    /** Gli ambiti di sola lettura dell'API, uno per risorsa. */
    public const API_SCOPE_ACCOUNTS = ApiScope::Accounts->value;
    public const API_SCOPE_MOVEMENTS = ApiScope::Movements->value;
    public const API_SCOPE_GOALS = ApiScope::Goals->value;

    /** Per quanti giorni una versione superata resta in servizio: sei mesi. */
    public const API_SUNSET_DAYS = 180;

    /** La data di fine degli elementi in via di dismissione, oggi solo l'elenco delle spese. */
    public const API_EXPENSES_SUNSET = '2026-12-31';

    /** Una pagina che si apre navigando e costa quanto una schermata. */
    public const READ = RouteLimit::Read->value;

    /** Gli elenchi paginati: un tetto più stretto, perché ogni richiesta dà molte righe. */
    public const LISTING = RouteLimit::Listing->value;

    /** Una pagina raggiunta per nome, come la scheda di una riga: tetto più basso contro la raccolta. */
    public const LOOKUP = RouteLimit::Lookup->value;

    /** Un invio che cambia lo stato. */
    public const WRITE = RouteLimit::Write->value;

    /** La richiesta che legge o scrive tutti i dati di qualcuno: il tetto più basso. */
    public const BULK = RouteLimit::Bulk->value;

    /** Il rilievo che un browser consegna a un punto di raccolta. */
    public const REPORT = RouteLimit::Report->value;

    /** Le classi di frequenza ammesse; i numeri stanno in Wf\Security\Throttle. */
    public const LIMITS = [self::READ, self::LISTING, self::LOOKUP, self::WRITE, self::BULK, self::REPORT];

    /** Una pagina che legge poco: il tetto di latenza più stretto. */
    public const SIMPLE = RouteBudget::Simple->value;

    /** Una pagina che legge un insieme: il tetto cresce con ciò che si possiede. */
    public const COMPOSED = RouteBudget::Composed->value;

    /** Un invio che cambia lo stato, con la scrittura e il registro che porta con sé. */
    public const MUTATION = RouteBudget::Mutation->value;

    /** Quello che legge o scrive tutto: nessun tetto di latenza, lo difende quello di frequenza. */
    public const DEFERRED = RouteBudget::Deferred->value;

    /** Le classi di latenza ammesse, distinte da quelle di frequenza. */
    public const BUDGETS = [self::SIMPLE, self::COMPOSED, self::MUTATION, self::DEFERRED];

    /** Una rotta che si serve anche sotto carico: entrare, vedere il quadro, salvare. */
    public const CRITICAL = RoutePriority::Critical->value;

    /** Una rotta che sotto carico si rimanda: costosa, senza perdite, e chi la chiede può aspettare. */
    public const SHEDDABLE = RoutePriority::Sheddable->value;

    /**
     * Le priorità di carico ammesse, senza predefinito.
     *
     * @var list<string>
     */
    public const PRIORITIES = [self::CRITICAL, self::SHEDDABLE];

    /** I millisecondi di ogni classe sul novantacinquesimo percentile; la quarta non ha tetto. */
    public const BUDGET_MILLISECONDS = [
        self::SIMPLE => 200,
        self::COMPOSED => 500,
        self::MUTATION => 1000,
    ];

    /** Quanti di quei millisecondi possono andare al database: la metà. */
    public const BUDGET_DATABASE_MILLISECONDS = [
        self::SIMPLE => 100,
        self::COMPOSED => 250,
        self::MUTATION => 500,
    ];

    /** Quante istruzioni al massimo una pagina manda al database. */
    public const BUDGET_STATEMENTS = 19;

    /** Il tetto del Largest Contentful Paint, in millisecondi sul settantacinquesimo percentile. */
    public const BUDGET_LCP_MILLISECONDS = 2500;

    /** Quanti byte, non compressi, pesano al più i fogli di stile che una schermata riceve: 60 KiB. */
    public const BUDGET_CSS_BYTES = 61440;

    /** Quanti byte, non compressi, pesano al più gli script che una schermata riceve: 100 KiB. */
    public const BUDGET_JS_BYTES = 102400;

    /** I soli metodi HTTP che l'applicazione serve. */
    public const METHODS = ['GET', 'POST'];

    /** I campi obbligatori di ogni rotta, tutti e soli: nessuno in più, nessuno in meno. */
    public const FIELDS = ['method', 'path', 'controller', 'action', 'permission', 'priority', 'budget', 'csrf', 'limit'];

    /** I campi facoltativi di una rotta: ambito e dismissione, solo per l'API. */
    public const OPTIONAL_FIELDS = ['scope', 'sunset'];

    /** I percorsi e i parametri che l'applicazione conosce per nome. */
    public const HOME = '/';
    public const SIGN_IN = '/accesso';
    public const SIGN_UP = '/registrazione';
    public const VERIFY = '/verifica';
    public const NOTICE = '/informativa';
    public const STATEMENT = '/accessibilita';
    public const TERMS = '/termini';
    public const HELP = '/aiuto';
    public const RECOVER = '/recupero';
    public const RESET = '/reimposta';
    public const PROFILE = '/profilo';

    /** L'indirizzo che sveglia le attività periodiche, protetto dal segreto e non dal nome. */
    public const TRIGGER_PATH = '/innesco';

    /** I conti e la scheda di uno solo; gli invii stanno sotto il ramo, con l'identificativo nel corpo. */
    public const ACCOUNTS = '/conti';
    public const ACCOUNT = self::ACCOUNTS . '/' . Router::PARAMETER . self::IDENTIFIER;
    public const ACCOUNTS_SAVE = self::ACCOUNTS . '/salva';
    public const ACCOUNTS_ARCHIVE = self::ACCOUNTS . '/archivia';
    public const ACCOUNTS_RESTORE = self::ACCOUNTS . '/ripristina';
    public const ACCOUNTS_BALANCES = self::ACCOUNTS . '/saldi';

    /** I due invii che salvano e tolgono una vista di un elenco. */
    public const VIEW_SAVE_SUFFIX = '/vista';
    public const VIEW_FORGET_SUFFIX = '/vista/togli';
    public const ACCOUNTS_VIEW_SAVE = self::ACCOUNTS . self::VIEW_SAVE_SUFFIX;
    public const ACCOUNTS_VIEW_FORGET = self::ACCOUNTS . self::VIEW_FORGET_SUFFIX;

    /** I movimenti e la scheda di uno solo; gli invii stanno sotto il ramo con il nome del gesto. */
    public const MOVEMENTS = '/movimenti';
    public const MOVEMENT = self::MOVEMENTS . '/' . Router::PARAMETER . self::IDENTIFIER;
    public const MOVEMENTS_SAVE = self::MOVEMENTS . '/salva';
    /** L'esportazione e l'importazione dei movimenti, prima del segmento variabile. */
    public const MOVEMENTS_CSV = self::MOVEMENTS . '/tabella';
    public const MOVEMENTS_IMPORT = self::MOVEMENTS . '/importazione';
    public const MOVEMENTS_TEMPLATE = self::MOVEMENTS_IMPORT . '/modello';

    public const MOVEMENTS_STATE = self::MOVEMENTS . '/stato';
    public const MOVEMENTS_ESSENTIAL = self::MOVEMENTS . '/necessita';
    public const MOVEMENTS_SALARY_ANSWER = self::MOVEMENTS . '/non-stipendio';
    public const MOVEMENTS_AMOUNT = self::MOVEMENTS . '/importo';
    public const MOVEMENTS_DELETE = self::MOVEMENTS . '/elimina';
    public const MOVEMENTS_VIEW_SAVE = self::MOVEMENTS . self::VIEW_SAVE_SUFFIX;
    public const MOVEMENTS_VIEW_FORGET = self::MOVEMENTS . self::VIEW_FORGET_SUFFIX;

    /** Gli obiettivi e la scheda di uno solo, con la forma di conti e movimenti. */
    public const GOALS = '/obiettivi';
    public const GOAL = self::GOALS . '/' . Router::PARAMETER . self::IDENTIFIER;
    public const GOALS_SAVE = self::GOALS . '/salva';
    public const GOALS_STATE = self::GOALS . '/stato';
    public const GOALS_DELETE = self::GOALS . '/elimina';

    /** Gli scenari, la scheda di uno solo e il confronto fra due; chi si confronta sta nella ricerca. */
    public const SCENARIOS = '/scenari';
    public const SCENARIOS_COMPARE = self::SCENARIOS . '/confronto';
    public const SCENARIOS_SAVE = self::SCENARIOS . '/salva';
    public const SCENARIOS_DELETE = self::SCENARIOS . '/elimina';
    public const SCENARIO = self::SCENARIOS . '/' . Router::PARAMETER . self::IDENTIFIER;

    /** I finanziamenti e la scheda di uno solo; il simulatore è la pagina dell'elenco con i numeri nella ricerca. */
    public const LOANS = '/finanziamenti';
    public const LOANS_SAVE = self::LOANS . '/salva';
    public const LOANS_DELETE = self::LOANS . '/elimina';
    public const LOANS_INSTALMENT = self::LOANS . '/rata';
    public const LOAN = self::LOANS . '/' . Router::PARAMETER . self::IDENTIFIER;

    /** Come risparmiare: la busta della settimana, le spese che non arrivano ogni mese e i consigli per area. */
    public const ADVICE = '/risparmio';

    /** Il cestino e l'invio che riporta fuori una riga. */
    public const TRASH = '/cestino';
    public const TRASH_RESTORE = self::TRASH . '/ripristina';
    public const TRASH_RESTORE_MANY = self::TRASH . '/ripristina-scelte';

    /** La libreria dei componenti, solo con il marcatore di sviluppo acceso. */
    public const COMPONENTS = '/componenti';

    /** Le impostazioni e i due invii che le scrivono: i numeri del calcolo e le preferenze visive. */
    public const SETTINGS = '/impostazioni';
    public const SETTINGS_SAVE = self::SETTINGS . '/salva';
    public const SETTINGS_APPEARANCE = self::SETTINGS . '/aspetto';
    public const SETTINGS_BOARD = self::SETTINGS . '/quadro';
    public const SETTINGS_NAME = self::SETTINGS . '/nome';

    /** Il comando che nasconde o mostra gli importi da ogni schermata. */
    public const SETTINGS_PRIVACY = self::SETTINGS . '/riservatezza';

    /** La schermata delle chiavi dell'API e le sue due azioni. */
    public const SETTINGS_API = self::SETTINGS . '/api';
    public const SETTINGS_API_REVOKE = self::SETTINGS_API . '/revoca';

    /** Il campo che nomina quale chiave si revoca, e quelli con cui una nasce. */
    public const API_KEY_FIELD = 'chiave';
    public const API_NAME_FIELD = 'nome';
    public const API_SCOPE_FIELD = 'ambito';
    public const API_LIFETIME_FIELD = 'durata';

    /** L'esportazione dei propri dati, generata e trasmessa nella stessa richiesta. */
    public const EXPORT = self::SETTINGS . '/esportazione';

    /** Il cambio dell'indirizzo di posta; la conferma è aperta, con navigazione e invio separati. */
    public const ADDRESS = self::SETTINGS . '/indirizzo';
    public const ADDRESS_CONFIRM = '/indirizzo';
    public const ADDRESS_CONFIRM_PATH = self::ADDRESS_CONFIRM . '/' . Router::PARAMETER . self::TOKEN;

    /** Il ritorno del conto a com'era prima di un cambio delle difese, dal collegamento dell'avviso. */
    public const RECLAIM = '/riprendi';
    public const RECLAIM_PATH = self::RECLAIM . '/' . Router::PARAMETER . self::TOKEN;

    /** La chiusura del conto, riservata, e la riapertura, aperta e con il valore nel percorso. */
    public const CLOSURE = self::SETTINGS . '/chiusura';
    public const REOPEN = '/riapertura';
    public const REOPEN_PATH = self::REOPEN . '/' . Router::PARAMETER . self::TOKEN;

    /** L'uscita, solo in POST. */
    public const SIGN_OUT = '/uscita';

    /** Quanto resta alla sessione, letto senza rinnovarla. */
    public const SESSION = '/sessione';

    /** Le sessioni aperte e i tre invii che le governano. */
    public const SESSIONS = self::PROFILE . '/sessioni';
    public const SESSIONS_REVOKE = self::SESSIONS . '/revoca';
    public const SESSIONS_REVOKE_ALL = self::SESSIONS . '/tutte';
    public const SESSIONS_LIMIT = self::SESSIONS . '/tetto';

    /** I membri dello spazio e i tre gesti che lo cambiano. */
    public const MEMBERS = self::SETTINGS . '/membri';
    public const MEMBERS_INVITE = self::MEMBERS . '/invita';
    public const MEMBERS_WITHDRAW = self::MEMBERS . '/ritira';
    public const MEMBERS_ROLE = self::MEMBERS . '/ruolo';
    public const MEMBERS_REMOVE = self::MEMBERS . '/togli';

    /** I due invii che cominciano e finiscono la vista con gli occhi di un invitato. */
    public const MEMBERS_OBSERVE = self::MEMBERS . '/osserva';
    public const MEMBERS_RESTORE = self::MEMBERS . '/torna';

    /** L'invio con cui chi guarda chiede di poter scrivere. */
    public const MEMBERS_REQUEST = self::MEMBERS . '/richiesta';

    /** Le operazioni distruttive che aspettano il consenso di un secondo proprietario, e i tre gesti che le governano. */
    public const APPROVALS = self::SETTINGS . '/conferme';
    public const APPROVALS_REQUEST = self::APPROVALS . '/chiedi';
    public const APPROVALS_GRANT = self::APPROVALS . '/concedi';
    public const APPROVALS_WITHDRAW = self::APPROVALS . '/ritira';

    /** Il nome del valore che dice di quale operazione distruttiva si parla. */
    public const OPERATION = 'operazione';

    /** Dove si accetta un invito: aperta, perché ci arriva chi non ha ancora un conto. */
    public const INVITATION = '/invito';

    /** Il registro delle proprie attività: si guarda e non si tocca. */
    public const ACTIVITY = self::PROFILE . '/registro';

    /** La ricerca unica, con il testo nell'indirizzo. */
    public const SEARCH = '/cerca';
    public const SEARCH_TEXT = 'testo';

    /** L'avvio guidato e i dati di esempio; il passo sta nell'indirizzo. */
    public const START = '/avvio';
    public const START_STEP = 'passo';
    public const START_INCOME = self::START . '/reddito';
    public const START_ACCOUNT = self::START . '/conto';
    public const START_EXPENSE = self::START . '/spesa';
    public const START_PLANT = self::START . '/esempi';
    public const START_UPROOT = self::START . '/togli-esempi';

    /** Quale codice sta girando, riservata a chi è entrato. */
    public const VERSION = '/versione';

    /** Le due sonde, di vita e di prontezza, e la pagina della diagnostica. */
    public const LIVENESS = '/stato';
    public const READINESS = self::LIVENESS . '/completo';
    public const DIAGNOSTICS = '/diagnostica';

    /** Le misure aggregate e il rilievo con cui il browser consegna le sue. */
    public const METRICS = '/metriche';
    public const METRICS_REPORT = self::METRICS . '/rilievo';

    /** Dove il browser consegna i rifiuti della politica dei contenuti; non si rimanda sotto carico. */
    public const VIOLATIONS = '/violazioni';

    /** La chiusura delle sessioni chiesta dal messaggio di un accesso nuovo: aperta, con navigazione e invio. */
    public const REVOKE = '/revoca';
    public const REVOKE_PATH = self::REVOKE . '/' . Router::PARAMETER . self::TOKEN;

    /** Il cambio di password di chi è già dentro. */
    public const PROFILE_PASSWORD = self::PROFILE . '/password';

    /** Il secondo passo dell'accesso. */
    public const SECOND_FACTOR = self::SIGN_IN . '/codice';

    /** La schermata del secondo fattore e le sue tre azioni; solo toglierlo chiede la password. */
    public const PROFILE_SECOND_FACTOR = self::PROFILE . '/secondo-fattore';
    public const PROFILE_SECOND_FACTOR_CONFIRM = self::PROFILE_SECOND_FACTOR . '/conferma';
    public const PROFILE_SECOND_FACTOR_REMOVE = self::PROFILE_SECOND_FACTOR . '/rimuovi';

    /** L'accesso con una chiave legata al dispositivo. */
    public const SIGN_IN_PASSKEY = self::SIGN_IN . '/chiave';

    /** La schermata delle chiavi legate al dispositivo; aggiungerle o toglierle chiede la password. */
    public const PROFILE_PASSKEYS = self::PROFILE . '/chiavi';
    public const PROFILE_PASSKEYS_REMOVE = self::PROFILE_PASSKEYS . '/rimuovi';
    public const PROFILE_PASSWORD_OFF = self::PROFILE_PASSWORD . '/spegni';
    public const PROFILE_PASSWORD_ON = self::PROFILE_PASSWORD . '/accendi';

    /**
     * Metodo e percorso di ciò che resta raggiungibile finché il secondo fattore non è in vigore.
     *
     * @var list<string>
     */
    public const SECOND_FACTOR_SETUP = [
        'GET ' . self::PROFILE_SECOND_FACTOR,
        'POST ' . self::PROFILE_SECOND_FACTOR,
        'POST ' . self::PROFILE_SECOND_FACTOR_CONFIRM,
        'POST ' . self::SIGN_OUT,
    ];

    /**
     * Metodo e percorso delle azioni la cui prova di provenienza si spende una volta sola.
     *
     * @var list<string>
     */
    public const SINGLE_USE = [
        'POST ' . self::CLOSURE,
        'POST ' . self::PROFILE_PASSWORD,
        'POST ' . self::PROFILE_SECOND_FACTOR_REMOVE,
        'POST ' . self::MEMBERS_REMOVE,
        'POST ' . self::MEMBERS_ROLE,
        'POST ' . self::SIGN_IN_PASSKEY,
        'POST ' . self::PROFILE_PASSKEYS_REMOVE,
        'POST ' . self::PROFILE_PASSWORD_OFF,
        'POST ' . self::PROFILE_PASSWORD_ON,
    ];

    /** Il percorso con il valore del collegamento di reimpostazione, che non va nella stringa di ricerca. */
    public const RESET_PATH = self::RESET . '/' . Router::PARAMETER . self::TOKEN;

    /** Il file del lavoratore di servizio, alla radice perché il suo campo d'azione parte da lì. */
    public const SERVICE_WORKER = '/sw.js';

    /** Il parametro che conserva la pagina chiesta prima dell'accesso. */
    public const DESTINATION = 'destinazione';

    /** Il parametro con la ricerca della pagina di partenza, per tornarci con gli stessi filtri. */
    public const BACK_QUERY = 'query';

    /** Il parametro con la riga appena cancellata, da offrire di riportare indietro. */
    public const UNDO = 'annulla';

    /** Il parametro con cui il secondo passo dell'accesso sceglie il codice di rientro. */
    public const CODE_METHOD = 'usa';
    public const CODE_RECOVERY = 'rientro';

    /** Il nome del valore con cui un collegamento arrivato per posta si identifica. */
    public const TOKEN = 'token';

    /** Il nome del valore che nomina una riga dentro il percorso della sua scheda. */
    public const IDENTIFIER = 'id';

    /** Il parametro che restringe l'elenco a un'etichetta, nella forma normalizzata. */
    public const LABEL = 'etichetta';

    /** Il filtro di un elenco e i suoi valori, nella stringa di ricerca. */
    public const FILTER = 'stato';
    public const FILTER_ARCHIVED = ListFilter::Archived->value;
    public const FILTER_PAUSED = ListFilter::Paused->value;
    public const FILTER_REACHED = ListFilter::Reached->value;
    public const FILTER_ABANDONED = ListFilter::Abandoned->value;

    /** Il verso di un movimento ricorrente; assente vuol dire uscite. */
    public const DIRECTION = 'verso';
    public const DIRECTION_INCOMING = 'entrate';

    /** Ordinamento, righe per pagina e colonne visibili, nell'indirizzo: `ordine=-importo,nome`. */
    public const SORT = 'ordine';
    public const ROWS = 'righe';
    public const COLUMNS = 'colonne';

    /** Le colonne con cui l'elenco dei conti si ordina e quelle che si possono nascondere. */
    public const SORT_POSITION = AccountSort::Position->value;
    public const SORT_BALANCE = AccountSort::Balance->value;
    public const COLUMN_TYPE = AccountColumn::Type->value;
    public const COLUMN_LIQUIDITY = AccountColumn::Liquidity->value;
    public const COLUMN_POSITION = AccountColumn::Position->value;

    /** Le colonne con cui l'elenco dei movimenti si ordina e quelle che si possono nascondere. */
    public const SORT_AMOUNT = MovementSort::Amount->value;
    public const SORT_SHARE = MovementSort::Share->value;
    public const COLUMN_CATEGORY = MovementColumn::Category->value;
    public const COLUMN_FREQUENCY = MovementColumn::Frequency->value;
    public const COLUMN_WHEN = MovementColumn::When->value;
    public const COLUMN_SHARE = MovementColumn::Share->value;

    /** Il movimento da cui il modulo nasce già compilato, per duplicarlo. */
    public const COPY = 'copia';

    /** I due lati di un confronto e l'obiettivo su cui si misurano i mesi. */
    public const FIRST_SIDE = 'primo';
    public const SECOND_SIDE = 'secondo';
    public const BASE_SIDE = 'base';
    public const TARGET = 'obiettivo';

    /** I cinque numeri di una simulazione di finanziamento e l'anno del piano guardato. */
    public const LOAN_PRINCIPAL = 'capitale';
    public const LOAN_RATE = 'tasso';
    public const LOAN_TERM = 'durata';
    public const LOAN_FEES = 'spese';
    public const LOAN_START = 'inizio';
    public const YEAR = 'anno';

    /** Il segnalibro con cui un elenco riprende da dove si era interrotto. */
    public const CURSOR = 'pagina';

    /** Gli estremi di una finestra di tempo e il gruppo di attività del registro, nella ricerca. */
    public const SINCE = 'dal';
    public const UNTIL = 'al';
    public const KIND = 'tipo';

    /** I due lati di un confronto fra revisioni, nella ricerca. */
    public const BASELINE = 'prima';
    public const CANDIDATE = 'dopo';

    /** I cinque valori che il browser consegna dopo aver dipinto, senza identificativo di visita. */
    public const MEASURED_PATH = 'percorso';
    public const MEASURED_MILLIS = 'tempo';
    public const SCREEN_WIDTH = 'schermo';
    public const DEGRADATIONS = 'spegnimenti';
    public const BLOCKED_MILLIS = 'bloccato';

    /** Il parametro con l'esito di un modulo pubblico; non dice mai se un indirizzo ha un conto. */
    public const OUTCOME = 'esito';
    public const REFUSED = SubmitOutcome::Refused->value;
    public const SENT = SubmitOutcome::Sent->value;
    public const INVALID = SubmitOutcome::Invalid->value;
    public const STALE = SubmitOutcome::Stale->value;

    /** Il dominio dell'indirizzo non riceve posta: esito a sé, perché la correzione è diversa. */
    public const UNREACHABLE = SubmitOutcome::Unreachable->value;

    /** La password scelta è fra quelle troppo diffuse: esito a sé, perché allungarla non serve. */
    public const TOO_COMMON = SubmitOutcome::TooCommon->value;
    public const RESET_DONE = SubmitOutcome::ResetDone->value;

    /** Gli esiti delle schermate di chi è già entrato. */
    public const CHANGED = SubmitOutcome::Changed->value;
    public const MISMATCH = SubmitOutcome::Mismatch->value;

    /** I due esiti della chiusura del conto, mostrati dal modulo di accesso. */
    public const CLOSED_ACCOUNT = SubmitOutcome::ClosedAccount->value;
    public const REOPENED = SubmitOutcome::Reopened->value;

    /** L'esito della chiusura delle sessioni da un collegamento: la password va cambiata. */
    public const REVOKED = SubmitOutcome::Revoked->value;

    /** La sessione è scaduta o si è chiusa in un'altra scheda. */
    public const SESSION_EXPIRED = SubmitOutcome::SessionExpired->value;
    public const CLOSED_ELSEWHERE = SubmitOutcome::Elsewhere->value;

    /** L'uscita è avvenuta. */
    public const SIGNED_OUT = SubmitOutcome::SignedOut->value;

    /** L'indirizzo nuovo è in vigore. */
    public const ADDRESS_CHANGED = SubmitOutcome::AddressChanged->value;

    /** Il conto è tornato com'era prima di un cambio, e aspetta una password nuova. */
    public const RECLAIMED = SubmitOutcome::Reclaimed->value;

    /** L'esito delle preferenze visive: uno solo, perché un valore non ammesso torna al predefinito. */
    public const VIEW_SAVED = SubmitOutcome::ViewSaved->value;

    /** I due esiti del nome del profilo: salvato o rifiutato. */
    public const NAME_SAVED = SubmitOutcome::NameSaved->value;
    public const NAME_REFUSED = SubmitOutcome::NameRefused->value;

    /** L'esito del riordino dei riquadri del quadro. */
    public const BOARD_SAVED = SubmitOutcome::BoardSaved->value;

    /** Gli esiti dell'avvio guidato. */
    public const STARTED = SubmitOutcome::Started->value;
    public const PLANTED = SubmitOutcome::Planted->value;
    public const UPROOTED = SubmitOutcome::Uprooted->value;

    /** Gli esiti delle schermate dei conti; l'elenco pieno è un limite raggiunto. */
    public const CREATED = SubmitOutcome::Created->value;
    public const SAVED = SubmitOutcome::Saved->value;
    public const ARCHIVED = SubmitOutcome::Archived->value;
    public const RESTORED = SubmitOutcome::Restored->value;
    public const FULL = SubmitOutcome::Full->value;

    /** Gli esiti delle viste salvate di un elenco. */
    public const VIEW_STORED = SubmitOutcome::ViewStored->value;
    public const VIEW_REPLACED = SubmitOutcome::ViewReplaced->value;
    public const VIEW_FORGOTTEN = SubmitOutcome::ViewForgotten->value;
    public const VIEW_UNNAMED = SubmitOutcome::ViewUnnamed->value;
    public const VIEWS_FULL = SubmitOutcome::ViewsFull->value;

    /** Gli esiti del ritorno di più righe insieme, che può riuscire a metà. */
    public const RESTORED_MANY = SubmitOutcome::RestoredMany->value;
    public const RESTORED_PART = SubmitOutcome::RestoredPart->value;

    /** Gli esiti delle schermate dei movimenti. */
    public const SUSPENDED = SubmitOutcome::Suspended->value;
    public const RESUMED = SubmitOutcome::Resumed->value;
    public const NEEDED = SubmitOutcome::Needed->value;
    public const GIVEUP = SubmitOutcome::Giveup->value;
    public const REVERTED = SubmitOutcome::Reverted->value;
    public const DELETED = SubmitOutcome::Deleted->value;

    /** Il gesto non è passato perché la riga era cambiata altrove. */
    public const ELSEWHERE = SubmitOutcome::Elsewhere->value;

    /** I due esiti dei soli obiettivi; il raggiungimento è una buona notizia a sé. */
    public const REACHED = SubmitOutcome::Reached->value;
    public const ABANDONED = SubmitOutcome::Abandoned->value;

    /** Gli esiti della schermata delle sessioni. */
    public const CLOSED = SubmitOutcome::Closed->value;
    public const CLOSED_ALL = SubmitOutcome::ClosedAll->value;
    public const LIMIT_SAVED = SubmitOutcome::LimitSaved->value;
    public const GONE = SubmitOutcome::Gone->value;

    /** Il nome dello scenario da riportare è già di un'altra riga. */
    public const TAKEN = SubmitOutcome::Taken->value;

    /** Gli esiti dei gesti sui membri, compreso il rifiuto dell'ultimo proprietario. */
    public const INVITED = SubmitOutcome::Invited->value;
    public const INVITES_SPENT = SubmitOutcome::InvitesSpent->value;
    public const WITHDRAWN = SubmitOutcome::Withdrawn->value;
    public const ROLE_SAVED = SubmitOutcome::RoleSaved->value;
    public const REMOVED = SubmitOutcome::Removed->value;
    public const LAST_OWNER = SubmitOutcome::LastOwner->value;
    public const MEMBER_TAKEN = SubmitOutcome::MemberTaken->value;
    public const JOINED = SubmitOutcome::Joined->value;
    public const OBSERVING = SubmitOutcome::Observing->value;
    public const OBSERVE_REFUSED = SubmitOutcome::ObserveRefused->value;
    public const RESTORED_SELF = SubmitOutcome::RestoredSelf->value;
    public const ACCESS_REQUESTED = SubmitOutcome::AccessRequested->value;
    public const ACCESS_PENDING = SubmitOutcome::AccessPending->value;

    /** Gli esiti del secondo fattore, con il codice sbagliato a sé. */
    public const ARMED = SubmitOutcome::Armed->value;
    public const DISARMED = SubmitOutcome::Disarmed->value;
    public const CODE_MISMATCH = SubmitOutcome::CodeMismatch->value;

    /** Gli esiti delle chiavi legate al dispositivo, con la chiave rifiutata a sé. */
    public const KEY_ADDED = SubmitOutcome::KeyAdded->value;
    public const KEY_REMOVED = SubmitOutcome::KeyRemoved->value;
    public const KEY_REFUSED = SubmitOutcome::KeyRefused->value;
    public const KEYS_FEW = SubmitOutcome::KeysFew->value;
    public const KEY_UNREGISTERED = SubmitOutcome::KeyUnregistered->value;
    public const KEY_LAST = SubmitOutcome::KeyLast->value;
    public const PASSWORD_OFF = SubmitOutcome::PasswordOff->value;
    public const PASSWORD_ON = SubmitOutcome::PasswordOn->value;

    /** Gli esiti della schermata delle credenziali dell'API. */
    public const KEY_CREATED = SubmitOutcome::KeyCreated->value;
    public const API_REVOKED = SubmitOutcome::ApiRevoked->value;

    /** L'esito della rata di un finanziamento aggiunta alle uscite. */
    public const INSTALMENT_ADDED = SubmitOutcome::InstalmentAdded->value;
    public const INSTALMENT_FULL = SubmitOutcome::InstalmentFull->value;

    /** L'esito dei saldi aggiornati insieme. */
    public const BALANCES_SAVED = SubmitOutcome::BalancesSaved->value;

    /** L'esito della risposta che dice che un'entrata non è lo stipendio. */
    public const SALARY_ANSWERED = SubmitOutcome::SalaryAnswered->value;

    /** Gli esiti delle richieste di consenso, con il consenso mancante a sé. */
    public const REQUESTED = SubmitOutcome::Requested->value;
    public const GRANTED = SubmitOutcome::Granted->value;
    public const DROPPED = SubmitOutcome::Dropped->value;
    public const CONSENT_NEEDED = SubmitOutcome::ConsentNeeded->value;

    /**
     * Tutti gli esiti che un invio può portare nell'indirizzo, in un elenco chiuso.
     *
     * @var list<string>
     */
    public const OUTCOMES = [
        self::RESTORED_MANY,
        self::RESTORED_PART,
        self::REFUSED,
        self::SENT,
        self::INVALID,
        self::STALE,
        self::UNREACHABLE,
        self::TOO_COMMON,
        self::RESET_DONE,
        self::CHANGED,
        self::MISMATCH,
        self::CLOSED_ACCOUNT,
        self::REOPENED,
        self::REVOKED,
        self::SESSION_EXPIRED,
        self::CLOSED_ELSEWHERE,
        self::SIGNED_OUT,
        self::ADDRESS_CHANGED,
        self::RECLAIMED,
        self::VIEW_SAVED,
        self::NAME_SAVED,
        self::NAME_REFUSED,
        self::BOARD_SAVED,
        self::CREATED,
        self::SAVED,
        self::ARCHIVED,
        self::RESTORED,
        self::FULL,
        self::VIEW_STORED,
        self::VIEW_REPLACED,
        self::VIEW_FORGOTTEN,
        self::VIEW_UNNAMED,
        self::VIEWS_FULL,
        self::SUSPENDED,
        self::RESUMED,
        self::NEEDED,
        self::GIVEUP,
        self::REVERTED,
        self::DELETED,
        self::ELSEWHERE,
        self::REACHED,
        self::ABANDONED,
        self::CLOSED,
        self::CLOSED_ALL,
        self::LIMIT_SAVED,
        self::GONE,
        self::TAKEN,
        self::ARMED,
        self::DISARMED,
        self::CODE_MISMATCH,
        self::INVITED,
        self::INVITES_SPENT,
        self::WITHDRAWN,
        self::ROLE_SAVED,
        self::REMOVED,
        self::OBSERVING,
        self::OBSERVE_REFUSED,
        self::RESTORED_SELF,
        self::ACCESS_REQUESTED,
        self::ACCESS_PENDING,
        self::LAST_OWNER,
        self::MEMBER_TAKEN,
        self::JOINED,
        self::REQUESTED,
        self::GRANTED,
        self::DROPPED,
        self::CONSENT_NEEDED,
        self::STARTED,
        self::PLANTED,
        self::UPROOTED,
        self::KEY_ADDED,
        self::KEY_REMOVED,
        self::KEY_REFUSED,
        self::KEYS_FEW,
        self::KEY_UNREGISTERED,
        self::KEY_LAST,
        self::PASSWORD_OFF,
        self::PASSWORD_ON,
        self::KEY_CREATED,
        self::API_REVOKED,
        self::INSTALMENT_ADDED,
        self::INSTALMENT_FULL,
        self::BALANCES_SAVED,
        self::SALARY_ANSWERED,
    ];

    /**
     * L'elenco delle rotte; registrazione e libreria dei componenti entrano solo se accese.
     *
     * @return list<array<string, mixed>>
     */
    public static function table(RouteSwitches $switches): array
    {
        $signUp = $switches->isOn(RouteFeature::Registrations) ? [
            [
                'method' => 'GET',
                'path' => self::SIGN_UP,
                'controller' => 'Wf\\Http\\Registration',
                'action' => 'form',
                'permission' => self::OPEN,
                'priority' => self::CRITICAL,
                'budget' => self::SIMPLE,
                'csrf' => false,
                'limit' => self::READ,
            ],
            [
                'method' => 'POST',
                'path' => self::SIGN_UP,
                'controller' => 'Wf\\Http\\Registration',
                'action' => 'submit',
                'permission' => self::OPEN,
                'priority' => self::CRITICAL,
                'budget' => self::MUTATION,
                'csrf' => true,
                'limit' => self::WRITE,
            ],
        ] : [];

        $library = $switches->isOn(RouteFeature::Library) ? [
            [
                'method' => 'GET',
                'path' => self::COMPONENTS,
                'controller' => 'Wf\\Http\\Gallery',
                'action' => 'show',
                'permission' => self::AUTHENTICATED,
                'priority' => self::SHEDDABLE,
                'budget' => self::SIMPLE,
                'csrf' => false,
                'limit' => self::READ,
            ],
        ] : [];

        return self::validate(array_merge(self::ROUTES, $signUp, $library));
    }

    /**
     * Le rotte che ogni installazione serve, nell'ordine della tabella.
     *
     * @var list<array<string, mixed>>
     */
    private const ROUTES = [
        [
            'method' => 'GET',
            'path' => self::HOME,
            'controller' => 'Wf\\Http\\Dashboard',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::SIGN_IN,
            'controller' => 'Wf\\Http\\Login',
            'action' => 'form',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::SIGN_IN,
            'controller' => 'Wf\\Http\\Login',
            'action' => 'submit',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::SETTINGS,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_SAVE,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_APPEARANCE,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'appearance',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_NAME,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'name',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_PRIVACY,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'privacy',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::SETTINGS_API,
            'controller' => 'Wf\\Http\\ApiKeys',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_API,
            'controller' => 'Wf\\Http\\ApiKeys',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_API_REVOKE,
            'controller' => 'Wf\\Http\\ApiKeys',
            'action' => 'revoke',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::API_V1,
            'controller' => 'Wf\\Http\\Api\\Index',
            'action' => 'index',
            'permission' => self::API,
            'scope' => '',
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::API_ACCOUNTS,
            'controller' => 'Wf\\Http\\Api\\Accounts',
            'action' => 'index',
            'permission' => self::API,
            'scope' => self::API_SCOPE_ACCOUNTS,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'GET',
            'path' => self::API_MOVEMENTS,
            'controller' => 'Wf\\Http\\Api\\Movements',
            'action' => 'index',
            'permission' => self::API,
            'scope' => self::API_SCOPE_MOVEMENTS,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'GET',
            'path' => self::API_GOALS,
            'controller' => 'Wf\\Http\\Api\\Goals',
            'action' => 'index',
            'permission' => self::API,
            'scope' => self::API_SCOPE_GOALS,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'GET',
            'path' => self::API_EXPENSES,
            'controller' => 'Wf\\Http\\Api\\Movements',
            'action' => 'expenses',
            'permission' => self::API,
            'scope' => self::API_SCOPE_MOVEMENTS,
            'sunset' => self::API_EXPENSES_SUNSET,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::SETTINGS_BOARD,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'board',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ADDRESS,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'address',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::ADDRESS_CONFIRM_PATH,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'offerAddress',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::ADDRESS_CONFIRM_PATH,
            'controller' => 'Wf\\Http\\Settings',
            'action' => 'confirmAddress',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::RECLAIM_PATH,
            'controller' => 'Wf\\Http\\Reclaim',
            'action' => 'offer',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::RECLAIM_PATH,
            'controller' => 'Wf\\Http\\Reclaim',
            'action' => 'restore',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::EXPORT,
            'controller' => 'Wf\\Http\\Export',
            'action' => 'download',
            'permission' => self::AUTHENTICATED,
            'priority' => self::SHEDDABLE,
            'budget' => self::DEFERRED,
            'csrf' => true,
            'limit' => self::BULK,
        ],
        [
            'method' => 'GET',
            'path' => self::CLOSURE,
            'controller' => 'Wf\\Http\\Closure',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::CLOSURE,
            'controller' => 'Wf\\Http\\Closure',
            'action' => 'close',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::REOPEN_PATH,
            'controller' => 'Wf\\Http\\Closure',
            'action' => 'offer',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::REOPEN_PATH,
            'controller' => 'Wf\\Http\\Closure',
            'action' => 'restore',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::PROFILE,
            'controller' => 'Wf\\Http\\Profile',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_PASSWORD,
            'controller' => 'Wf\\Http\\Profile',
            'action' => 'password',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SIGN_OUT,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'signOut',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::SESSION,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'state',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::SESSIONS,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::MEMBERS,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_INVITE,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'invite',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_WITHDRAW,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'withdraw',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_ROLE,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'role',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_REQUEST,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'request',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_REMOVE,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_OBSERVE,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'observe',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MEMBERS_RESTORE,
            'controller' => 'Wf\\Http\\Members',
            'action' => 'restore',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::APPROVALS,
            'controller' => 'Wf\\Http\\Approvals',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::APPROVALS_REQUEST,
            'controller' => 'Wf\\Http\\Approvals',
            'action' => 'request',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::APPROVALS_GRANT,
            'controller' => 'Wf\\Http\\Approvals',
            'action' => 'grant',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::APPROVALS_WITHDRAW,
            'controller' => 'Wf\\Http\\Approvals',
            'action' => 'withdraw',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::INVITATION,
            'controller' => 'Wf\\Http\\Invitation',
            'action' => 'form',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::INVITATION,
            'controller' => 'Wf\\Http\\Invitation',
            'action' => 'accept',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::ACTIVITY,
            'controller' => 'Wf\\Http\\Events',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'GET',
            'path' => self::SEARCH,
            'controller' => 'Wf\\Http\\Search',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'GET',
            'path' => self::START,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::START_INCOME,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'income',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::START_ACCOUNT,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'account',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::START_EXPENSE,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'expense',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::START_PLANT,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'plant',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::START_UPROOT,
            'controller' => 'Wf\\Http\\Onboarding',
            'action' => 'uproot',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::VERSION,
            'controller' => 'Wf\\Http\\Version',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::LIVENESS,
            'controller' => 'Wf\\Http\\Status',
            'action' => 'alive',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::READINESS,
            'controller' => 'Wf\\Http\\Status',
            'action' => 'ready',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::DIAGNOSTICS,
            'controller' => 'Wf\\Http\\Status',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::METRICS,
            'controller' => 'Wf\\Http\\Metrics',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::METRICS_REPORT,
            'controller' => 'Wf\\Http\\Metrics',
            'action' => 'report',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::VIOLATIONS,
            'controller' => 'Wf\\Http\\Violations',
            'action' => 'collect',
            'permission' => self::COLLECTION,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => false,
            'limit' => self::REPORT,
        ],
        [
            'method' => 'POST',
            'path' => self::SESSIONS_REVOKE,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'revoke',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SESSIONS_REVOKE_ALL,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'revokeAll',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SESSIONS_LIMIT,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'limit',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::REVOKE_PATH,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'offer',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::REVOKE_PATH,
            'controller' => 'Wf\\Http\\Sessions',
            'action' => 'revokeByLink',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::ACCOUNTS,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_SAVE,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_ARCHIVE,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'archive',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_BALANCES,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'saveBalances',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_RESTORE,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'restore',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_VIEW_SAVE,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'saveView',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::ACCOUNTS_VIEW_FORGET,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'forgetView',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::ACCOUNT,
            'controller' => 'Wf\\Http\\Accounts',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'GET',
            'path' => self::GOALS,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::GOALS,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::GOALS_SAVE,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::GOALS_STATE,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'state',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::GOALS_DELETE,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::GOAL,
            'controller' => 'Wf\\Http\\Goals',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'GET',
            'path' => self::SCENARIOS,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::SHEDDABLE,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::SCENARIOS,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::SCENARIOS_COMPARE,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'compare',
            'permission' => self::AUTHENTICATED,
            'priority' => self::SHEDDABLE,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::SCENARIOS_SAVE,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SCENARIOS_DELETE,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::SCENARIO,
            'controller' => 'Wf\\Http\\Scenarios',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::SHEDDABLE,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'GET',
            'path' => self::ADVICE,
            'controller' => 'Wf\\Http\\Advice',
            'action' => 'page',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::LOANS,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::LOANS,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::LOANS_SAVE,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::LOANS_DELETE,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::LOANS_INSTALMENT,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'instalment',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::TRASH,
            'controller' => 'Wf\\Http\\Trash',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::TRASH_RESTORE,
            'controller' => 'Wf\\Http\\Trash',
            'action' => 'restore',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::TRASH_RESTORE_MANY,
            'controller' => 'Wf\\Http\\Trash',
            'action' => 'restoreMany',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::LOAN,
            'controller' => 'Wf\\Http\\Loans',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'GET',
            'path' => self::MOVEMENTS,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'index',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::COMPOSED,
            'csrf' => false,
            'limit' => self::LISTING,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'create',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_SAVE,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'save',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_STATE,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'state',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_ESSENTIAL,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'necessity',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_SALARY_ANSWER,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'salaryAnswer',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_AMOUNT,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'revert',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_DELETE,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_VIEW_SAVE,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'saveView',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_VIEW_FORGET,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'forgetView',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::MOVEMENTS_CSV,
            'controller' => 'Wf\\Http\\Csv',
            'action' => 'download',
            'permission' => self::AUTHENTICATED,
            'priority' => self::SHEDDABLE,
            'budget' => self::DEFERRED,
            'csrf' => false,
            'limit' => self::BULK,
        ],
        [
            'method' => 'GET',
            'path' => self::MOVEMENTS_TEMPLATE,
            'controller' => 'Wf\\Http\\Csv',
            'action' => 'template',
            'permission' => self::AUTHENTICATED,

            // Il modello non pesa niente, e rimandarlo chiuderebbe la porta a chi sta cominciando.
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::MOVEMENTS_IMPORT,
            'controller' => 'Wf\\Http\\Csv',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::MOVEMENTS_IMPORT,
            'controller' => 'Wf\\Http\\Csv',
            'action' => 'submit',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::DEFERRED,
            'csrf' => true,
            'limit' => self::BULK,
        ],
        [
            'method' => 'GET',
            'path' => self::MOVEMENT,
            'controller' => 'Wf\\Http\\Recurring',
            'action' => 'show',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'GET',
            'path' => self::SECOND_FACTOR,
            'controller' => 'Wf\\Http\\Login',
            'action' => 'challenge',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::SECOND_FACTOR,
            'controller' => 'Wf\\Http\\Login',
            'action' => 'verify',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::PROFILE_SECOND_FACTOR,
            'controller' => 'Wf\\Http\\SecondFactorSetup',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_SECOND_FACTOR,
            'controller' => 'Wf\\Http\\SecondFactorSetup',
            'action' => 'propose',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_SECOND_FACTOR_CONFIRM,
            'controller' => 'Wf\\Http\\SecondFactorSetup',
            'action' => 'arm',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_SECOND_FACTOR_REMOVE,
            'controller' => 'Wf\\Http\\SecondFactorSetup',
            'action' => 'disarm',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::SIGN_IN_PASSKEY,
            'controller' => 'Wf\\Http\\Login',
            'action' => 'passkey',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::PROFILE_PASSKEYS,
            'controller' => 'Wf\\Http\\Passkeys',
            'action' => 'form',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_PASSKEYS,
            'controller' => 'Wf\\Http\\Passkeys',
            'action' => 'add',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_PASSKEYS_REMOVE,
            'controller' => 'Wf\\Http\\Passkeys',
            'action' => 'remove',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_PASSWORD_OFF,
            'controller' => 'Wf\\Http\\Passkeys',
            'action' => 'disablePassword',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::PROFILE_PASSWORD_ON,
            'controller' => 'Wf\\Http\\Passkeys',
            'action' => 'enablePassword',
            'permission' => self::AUTHENTICATED,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::VERIFY,
            'controller' => 'Wf\\Http\\Verification',
            'action' => 'confirm',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::VERIFY . '/' . Router::PARAMETER . self::TOKEN,
            'controller' => 'Wf\\Http\\Verification',
            'action' => 'submit',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::NOTICE,
            'controller' => 'Wf\\Http\\Legal',
            'action' => 'notice',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::STATEMENT,
            'controller' => 'Wf\\Http\\Legal',
            'action' => 'statement',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::TERMS,
            'controller' => 'Wf\\Http\\Legal',
            'action' => 'terms',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::HELP,
            'controller' => 'Wf\\Http\\Help',
            'action' => 'page',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'GET',
            'path' => self::RECOVER,
            'controller' => 'Wf\\Http\\Recovery',
            'action' => 'form',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::READ,
        ],
        [
            'method' => 'POST',
            'path' => self::RECOVER,
            'controller' => 'Wf\\Http\\Recovery',
            'action' => 'request',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'GET',
            'path' => self::RESET_PATH,
            'controller' => 'Wf\\Http\\Recovery',
            'action' => 'choose',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::SIMPLE,
            'csrf' => false,
            'limit' => self::LOOKUP,
        ],
        [
            'method' => 'POST',
            'path' => self::RESET_PATH,
            'controller' => 'Wf\\Http\\Recovery',
            'action' => 'save',
            'permission' => self::OPEN,
            'priority' => self::CRITICAL,
            'budget' => self::MUTATION,
            'csrf' => true,
            'limit' => self::WRITE,
        ],
        [
            'method' => 'POST',
            'path' => self::TRIGGER_PATH,
            'controller' => 'Wf\\Http\\Trigger',
            'action' => 'run',
            'permission' => self::TRIGGER,
            'priority' => self::SHEDDABLE,
            'budget' => self::DEFERRED,
            'csrf' => false,
            'limit' => self::BULK,
        ],
    ];

    /**
     * La tabella senza le rotte delle funzioni spente, che danno lo stesso 404 di un indirizzo inventato. Pura.
     *
     * @param list<array<string, mixed>> $routes
     * @return list<array<string, mixed>>
     */
    public static function withoutDisabled(array $routes, RouteSwitches $switches): array
    {
        $prefixes = [];

        if (!$switches->isOn(RouteFeature::Import)) {
            $prefixes[] = self::MOVEMENTS_IMPORT;
        }

        if (!$switches->isOn(RouteFeature::Invitations)) {
            $prefixes[] = self::MEMBERS_INVITE;
            $prefixes[] = self::INVITATION;
        }

        if (!$switches->isOn(RouteFeature::Projections)) {
            $prefixes[] = self::SCENARIOS;
        }

        if ($prefixes === []) {
            return $routes;
        }

        return array_values(array_filter($routes, static function (array $route) use ($prefixes): bool {
            $path = (string) $route['path'];

            foreach ($prefixes as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Verifica la forma di ogni rotta e restituisce l'elenco intatto; una tabella malformata ferma tutto. Pura.
     *
     * @param list<array<string, mixed>> $routes
     * @return list<array<string, mixed>>
     * @throws RuntimeException se una rotta non ha la forma richiesta
     */
    public static function validate(array $routes): array
    {
        $seen = [];

        foreach ($routes as $index => $route) {
            $where = 'rotta ' . $index;

            if (!is_array($route)) {
                throw new RuntimeException($where . ': non è un array.');
            }

            self::checkFields($route, $where);
            self::checkLoad($route, $where);

            if (!is_bool($route['csrf'])) {
                throw new RuntimeException($where . ': il campo csrf deve essere vero o falso.');
            }

            self::checkLatency($route, $where);
            self::checkFrequency($route, $where);
            self::checkToken($route, $where);
            self::checkCollection($route, $where);

            if (!is_string($route['controller']) || $route['controller'] === '') {
                throw new RuntimeException($where . ': controller non dichiarato.');
            }

            if (!is_string($route['action']) || $route['action'] === '') {
                throw new RuntimeException($where . ': azione non dichiarata.');
            }

            $key = $route['method'] . ' ' . $route['path'];
            if (isset($seen[$key])) {
                throw new RuntimeException($where . ': duplica la rotta ' . $seen[$key] . '.');
            }
            $seen[$key] = $index;
        }

        return $routes;
    }

    /**
     * I campi della rotta: completi, metodo ammesso, percorso valido, permesso dichiarato.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkFields(array $route, string $where): void
    {
        $missing = array_diff(self::FIELDS, array_keys($route));
        if ($missing !== []) {
            throw new RuntimeException($where . ': campi mancanti: ' . implode(', ', $missing) . '.');
        }

        $extra = array_diff(array_keys($route), self::FIELDS, self::OPTIONAL_FIELDS);
        if ($extra !== []) {
            throw new RuntimeException($where . ': campi non previsti: ' . implode(', ', $extra) . '.');
        }

        if (!in_array($route['method'], self::METHODS, true)) {
            throw new RuntimeException($where . ': metodo non ammesso.');
        }

        if (!is_string($route['path']) || $route['path'] === '' || $route['path'][0] !== '/') {
            throw new RuntimeException($where . ': il percorso deve cominciare con una barra.');
        }

        if (str_starts_with(substr($route['path'], 1), Router::PARAMETER)) {
            throw new RuntimeException($where . ': un percorso con segmento variabile deve avere un tratto fisso.');
        }

        if (!in_array($route['permission'], self::PERMISSIONS, true)) {
            throw new RuntimeException($where . ': permesso non dichiarato o non ammesso.');
        }

        if (self::isApi((string) $route['permission'])) {
            if (!array_key_exists('scope', $route) || !is_string($route['scope'])) {
                throw new RuntimeException($where . ": una rotta dell'API deve dichiarare il proprio ambito.");
            }

            if ($route['scope'] !== '' && !in_array($route['scope'], [self::API_SCOPE_ACCOUNTS, self::API_SCOPE_MOVEMENTS, self::API_SCOPE_GOALS], true)) {
                throw new RuntimeException($where . ": ambito non dichiarato: " . $route['scope'] . '.');
            }
        } elseif (array_key_exists('scope', $route) || array_key_exists('sunset', $route)) {
            throw new RuntimeException($where . ": l'ambito e la dismissione appartengono alla sola API.");
        }
    }

    /**
     * La priorità di carico dichiarata.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkLoad(array $route, string $where): void
    {
        if (!in_array($route['priority'], self::PRIORITIES, true)) {
            throw new RuntimeException($where . ': priorità di carico non dichiarata o non ammessa.');
        }

        if ($route['priority'] === self::SHEDDABLE && $route['permission'] === self::OPEN) {
            throw new RuntimeException($where . ": una rotta aperta non si rimanda per carico.");
        }

        if ($route['priority'] === self::SHEDDABLE && $route['limit'] === self::WRITE) {
            throw new RuntimeException($where . ": una scrittura di dominio non si rimanda per carico.");
        }
    }

    /**
     * La classe di latenza dichiarata, legata al metodo.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkLatency(array $route, string $where): void
    {
        if (!in_array($route['budget'], self::BUDGETS, true)) {
            throw new RuntimeException($where . ': classe di latenza non dichiarata o non ammessa.');
        }

        if ($route['method'] === 'POST'
            && in_array($route['budget'], [self::SIMPLE, self::COMPOSED], true)) {
            throw new RuntimeException($where . ": un invio non può dichiarare la latenza di una navigazione.");
        }

        if ($route['method'] !== 'POST' && $route['budget'] === self::MUTATION) {
            throw new RuntimeException($where . ": una navigazione non può dichiarare la latenza di un invio.");
        }
    }

    /**
     * La classe di frequenza dichiarata, legata al metodo.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkFrequency(array $route, string $where): void
    {
        if (!in_array($route['limit'], self::LIMITS, true)) {
            throw new RuntimeException($where . ': classe di frequenza non dichiarata o non ammessa.');
        }

        if ($route['method'] === 'POST'
            && in_array($route['limit'], [self::READ, self::LISTING, self::LOOKUP], true)) {
            throw new RuntimeException($where . ": un invio non può dichiarare la frequenza di una navigazione.");
        }

        if ($route['method'] !== 'POST' && $route['limit'] === self::WRITE) {
            throw new RuntimeException($where . ": una navigazione non può dichiarare la frequenza di un invio.");
        }
    }

    /**
     * Il token contro la falsificazione su ogni invio, con la deroga stretta dell'innesco.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkToken(array $route, string $where): void
    {
        if ($route['method'] === 'POST'
            && $route['csrf'] !== true
            && !in_array($route['permission'], [self::TRIGGER, self::COLLECTION], true)) {
            throw new RuntimeException($where . ': una rotta POST deve richiedere il token CSRF.');
        }

        if ($route['permission'] === self::TRIGGER
            && ($route['method'] !== 'POST' || $route['csrf'] !== false)) {
            throw new RuntimeException($where . ": l'innesco deve essere un invio che non chiede il token CSRF.");
        }
    }

    /**
     * La deroga al token dei punti di raccolta, e solo un invio lo chiede.
     *
     * @param array<string, mixed> $route
     * @throws RuntimeException se la rotta non rispetta una di queste regole
     */
    private static function checkCollection(array $route, string $where): void
    {
        if ($route['permission'] === self::COLLECTION
            && ($route['method'] !== 'POST' || $route['csrf'] !== false || $route['limit'] !== self::REPORT)) {
            throw new RuntimeException(
                $where . ': un punto di raccolta deve essere un invio senza token e con la frequenza dei rilievi.',
            );
        }

        if ($route['limit'] === self::REPORT && $route['permission'] !== self::COLLECTION) {
            throw new RuntimeException($where . ': la frequenza dei rilievi appartiene ai soli punti di raccolta.');
        }

        if ($route['method'] !== 'POST' && $route['csrf'] === true) {
            throw new RuntimeException($where . ': solo una rotta POST può richiedere il token CSRF.');
        }
    }

    /** I millisecondi di una classe di latenza, oppure null se non ha tetto. Pura. */
    public static function budgetOf(string $budget): ?int
    {
        if (!in_array($budget, self::BUDGETS, true)) {
            throw new RuntimeException('Classe di latenza sconosciuta: ' . $budget . '.');
        }

        return self::BUDGET_MILLISECONDS[$budget] ?? null;
    }

    /** Se un permesso pretende un'identità; un permesso nuovo la pretende finché non si dichiara il contrario. Pura. */
    public static function needsIdentity(string $permission): bool
    {
        return match ($permission) {
            self::OPEN, self::TRIGGER, self::COLLECTION, self::API => false,
            default => true,
        };
    }

    /** Se una rotta è dell'API pubblica, cioè autenticata da una credenziale programmatica. */
    public static function isApi(string $permission): bool
    {
        return $permission === self::API;
    }

    /** Se l'indirizzo resta raggiungibile prima del secondo fattore: la sua schermata, i suoi invii e l'uscita. Pura. */
    public static function duringSecondFactorSetup(string $method, string $path): bool
    {
        return in_array($method . ' ' . $path, self::SECOND_FACTOR_SETUP, true);
    }

    /** Se l'invio spende la sua prova di provenienza; lo decide la tabella, non il controller. Pura. */
    public static function spendsProof(string $method, string $path): bool
    {
        return in_array($method . ' ' . $path, self::SINGLE_USE, true);
    }

    /** Se un permesso pretende il segreto dell'innesco. Pura. */
    public static function needsSecret(string $permission): bool
    {
        return $permission === self::TRIGGER;
    }

    /**
     * Se la rotta è una sonda, a cui si risponde prima di sessione e conteggio. Pura.
     *
     * @param array<string, mixed> $route
     */
    public static function isProbe(array $route): bool
    {
        return in_array($route['path'] ?? null, [self::LIVENESS, self::READINESS], true);
    }

    /** Se un percorso legge la sessione senza contare come attività. Pura. */
    public static function observesSession(string $path): bool
    {
        return $path === self::SESSION;
    }

    /**
     * Se la rotta si può rimandare sotto carico; senza il campo si serve sempre. Pura.
     *
     * @param array<string, mixed> $route
     */
    public static function sheddable(array $route): bool
    {
        return ($route['priority'] ?? self::CRITICAL) === self::SHEDDABLE;
    }

    /**
     * Se la rotta è costosa, cioè della classe differita di latenza. Pura.
     *
     * @param array<string, mixed> $route
     */
    public static function costly(array $route): bool
    {
        return ($route['budget'] ?? null) === self::DEFERRED;
    }
}
