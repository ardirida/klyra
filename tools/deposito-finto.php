<?php
declare(strict_types=1);

/**
 * Un deposito condiviso finto, per provare in locale il ramo che l'applicazione percorre quando il deposito c'è.
 *
 * Uso, dalla radice del repository, davanti all'applicazione servita in locale:
 *   php -d auto_prepend_file=tools/deposito-finto.php \
 *       -S localhost:8080 -t app-target/public tools/server-locale.php
 *
 * Tiene le voci in un file JSON con la scadenza (WF_DEPOSITO_FINTO, altrimenti var/tmp/deposito-finto.json) e risponde
 * solo sulla porta WF_DEPOSITO_FINTO_PORTA (6379). Non prova il protocollo né lo sfratto per memoria piena, e non viaggia
 * con il pacchetto.
 */

if (!class_exists('Redis', false)) {
    /** Le sole operazioni che l'applicazione chiede al deposito. Il nome è quello dell'estensione vera, che l'applicazione cerca. */
    final class Redis
    {
        /** La porta predefinita del servizio finto. */
        public const PORTA = 6379;

        private string $file;

        private int $porta;

        /**
         * Sceglie il file che fa da memoria e la porta a cui finge di rispondere, dall'ambiente o dai valori di
         * sempre.
         */
        public function __construct()
        {
            $percorso = getenv('WF_DEPOSITO_FINTO');
            $this->file = is_string($percorso) && $percorso !== ''
                ? $percorso
                : dirname(__DIR__) . '/var/tmp/deposito-finto.json';

            $porta = getenv('WF_DEPOSITO_FINTO_PORTA');
            $this->porta = is_string($porta) && $porta !== '' ? (int) $porta : self::PORTA;

            $cartella = dirname($this->file);

            if (!is_dir($cartella)) {
                mkdir($cartella, 0o770, true);
            }
        }

        /** Finge di collegarsi: risponde solo sulla porta dichiarata. */
        public function connect(string $host, int $port = 0, float $timeout = 0.0): bool
        {
            return $port === $this->porta;
        }

        /** La connessione persistente risponde come quella ordinaria. */
        public function pconnect(string $host, int $port = 0, float $timeout = 0.0, ?string $persistentId = null, int $retryInterval = 0, float $readTimeout = 0.0): bool
        {
            return $this->connect($host, $port, $timeout);
        }

        /** Accetta qualunque password. */
        public function auth(string $password): bool
        {
            return true;
        }

        /**
         * Il valore di una chiave, oppure falso se non c'è o è scaduta.
         *
         * @return string|false il valore, oppure falso se la voce non c'è
         */
        public function get(string $key): string|false
        {
            $voci = $this->read();

            return isset($voci[$key]) ? (string) $voci[$key]['value'] : false;
        }

        /** Scrive un valore con la sua scadenza. */
        public function setEx(string $key, int $ttl, string $value): bool
        {
            $voci = $this->read();
            $voci[$key] = ['value' => $value, 'expires' => time() + $ttl];
            $this->write($voci);

            return true;
        }

        /**
         * La scrittura nella sola forma usata: solo se la voce non c'è, con una scadenza.
         *
         * @param list<string>|array<string, int|string> $options
         */
        public function set(string $key, string $value, array $options = []): bool
        {
            $voci = $this->read();
            $soloSeAssente = in_array('NX', $options, true);

            if ($soloSeAssente && isset($voci[$key])) {
                return false;
            }

            $ttl = isset($options['EX']) ? (int) $options['EX'] : 0;
            $voci[$key] = ['value' => $value, 'expires' => $ttl > 0 ? time() + $ttl : PHP_INT_MAX];
            $this->write($voci);

            return true;
        }

        /**
         * Le risposte dei comandi dentro una transazione, oppure null fuori.
         *
         * @var list<mixed>|null
         */
        private ?array $coda = null;

        /** Apre una transazione: i comandi che seguono rispondono con exec(). */
        public function multi(): self
        {
            $this->coda = [];

            return $this;
        }

        /**
         * Le risposte dei comandi messi in coda, tutte insieme.
         *
         * @return list<mixed>|false le risposte dei comandi della transazione
         */
        public function exec(): array|false
        {
            $risposte = $this->coda ?? false;
            $this->coda = null;

            return $risposte;
        }

        /** Incremento indivisibile: la voce nasce a uno se non c'era. */
        public function incr(string $key): int|self
        {
            $voci = $this->read();
            $conteggio = isset($voci[$key]) ? ((int) $voci[$key]['value']) + 1 : 1;
            $voci[$key] = [
                'value' => (string) $conteggio,
                'expires' => $voci[$key]['expires'] ?? PHP_INT_MAX,
            ];
            $this->write($voci);

            return $this->risposta($conteggio);
        }

        /** Con NX la scadenza si mette solo a una voce che non ne ha. */
        public function expire(string $key, int $ttl, ?string $modo = null): bool|self
        {
            $voci = $this->read();

            if (!isset($voci[$key])) {
                return $this->risposta(false);
            }

            if ($modo === 'NX' && $voci[$key]['expires'] !== PHP_INT_MAX) {
                return $this->risposta(false);
            }

            $voci[$key]['expires'] = time() + $ttl;
            $this->write($voci);

            return $this->risposta(true);
        }

        /** Dentro una transazione la risposta si accoda, fuori si restituisce. */
        private function risposta(mixed $valore): mixed
        {
            if ($this->coda === null) {
                return $valore;
            }

            $this->coda[] = $valore;

            return $this;
        }

        /** Toglie una chiave e dice se c'era. */
        public function del(string $key): int
        {
            $voci = $this->read();

            if (!isset($voci[$key])) {
                return 0;
            }

            unset($voci[$key]);
            $this->write($voci);

            return 1;
        }

        /**
         * La percorrenza per modello in un giro solo: il cursore torna a zero.
         *
         * @return list<string>
         */
        public function scan(mixed &$cursor, string $pattern = '*', int $count = 0): array
        {
            $trovate = [];

            foreach (array_keys($this->read()) as $key) {
                if (fnmatch($pattern, $key)) {
                    $trovate[] = $key;
                }
            }

            $cursor = 0;

            return $trovate;
        }

        /**
         * Le voci ancora valide, senza le scadute.
         *
         * @return array<string, array{value: string, expires: int}>
         */
        private function read(): array
        {
            if (!is_file($this->file)) {
                return [];
            }

            $corpo = file_get_contents($this->file);
            $letto = is_string($corpo) ? json_decode($corpo, true) : null;

            if (!is_array($letto)) {
                return [];
            }

            $adesso = time();
            $vive = [];

            foreach ($letto as $key => $voce) {
                if (is_array($voce) && isset($voce['value'], $voce['expires']) && $voce['expires'] > $adesso) {
                    $vive[(string) $key] = ['value' => (string) $voce['value'], 'expires' => (int) $voce['expires']];
                }
            }

            return $vive;
        }

        /**
         * Riscrive il file con una rinomina, così chi legge non lo trova a metà.
         *
         * @param array<string, array{value: string, expires: int}> $voci
         */
        private function write(array $voci): void
        {
            $provvisorio = $this->file . '.' . getmypid();
            file_put_contents($provvisorio, (string) json_encode($voci), LOCK_EX);
            rename($provvisorio, $this->file);
        }
    }
}
