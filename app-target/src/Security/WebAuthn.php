<?php
declare(strict_types=1);

namespace Wf\Security;

/**
 * Le chiavi legate al dispositivo: che cosa si chiede al browser e come si verifica la risposta.
 *
 * L'attestato del modello non si verifica. La sfida è firmata con scadenza e browser. Algoritmi: P-256 e RSA.
 */
final class WebAuthn
{
    /** I due algoritmi accettati, nel registro COSE. */
    public const ES256 = -7;
    public const RS256 = -257;

    /** @var list<int> nell'ordine in cui si preferiscono */
    public const ALGORITHMS = [self::ES256, self::RS256];

    /** La lunghezza di una sfida, in byte. */
    public const CHALLENGE_BYTES = 32;

    /** Quanto resta valida una sfida: cinque minuti. */
    public const CHALLENGE_SECONDS = 300;

    /** Quanto il browser aspetta il dispositivo, in millisecondi. */
    public const TIMEOUT_MILLISECONDS = 120000;

    /** Le due cerimonie, come le nomina il browser. */
    public const CREATE = 'webauthn.create';
    public const GET = 'webauthn.get';

    /** Lunghezza massima del nome di una chiave. */
    public const NAME_MAX = 80;

    /** Lunghezza massima dell'identificativo di una chiave. */
    public const CREDENTIAL_MAX = 1023;

    /** Lunghezza massima della metà pubblica in DER. */
    public const KEY_MAX = 1024;

    /** La lunghezza dell'identificativo opaco del conto, in byte. */
    public const HANDLE_BYTES = 32;

    /** La forma dei byte fra pagina, browser e server. */
    public const ENCODED_SHAPE = Validator::ENCODED_SHAPE;

    /** La forma di una sfida emessa: scadenza, valore, firma. */
    public const ISSUED_SHAPE = '/^[0-9]{1,12}\.[0-9a-f]{64}\.[0-9a-f]{64}$/';

    /** I bit con cui il dispositivo dichiara che cosa ha fatto. */
    private const PRESENT = 0x01;
    private const VERIFIED = 0x04;
    private const ELIGIBLE = 0x08;
    private const BACKED_UP = 0x10;
    private const ATTESTED = 0x40;
    private const EXTENDED = 0x80;

    /** I nomi delle parti di una chiave COSE. */
    private const KEY_TYPE = 1;
    private const KEY_ALGORITHM = 3;
    private const KEY_CURVE = -1;
    private const KEY_X = -2;
    private const KEY_Y = -3;
    private const KEY_MODULUS = -1;
    private const KEY_EXPONENT = -2;
    private const TYPE_EC2 = 2;
    private const TYPE_RSA = 3;
    private const CURVE_P256 = 1;

    /** Le teste DER fisse delle due forme di chiave pubblica. */
    private const EC_HEAD = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00\x04";
    private const RSA_ALGORITHM = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";

    /** Il contesto dell'identificativo opaco. */
    private const HANDLE_CONTEXT = 'passkey-handle';

    /** Il contesto della firma della sfida. */
    private const CHALLENGE_CONTEXT = 'passkey-challenge';

    /** Byte dell'impronta dell'identificativo del sito. */
    private const RP_ID_HASH_BYTES = 32;

    /** Posizione delle bandiere nei dati del dispositivo. */
    private const FLAGS_AT = self::RP_ID_HASH_BYTES;

    /** Posizione del contatore delle firme. */
    private const COUNTER_AT = self::FLAGS_AT + 1;

    /** Byte del contatore delle firme. */
    private const COUNTER_BYTES = 4;

    /** La testa fissa dei dati del dispositivo. */
    private const HEAD_BYTES = self::COUNTER_AT + self::COUNTER_BYTES;

    /** Byte dell'identificativo del modello. */
    private const AAGUID_BYTES = 16;

    /** Byte della lunghezza dell'identificativo della chiave. */
    private const ID_LENGTH_BYTES = 2;

    /** La testa fissa della chiave dichiarata. */
    private const ATTESTED_HEAD_BYTES = self::AAGUID_BYTES + self::ID_LENGTH_BYTES;

    /** Cifre esadecimali dei cinque gruppi del modello. */
    private const AAGUID_GROUPS = [8, 4, 4, 4, 12];

    /** Caratteri di un gruppo base64, completato dal riempimento. */
    private const BASE64_QUANTUM = 4;

    /** Le parti di una sfida emessa. */
    private const ISSUED_PARTS = 3;

    /** Byte di una coordinata P-256. */
    private const EC_COORDINATE_BYTES = 32;

    /** Etichetta DER di un intero. */
    private const DER_INTEGER = 0x02;

    /** Etichetta DER di una stringa di bit. */
    private const DER_BIT_STRING = 0x03;

    /** Etichetta DER di una sequenza. */
    private const DER_SEQUENCE = 0x30;

    /** Il bit alto che farebbe leggere un intero DER come negativo. */
    private const DER_SIGN_BIT = 0x80;

    /** Il limite della lunghezza DER corta, e il segno di quella lunga. */
    private const DER_LONG_FORM = 0x80;

    /** Caratteri di una riga PEM. */
    private const PEM_LINE_LENGTH = 64;

    /** Byte in base64 per indirizzi, senza riempimento. */
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** I byte nella forma del browser, o null se la scrittura non è quella. */
    public static function decode(string $text): ?string
    {
        if (preg_match(self::ENCODED_SHAPE, $text) !== 1) {
            return null;
        }

        $bytes = base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (self::BASE64_QUANTUM - strlen($text) % self::BASE64_QUANTUM) % self::BASE64_QUANTUM), true);

        return $bytes === false ? null : $bytes;
    }

    /** Il nome del sito per il dispositivo: il solo host. */
    public static function rpId(string $baseUrl): string
    {
        $host = parse_url($baseUrl, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            throw new WebAuthnError('Indirizzo di base senza un host.');
        }

        return strtolower($host);
    }

    /** L'origine che il browser scrive nei dati firmati, in minuscolo. */
    public static function origin(string $baseUrl): string
    {
        $origin = strtolower(\Wf\Core\Url::origin($baseUrl));

        if ($origin === '') {
            throw new WebAuthnError('Indirizzo di base senza schema o host.');
        }

        return $origin;
    }

    /** L'identificativo opaco del conto per il dispositivo: derivato, così resta sempre lo stesso. */
    public static function handle(int $userId, string $key): string
    {
        return hash_hmac('sha256', self::HANDLE_CONTEXT . "\0" . $userId, $key, true);
    }

    /**
     * Una sfida nuova, firmata con scadenza e destinatario.
     *
     * @param string $binding l'impronta del tagliando del modulo o l'identificativo della sessione
     */
    public static function issue(int $now, string $binding, string $key): string
    {
        $expires = $now + self::CHALLENGE_SECONDS;
        $value = bin2hex(random_bytes(self::CHALLENGE_BYTES));

        return $expires . '.' . $value . '.' . self::seal($expires, $value, $binding, $key);
    }

    /** I byte della sfida emessa, o null se non è nostra, non è per questo browser o è scaduta. */
    public static function challengeOf(string $issued, int $now, string $binding, string $key): ?string
    {
        if (preg_match(self::ISSUED_SHAPE, $issued) !== 1) {
            return null;
        }

        [$expires, $value, $seal] = explode('.', $issued, self::ISSUED_PARTS);

        if (!hash_equals(self::seal((int) $expires, $value, $binding, $key), $seal)) {
            return null;
        }

        if ((int) $expires < $now) {
            return null;
        }

        $bytes = hex2bin($value);

        return $bytes === false ? null : $bytes;
    }

    /** La firma di una sfida, che la lega alla sua scadenza e a chi l'ha chiesta. */
    private static function seal(int $expires, string $value, string $binding, string $key): string
    {
        return hash_hmac('sha256', self::CHALLENGE_CONTEXT . "\0" . $expires . "\0" . $value . "\0" . $binding, $key);
    }

    /** Profondità massima del documento firmato dal browser. */
    private const CLIENT_DEPTH = 4;

    /**
     * I dati firmati dal browser, confrontati con cerimonia, sfida e origine.
     *
     * @return array<string, mixed>
     * @throws WebAuthnError se qualcosa non torna, con la ragione
     */
    public static function clientData(string $json, string $type, string $challenge, string $origin): array
    {
        $data = json_decode($json, true, self::CLIENT_DEPTH);

        if (!is_array($data)) {
            throw new WebAuthnError('Dati del client che non sono un oggetto.');
        }

        if (($data['type'] ?? null) !== $type) {
            throw new WebAuthnError('Cerimonia diversa da quella chiesta.');
        }

        $presented = $data['challenge'] ?? null;

        if (!is_string($presented) || !hash_equals(self::encode($challenge), $presented)) {
            throw new WebAuthnError('Sfida diversa da quella emessa.');
        }

        $from = $data['origin'] ?? null;

        if (!is_string($from) || !hash_equals($origin, $from)) {
            throw new WebAuthnError('Origine diversa da quella di questa installazione.');
        }

        return $data;
    }

    /**
     * I dati prodotti dal dispositivo.
     *
     * @return array{rpIdHash: string, present: bool, verified: bool, backedUp: bool, signCount: int, credential: array{aaguid: string, id: string, key: array<int|string, mixed>}|null}
     * @throws WebAuthnError se i byte non hanno la forma dichiarata
     */
    public static function authenticatorData(string $bytes): array
    {
        if (strlen($bytes) < self::HEAD_BYTES) {
            throw new WebAuthnError('Dati del dispositivo più corti della loro testa.');
        }

        $flags = ord($bytes[self::FLAGS_AT]);
        $counter = unpack('N', substr($bytes, self::COUNTER_AT, self::COUNTER_BYTES));
        $offset = self::HEAD_BYTES;
        $credential = null;

        if (($flags & self::ATTESTED) !== 0) {
            [$credential, $offset] = self::attestedCredential($bytes, $offset);
        }

        if (($flags & self::EXTENDED) !== 0) {
            [, $offset] = Cbor::first($bytes, $offset);
        }

        if ($offset !== strlen($bytes)) {
            throw new WebAuthnError('Byte in eccesso dopo i dati del dispositivo.');
        }

        return [
            'rpIdHash' => substr($bytes, 0, self::RP_ID_HASH_BYTES),
            'present' => ($flags & self::PRESENT) !== 0,
            'verified' => ($flags & self::VERIFIED) !== 0,
            'backedUp' => ($flags & self::ELIGIBLE) !== 0 && ($flags & self::BACKED_UP) !== 0,
            'signCount' => (int) ($counter[1] ?? 0),
            'credential' => $credential,
        ];
    }

    /**
     * La chiave dichiarata nei dati del dispositivo, con la posizione a cui finisce.
     *
     * @return array{0: array{aaguid: string, id: string, key: array<int|string, mixed>}, 1: int}
     * @throws WebAuthnError se i byte non hanno la forma dichiarata
     */
    private static function attestedCredential(string $bytes, int $offset): array
    {
        if (strlen($bytes) < $offset + self::ATTESTED_HEAD_BYTES) {
            throw new WebAuthnError('Dati del dispositivo senza la chiave dichiarata.');
        }

        $aaguid = substr($bytes, $offset, self::AAGUID_BYTES);
        $length = unpack('n', substr($bytes, $offset + self::AAGUID_BYTES, self::ID_LENGTH_BYTES));
        $idLength = (int) ($length[1] ?? 0);
        $offset += self::ATTESTED_HEAD_BYTES;

        if ($idLength === 0 || $idLength > self::CREDENTIAL_MAX || strlen($bytes) < $offset + $idLength) {
            throw new WebAuthnError('Identificativo della chiave di lunghezza impossibile.');
        }

        $id = substr($bytes, $offset, $idLength);
        $offset += $idLength;
        [$key, $offset] = Cbor::first($bytes, $offset);

        if (!is_array($key)) {
            throw new WebAuthnError('Chiave pubblica che non è una mappa.');
        }

        return [['aaguid' => $aaguid, 'id' => $id, 'key' => $key], $offset];
    }

    /**
     * L'attestato con cui una chiave nasce: se ne legge solo la forma.
     *
     * @return array{format: string, authData: string}
     * @throws WebAuthnError se l'attestato non ha la forma dichiarata
     */
    public static function attestation(string $object): array
    {
        $decoded = Cbor::decode($object);

        if (!is_array($decoded) || !is_string($decoded['fmt'] ?? null) || !is_string($decoded['authData'] ?? null)) {
            throw new WebAuthnError('Attestato senza forma o senza dati del dispositivo.');
        }

        return ['format' => $decoded['fmt'], 'authData' => $decoded['authData']];
    }

    /** La forma leggibile dell'identificativo del modello, o null. */
    public static function aaguid(string $bytes): ?string
    {
        if (strlen($bytes) !== self::AAGUID_BYTES || $bytes === str_repeat("\0", self::AAGUID_BYTES)) {
            return null;
        }

        $hex = bin2hex($bytes);

        $groups = [];
        $at = 0;

        foreach (self::AAGUID_GROUPS as $length) {
            $groups[] = substr($hex, $at, $length);
            $at += $length;
        }

        return implode('-', $groups);
    }

    /**
     * Una chiave che nasce, verificata nell'ordine della specifica e ridotta a quello che si conserva.
     *
     * @return array{credentialId: string, publicKey: string, algorithm: int, signCount: int, aaguid: ?string, backedUp: bool, verified: bool}
     * @throws WebAuthnError con la ragione, per il registro
     */
    public static function registration(
        string $attestationObject,
        string $clientJson,
        string $challenge,
        string $origin,
        string $rpId,
    ): array {
        self::clientData($clientJson, self::CREATE, $challenge, $origin);
        $attestation = self::attestation($attestationObject);
        $data = self::authenticatorData($attestation['authData']);

        if (!hash_equals(hash('sha256', $rpId, true), $data['rpIdHash'])) {
            throw new WebAuthnError('Chiave legata a un altro sito.');
        }

        if (!$data['present']) {
            throw new WebAuthnError('Dispositivo che non dichiara la presenza della persona.');
        }

        if ($data['credential'] === null) {
            throw new WebAuthnError('Dati del dispositivo senza una chiave nuova.');
        }

        $key = self::publicKey($data['credential']['key']);

        return [
            'credentialId' => $data['credential']['id'],
            'publicKey' => $key['der'],
            'algorithm' => $key['algorithm'],
            'signCount' => $data['signCount'],
            'aaguid' => self::aaguid($data['credential']['aaguid']),
            'backedUp' => $data['backedUp'],
            'verified' => $data['verified'],
        ];
    }

    /**
     * Una chiave che si presenta: firma verificata e contatore che deve avanzare.
     *
     * @param array{publicKey: string, algorithm: int, signCount: int} $stored
     * @param array{clientJson: string, authData: string, signature: string} $response
     * @return array{signCount: int, verified: bool}
     * @throws WebAuthnError con la ragione, per il registro
     */
    public static function assertion(array $stored, array $response, string $challenge, string $origin, string $rpId): array
    {
        $clientJson = $response['clientJson'];
        $authData = $response['authData'];
        self::clientData($clientJson, self::GET, $challenge, $origin);
        $data = self::authenticatorData($authData);

        if (!hash_equals(hash('sha256', $rpId, true), $data['rpIdHash'])) {
            throw new WebAuthnError('Firma per un altro sito.');
        }

        if (!$data['present']) {
            throw new WebAuthnError('Dispositivo che non dichiara la presenza della persona.');
        }

        $signed = $authData . hash('sha256', $clientJson, true);

        if (!self::verify($stored['publicKey'], $stored['algorithm'], $signed, $response['signature'])) {
            throw new WebAuthnError('Firma che non torna con la chiave conservata.');
        }

        if (($data['signCount'] > 0 || $stored['signCount'] > 0) && $data['signCount'] <= $stored['signCount']) {
            throw new WebAuthnError('Contatore delle firme che non avanza: la chiave potrebbe essere stata copiata.', WebAuthnError::CLONE);
        }

        return ['signCount' => $data['signCount'], 'verified' => $data['verified']];
    }

    /**
     * La metà pubblica in DER, con il suo algoritmo.
     *
     * @param array<int|string, mixed> $cose
     * @return array{algorithm: int, der: string}
     * @throws WebAuthnError se la chiave non è di un tipo o di un algoritmo accettato
     */
    public static function publicKey(array $cose): array
    {
        $type = $cose[self::KEY_TYPE] ?? null;
        $algorithm = $cose[self::KEY_ALGORITHM] ?? null;

        if (!in_array($algorithm, self::ALGORITHMS, true)) {
            throw new WebAuthnError('Algoritmo della chiave che qui non si accetta.');
        }

        if ($type === self::TYPE_EC2 && $algorithm === self::ES256) {
            $x = $cose[self::KEY_X] ?? null;
            $y = $cose[self::KEY_Y] ?? null;

            if (
                ($cose[self::KEY_CURVE] ?? null) !== self::CURVE_P256
                || !is_string($x) || !is_string($y) || strlen($x) !== self::EC_COORDINATE_BYTES || strlen($y) !== self::EC_COORDINATE_BYTES
            ) {
                throw new WebAuthnError('Chiave ellittica di forma inattesa.');
            }

            return ['algorithm' => self::ES256, 'der' => self::EC_HEAD . $x . $y];
        }

        if ($type === self::TYPE_RSA && $algorithm === self::RS256) {
            $modulus = $cose[self::KEY_MODULUS] ?? null;
            $exponent = $cose[self::KEY_EXPONENT] ?? null;

            if (!is_string($modulus) || !is_string($exponent) || $modulus === '' || $exponent === '') {
                throw new WebAuthnError('Chiave RSA di forma inattesa.');
            }

            $numbers = self::der(self::DER_SEQUENCE, self::integer($modulus) . self::integer($exponent));
            $der = self::der(self::DER_SEQUENCE, self::RSA_ALGORITHM . self::der(self::DER_BIT_STRING, "\0" . $numbers));

            if (strlen($der) > self::KEY_MAX) {
                throw new WebAuthnError('Chiave RSA più lunga di quanto si conservi.');
            }

            return ['algorithm' => self::RS256, 'der' => $der];
        }

        throw new WebAuthnError('Tipo di chiave che qui non si accetta.');
    }

    /** Se la firma è quella della chiave su questi dati. */
    public static function verify(string $der, int $algorithm, string $data, string $signature): bool
    {
        if (!in_array($algorithm, self::ALGORITHMS, true) || $signature === '') {
            return false;
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), self::PEM_LINE_LENGTH, "\n") . "-----END PUBLIC KEY-----\n";
        $public = openssl_pkey_get_public($pem);

        if ($public === false) {
            return false;
        }

        return openssl_verify($data, $signature, $public, OPENSSL_ALGO_SHA256) === 1;
    }

    /** Un intero DER, con lo zero in testa se il primo bit è alto. */
    private static function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");

        if ($bytes === '' || (ord($bytes[0]) & self::DER_SIGN_BIT) !== 0) {
            $bytes = "\0" . $bytes;
        }

        return self::der(self::DER_INTEGER, $bytes);
    }

    /** Un elemento DER: etichetta, lunghezza, contenuto. */
    private static function der(int $tag, string $content): string
    {
        $length = strlen($content);

        if ($length < self::DER_LONG_FORM) {
            return chr($tag) . chr($length) . $content;
        }

        $encoded = ltrim(pack('N', $length), "\0");

        return chr($tag) . chr(self::DER_LONG_FORM | strlen($encoded)) . $encoded . $content;
    }
}
