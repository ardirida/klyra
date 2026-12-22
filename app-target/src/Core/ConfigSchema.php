<?php
declare(strict_types=1);

namespace Wf\Core;

/** Lo schema della configurazione: ogni chiave è obbligatoria, con tipo e intervallo, e senza valori predefiniti. */
final class ConfigSchema
{
    /** Il tipo della regola di una stringa, con lunghezza e forma. */
    public const TYPE_STRING = 'string';

    /** Il tipo della regola di un intero, con i suoi estremi. */
    public const TYPE_INT = 'int';

    /** Il tipo della regola di un sì o no. */
    public const TYPE_BOOL = 'bool';

    /** Il tipo della regola di un elenco di stringhe. */
    public const TYPE_LIST = 'list';

    /** Il tipo della regola dell'indirizzo di base del sito. */
    public const TYPE_URL = 'url';

    /** Il tipo della regola di un indirizzo di posta. */
    public const TYPE_EMAIL = 'email';

    /** I soli host per cui il base URL può essere in chiaro: l'anello locale. */
    public const HOSTS_WITHOUT_TLS = ['localhost', '127.0.0.1', '[::1]'];

    /** I nomi delle chiavi di configurazione, scritti solo qui. */
    public const DB_HOST = 'db.host';
    public const DB_PORT = 'db.port';
    public const DB_NAME = 'db.name';
    public const DB_USER = 'db.user';
    public const DB_PASSWORD = 'db.password';
    public const DB_TIMEOUT_SECONDS = 'db.timeout_seconds';
    public const DB_READ_HOST = 'db.read_host';
    public const DB_READ_PORT = 'db.read_port';
    public const APP_BASE_URL = 'app.base_url';
    public const APP_ALLOWED_HOSTS = 'app.allowed_hosts';
    public const APP_ALLOWED_PROXIES = 'app.allowed_proxies';
    public const APP_MAX_TIME_SECONDS = 'app.max_time_seconds';
    public const APP_WORKERS = 'app.workers';
    public const APP_OPEN_REGISTRATIONS = 'app.open_registrations';
    public const APP_LANGUAGE = 'app.language';
    public const APP_DEVELOPMENT = 'app.development';
    public const APP_RETENTION_ENFORCED = 'app.retention_enforced';
    public const APP_IMPORT_ENABLED = 'app.import_enabled';
    public const APP_INVITATIONS_ENABLED = 'app.invitations_enabled';
    public const APP_PROJECTIONS_ENABLED = 'app.projections_enabled';
    public const APP_MAIL_ENABLED = 'app.mail_enabled';
    public const CACHE_SHARED_HOST = 'cache.shared_host';
    public const CACHE_SHARED_PORT = 'cache.shared_port';
    public const CACHE_SHARED_TIMEOUT_SECONDS = 'cache.shared_timeout_seconds';
    public const CACHE_SHARED_PASSWORD = 'cache.shared_password';
    public const CACHE_SHARED_PREFIX = 'cache.shared_prefix';
    public const SECURITY_ENCRYPTION_KEY = 'security.encryption_key';
    public const SECURITY_TRIGGER_SECRET = 'security.trigger_secret';
    public const SECURITY_RETIRED_KEYS = 'security.retired_keys';
    public const SECURITY_DECOY_PASSWORD_HASH = 'security.decoy_password_hash';
    public const SECURITY_PASSWORD_PEPPER = 'security.password_pepper';
    public const SECURITY_PASSWORD_PEPPER_PREVIOUS = 'security.password_pepper_previous';
    public const SECURITY_ARGON2_MEMORY_KIB = 'security.argon2_memory_kib';
    public const SECURITY_ARGON2_ITERATIONS = 'security.argon2_iterations';
    public const SECURITY_ARGON2_PARALLELISM = 'security.argon2_parallelism';
    public const EMAIL_SENDER = 'email.sender';
    public const PRIVACY_CONTACT = 'privacy.contact';
    public const OPERATOR_NAME = 'operator.name';
    public const OPERATOR_ADDRESS = 'operator.address';
    public const OPERATOR_VAT_ID = 'operator.vat_id';
    public const OPERATOR_TAX_CODE = 'operator.tax_code';
    public const OPERATOR_REA = 'operator.rea';
    public const OPERATOR_SHARE_CAPITAL = 'operator.share_capital';
    public const OPERATOR_PEC = 'operator.pec';
    public const OPS_ALERT_EMAIL = 'ops.alert_email';

    /**
     * Chiave verso regola: `type` sceglie il controllo, `min`, `max`, `length` e `shape` lo regolano.
     *
     * @var array<string, array<string, mixed>>
     */
    public const SCHEMA = [
        // Le credenziali del solo utente applicativo: quelle delle migrazioni stanno altrove.
        self::DB_HOST => ['type' => self::TYPE_STRING, 'min' => 1, 'max' => 255],
        self::DB_PORT => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 65535],
        self::DB_NAME => ['type' => self::TYPE_STRING, 'min' => 1, 'max' => 64],
        self::DB_USER => ['type' => self::TYPE_STRING, 'min' => 1, 'max' => 32],
        self::DB_PASSWORD => ['type' => self::TYPE_STRING, 'min' => 0, 'max' => 255],

        // Attesa massima sull'apertura della connessione, in secondi.
        self::DB_TIMEOUT_SECONDS => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 30],

        // La copia da cui si legge, se c'è; vuoto vuol dire una macchina sola.
        self::DB_READ_HOST => ['type' => self::TYPE_STRING, 'min' => 0, 'max' => 255],
        self::DB_READ_PORT => ['type' => self::TYPE_INT, 'min' => 0, 'max' => 65535],

        // L'indirizzo dei collegamenti, mai dedotto dalla richiesta.
        self::APP_BASE_URL => ['type' => self::TYPE_URL],

        // Gli host ammessi, in minuscolo, senza porta né punto finale.
        self::APP_ALLOWED_HOSTS => [
            'type' => self::TYPE_LIST,
            'min' => 1,
            'max' => 10,
            'length' => 255,
            'shape' => '/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$|^\[[0-9a-f:]+\]$/',
        ],

        // I proxy da cui si accettano gli header di inoltro; vuoto non ne legge nessuno.
        self::APP_ALLOWED_PROXIES => [
            'type' => self::TYPE_LIST,
            'min' => 0,
            'max' => 10,
            'length' => 45,
            'shape' => '/^[0-9a-f.:]+$/',
        ],

        // Tetto generale al tempo di una richiesta, in secondi.
        self::APP_MAX_TIME_SECONDS => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 120],

        // I processi del pool del motore, cioè quante richieste si servono insieme.
        self::APP_WORKERS => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 512],

        // Apre le registrazioni pubbliche; non spegne nessuna difesa.
        self::APP_OPEN_REGISTRATIONS => ['type' => self::TYPE_BOOL],

        // La lingua del prodotto; quella di prova serve solo a vedere la pagina specchiata.
        self::APP_LANGUAGE => ['type' => self::TYPE_STRING, 'min' => 2, 'max' => 2],

        // Aggiunge la libreria dei componenti, visibile solo a chi è entrato.
        self::APP_DEVELOPMENT => ['type' => self::TYPE_BOOL],

        // Se le attività periodiche cancellano le righe scadute o le contano soltanto. Nasce falso.
        self::APP_RETENTION_ENFORCED => ['type' => self::TYPE_BOOL],

        // Interruttori di continuità: nascono accesi, e spenti chiudono importazione, inviti, scenari e posta.
        self::APP_IMPORT_ENABLED => ['type' => 'bool'],
        self::APP_INVITATIONS_ENABLED => ['type' => 'bool'],
        self::APP_PROJECTIONS_ENABLED => ['type' => 'bool'],
        self::APP_MAIL_ENABLED => ['type' => 'bool'],

        // Il deposito condiviso: indirizzo vuoto vuol dire che non c'è, porta zero un socket locale.
        self::CACHE_SHARED_HOST => ['type' => self::TYPE_STRING, 'min' => 0, 'max' => 255],
        self::CACHE_SHARED_PORT => ['type' => self::TYPE_INT, 'min' => 0, 'max' => 65535],
        self::CACHE_SHARED_TIMEOUT_SECONDS => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 10],

        // La credenziale del deposito condiviso, vuota su un socket locale.
        self::CACHE_SHARED_PASSWORD => ['type' => self::TYPE_STRING, 'min' => 0, 'max' => 255],

        // Separa le voci di questa installazione nello stesso deposito; non può essere vuoto.
        self::CACHE_SHARED_PREFIX => [
            'type' => self::TYPE_STRING,
            'min' => 1,
            'max' => 32,
            'shape' => '/^[a-z0-9][a-z0-9_-]{0,31}$/',
        ],

        // Chiave di cifratura e segreto dell'innesco: qui si vincola solo la lunghezza minima.
        self::SECURITY_ENCRYPTION_KEY => ['type' => self::TYPE_STRING, 'min' => 44, 'max' => 128],
        self::SECURITY_TRIGGER_SECRET => ['type' => self::TYPE_STRING, 'min' => 32, 'max' => 128],

        // Le chiavi ritirate, ancora valide in lettura: al massimo due.
        self::SECURITY_RETIRED_KEYS => [
            'type' => self::TYPE_LIST,
            'min' => 0,
            'max' => 2,
            'length' => 128,
            'shape' => '/^[A-Za-z0-9+\/=]{44,128}$/',
        ],

        // L'impronta civetta per gli indirizzi senza conto, così il tentativo costa quanto uno vero.
        self::SECURITY_DECOY_PASSWORD_HASH => [
            'type' => self::TYPE_STRING,
            'min' => 60,
            'max' => 255,

            // Ammette l'etichetta del pepe, per essere indistinguibile da un'impronta vera.
            'shape' => '/^([0-9a-f]{8}\$)?\$argon2id\$/',
        ],

        // Il pepe delle password e quello precedente alla rotazione, vuoto senza rotazione.
        self::SECURITY_PASSWORD_PEPPER => [
            'type' => self::TYPE_STRING,
            'min' => 64,
            'max' => 64,
            'shape' => '/^[0-9a-f]{64}$/',
        ],
        self::SECURITY_PASSWORD_PEPPER_PREVIOUS => [
            'type' => self::TYPE_STRING,
            'min' => 0,
            'max' => 64,
            'shape' => '/^([0-9a-f]{64})?$/',
        ],

        // Argon2id: almeno 64 MiB, 4 iterazioni e parallelismo 1; si possono solo alzare.
        self::SECURITY_ARGON2_MEMORY_KIB => ['type' => self::TYPE_INT, 'min' => 65536, 'max' => 1048576],
        self::SECURITY_ARGON2_ITERATIONS => ['type' => self::TYPE_INT, 'min' => 4, 'max' => 20],
        self::SECURITY_ARGON2_PARALLELISM => ['type' => self::TYPE_INT, 'min' => 1, 'max' => 4],

        self::EMAIL_SENDER => ['type' => self::TYPE_EMAIL],

        // L'indirizzo per i diritti sui dati, stampato dall'informativa.
        self::PRIVACY_CONTACT => ['type' => 'email'],
        // I dati del fornitore per il piè di pagina delle pagine pubbliche.
        self::OPERATOR_NAME => ['type' => 'string', 'min' => 0, 'max' => 200],
        self::OPERATOR_ADDRESS => ['type' => 'string', 'min' => 0, 'max' => 255],
        self::OPERATOR_VAT_ID => ['type' => 'string', 'min' => 0, 'max' => 32],
        self::OPERATOR_TAX_CODE => ['type' => 'string', 'min' => 0, 'max' => 32],
        self::OPERATOR_REA => ['type' => 'string', 'min' => 0, 'max' => 32],
        self::OPERATOR_SHARE_CAPITAL => ['type' => 'string', 'min' => 0, 'max' => 64],
        self::OPERATOR_PEC => ['type' => 'string', 'min' => 0, 'max' => 255],

        // Il destinatario degli allarmi; vuoto, restano nel registro dei servizi.
        self::OPS_ALERT_EMAIL => [
            'type' => 'string',
            'min' => 0,
            'max' => 190,
            'shape' => '/^$|^[^@\s]+@[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?\.[A-Za-z]{2,}$/',
        ],
    ];

    /** I nomi delle variabili d'ambiente che i comandi leggono, scritti solo qui. */
    public const ROTATION_RELOAD = 'ROTAZIONE_RICARICA';
    public const ROTATION_WAIT = 'ROTAZIONE_ATTESA';

    /**
     * Le variabili d'ambiente dei comandi, facoltative ma valide se impostate; le legge solo Config.
     *
     * @var array<string, array<string, mixed>>
     */
    public const ENVIRONMENT_VARIABLES = [
        // Il comando che ricarica il motore dopo una rotazione; vuoto se non ce n'è uno.
        self::ROTATION_RELOAD => ['type' => 'string', 'min' => 0, 'max' => 255],

        // L'attesa prima di scartare la parola d'accesso vecchia, sotto il tempo concesso all'unità.
        self::ROTATION_WAIT => ['type' => 'int', 'min' => 0, 'max' => 240],
    ];
}
