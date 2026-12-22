<?php
declare(strict_types=1);

namespace Wf\Core;

use JsonException;
use RuntimeException;

/**
 * Da dove arriva la configurazione: sigillata, che si apre solo su questa macchina, o in chiaro.
 * Due forme insieme fermano la richiesta.
 */
final class Secrets
{
    /** La configurazione è cifrata e si apre solo su questa macchina. */
    public const SEALED = ConfigurationForm::Sealed->value;

    /** La configurazione è il file PHP leggibile, cioè il ripiego dichiarato. */
    public const PLAIN = ConfigurationForm::Plain->value;

    /** Il nome della chiave del sigillo, accanto alla configurazione; la protegge l'identità della macchina. */
    public const KEY_NAME = 'seal.key';

    /** Il file da cui si legge l'identità della macchina. */
    public const MACHINE_FILE = '/etc/machine-id';

    /** Quanto è lunga la chiave sorteggiata, in byte. */
    public const KEY_BYTES = 32;

    /** Le forme ammesse per il nome del file sigillato, con e senza suffisso. */
    private const SEALED_NAME = '/^config(-[0-9a-f]{8})?\.sealed$/';

    /** La versione del formato. */
    private const FORMAT = 1;

    /** Il contesto della derivazione: separa questa chiave da ogni altro uso. */
    private const CONTEXT = 'klyra.secrets.seal';

    private const SALT_BYTES = 16;

    /** Tetto alla lettura del file sigillato. */
    private const MAX_BYTES = 262144;

    /** Tetto alla lettura dell'identità della macchina. */
    private const MACHINE_MAX_BYTES = 4096;

    /** Fin dove si scende decodificando l'intestazione del file sigillato, che è piatta. */
    private const HEADER_DEPTH = 8;

    /**
     * In quale forma c'è la configurazione, in chiaro o sigillata, e in quale file.
     *
     * @param string $source quale delle due forme è in vigore
     * @param string $file   il file che la porta
     */
    private function __construct(
        public readonly string $source,
        public readonly string $file,
    ) {
    }

    /**
     * La configurazione nella forma in cui c'è.
     *
     * @return self|null null se l'applicazione non è installata
     * @throws RuntimeException se la configurazione c'è in due forme
     */
    public static function locate(string $folder): ?self
    {
        $sealed = [];

        foreach ((array) glob($folder . '/config*.sealed') as $candidate) {
            if (is_string($candidate) && preg_match(self::SEALED_NAME, basename($candidate)) === 1) {
                $sealed[] = $candidate;
            }
        }

        if (count($sealed) > 1) {
            throw new RuntimeException('Più di un file di configurazione sigillato in ' . $folder . '.');
        }

        $plain = Config::path($folder);

        if ($sealed !== [] && $plain !== null) {
            throw new RuntimeException('Configurazione presente in due forme in ' . $folder . '.');
        }

        if ($sealed !== []) {
            return new self(self::SEALED, $sealed[0]);
        }

        return $plain === null ? null : new self(self::PLAIN, $plain);
    }

    /**
     * I valori della configurazione, aperti se serve.
     *
     * @return array<string, mixed>
     * @throws InvalidConfig se il file non contiene un elenco di valori
     * @throws RuntimeException se il sigillo non si apre su questa macchina
     */
    public function values(): array
    {
        if ($this->source === self::PLAIN) {
            $values = require $this->file;

            if (!is_array($values)) {
                throw new InvalidConfig([InvalidConfig::ROOT]);
            }

            return $values;
        }

        $content = $this->content();

        return self::open($content, self::keyMaterial($content), self::machineOrFail());
    }

    /**
     * I valori passati per lo schema.
     *
     * @throws InvalidConfig se un valore non rispetta lo schema
     */
    public function configuration(): Config
    {
        return Config::load($this->values());
    }

    /** Se questa installazione sa sigillare e aprire. */
    public static function available(): bool
    {
        return function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt');
    }

    /** L'identità di questa macchina, oppure null; un identificativo vuoto non vale. */
    public static function machine(string $file = self::MACHINE_FILE): ?string
    {
        $identity = trim((string) self::read($file, self::MACHINE_MAX_BYTES));

        return $identity === '' ? null : $identity;
    }

    /** La chiave sorteggiata, oppure null se manca o non ha la lunghezza giusta. */
    public static function key(string $file): ?string
    {
        $material = self::read($file, self::KEY_BYTES);

        return $material === null || strlen($material) !== self::KEY_BYTES ? null : $material;
    }

    /** Il percorso della chiave che apre un file sigillato, scritto nel file stesso. */
    public static function keyFile(string $content): ?string
    {
        $header = self::header($content);

        return $header === null ? null : $header['key'];
    }

    /**
     * Sigilla i valori con il materiale ricevuto.
     *
     * @param array<string, mixed> $values
     * @throws DependencyError se questa installazione non sa cifrare
     */
    public static function seal(array $values, string $key, string $machine, string $keyFile): string
    {
        if (!self::available()) {
            throw new DependencyError('Cifratura non disponibile su questa installazione.');
        }

        $salt = random_bytes(self::SALT_BYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        $payload = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            json_encode($values, JSON_THROW_ON_ERROR),
            self::additional($keyFile),
            $nonce,
            self::derive($key, $machine, $salt),
        );

        return json_encode([
            'format' => self::FORMAT,
            'key' => $keyFile,
            'salt' => base64_encode($salt),
            'nonce' => base64_encode($nonce),
            'payload' => base64_encode($payload),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * Apre un file sigillato, con un solo rifiuto per tutti i motivi.
     *
     * @return array<string, mixed>
     * @throws DependencyError se questa installazione non sa decifrare
     * @throws RuntimeException se il sigillo non si apre
     */
    public static function open(string $content, string $key, string $machine): array
    {
        if (!self::available()) {
            throw new DependencyError('Cifratura non disponibile su questa installazione.');
        }

        $header = self::header($content);

        if ($header === null) {
            throw new RuntimeException('Configurazione sigillata in una forma che non si riconosce.');
        }

        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            $header['payload'],
            self::additional($header['key']),
            $header['nonce'],
            self::derive($key, $machine, $header['salt']),
        );

        if ($plain === false) {
            throw new RuntimeException('Configurazione sigillata non apribile con il materiale di questa macchina.');
        }

        $values = json_decode($plain, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($values)) {
            throw new InvalidConfig([InvalidConfig::ROOT]);
        }

        return $values;
    }

    /** Il nome del file sigillato, con un suffisso sorteggiato. */
    public static function sealedName(string $plainFile): string
    {
        return preg_replace('/\.php$/', '.sealed', basename($plainFile)) ?? '';
    }

    /**
     * Scrive un file con un temporaneo e una rinomina, stringendo i permessi prima di scrivere il contenuto.
     *
     * @return bool falso se il file non si è potuto scrivere
     */
    public static function store(string $file, string $content, int $mode): bool
    {
        $temporary = $file . '.partial';

        if (is_file($temporary) && !unlink($temporary)) {
            return false;
        }

        $previous = umask(0077);

        try {
            $handle = fopen($temporary, 'xb');
        } finally {
            umask($previous);
        }

        if ($handle === false) {
            return false;
        }

        $written = chmod($temporary, $mode)
            && flock($handle, LOCK_EX)
            && fwrite($handle, $content) === strlen($content)
            && fflush($handle)
            && fsync($handle);

        fclose($handle);

        if (!$written || !rename($temporary, $file)) {
            unlink($temporary);

            return false;
        }

        return true;
    }

    /** Il contenuto del file sigillato di questa installazione. */
    private function content(): string
    {
        $content = self::read($this->file, self::MAX_BYTES);

        if ($content === null) {
            throw new RuntimeException('Configurazione sigillata non leggibile: ' . $this->file . '.');
        }

        return $content;
    }

    /** La chiave che apre una configurazione sigillata, cercata dove il file dice. */
    private static function keyMaterial(string $content): string
    {
        $keyFile = self::keyFile($content);

        if ($keyFile === null) {
            throw new RuntimeException('Configurazione sigillata in una forma che non si riconosce.');
        }

        $key = self::key($keyFile);

        if ($key === null) {
            throw new RuntimeException('Chiave del sigillo assente o di lunghezza sbagliata: ' . $keyFile . '.');
        }

        return $key;
    }

    /** L'identità della macchina, che qui non può mancare. */
    private static function machineOrFail(): string
    {
        $machine = self::machine();

        if ($machine === null) {
            throw new RuntimeException('Identità della macchina non leggibile: il sigillo non si può aprire.');
        }

        return $machine;
    }

    /** La chiave di cifratura derivata: la chiave sorteggiata è il materiale, l'identità della macchina il contesto. */
    private static function derive(string $key, string $machine, string $salt): string
    {
        return hash_hkdf(
            'sha256',
            $key,
            SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES,
            self::CONTEXT . "\n" . $machine,
            $salt,
        );
    }

    /** I dati autenticati: il percorso della chiave, in chiaro ma non sostituibile. */
    private static function additional(string $keyFile): string
    {
        return self::CONTEXT . "\n" . self::FORMAT . "\n" . $keyFile;
    }

    /**
     * L'intestazione del file sigillato, decodificata e convalidata.
     *
     * @return array{key: string, salt: string, nonce: string, payload: string}|null
     */
    private static function header(string $content): ?array
    {
        try {
            $fields = json_decode($content, true, self::HEADER_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($fields) || ($fields['format'] ?? null) !== self::FORMAT || !is_string($fields['key'] ?? null)) {
            return null;
        }

        $salt = self::bytes($fields['salt'] ?? null, self::SALT_BYTES);
        $nonce = self::bytes($fields['nonce'] ?? null, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $payload = self::bytes($fields['payload'] ?? null, null);

        if ($fields['key'] === '' || $salt === null || $nonce === null || $payload === null) {
            return null;
        }

        return ['key' => $fields['key'], 'salt' => $salt, 'nonce' => $nonce, 'payload' => $payload];
    }

    /** Un campo del file riportato ai suoi byte, della lunghezza attesa quando è dichiarata. */
    private static function bytes(mixed $value, ?int $length): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $decoded = base64_decode($value, true);

        if ($decoded === false || $decoded === '') {
            return null;
        }

        return $length !== null && strlen($decoded) !== $length ? null : $decoded;
    }

    /** Il contenuto di un file, oppure null se non c'è o non si legge. */
    private static function read(string $file, int $max): ?string
    {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        $size = filesize($file);

        if ($size === false || $size === 0 || $size > $max) {
            return null;
        }

        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }
}
