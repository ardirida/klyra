<?php
declare(strict_types=1);

namespace Wf\Core;

use Closure;
use ErrorException;

/**
 * Il permesso di uscita: dove può arrivare una richiesta del prodotto.
 * Nega rete privata e metadati dell'ospite; chi chiama si connette all'indirizzo restituito e non segue redirezioni da sé.
 */
final class Outbound
{
    /** Il nome dell'evento con cui un rifiuto entra nel registro. */
    public const EVENT = 'outbound.refuse';

    /** I motivi di rifiuto, distinti solo nel registro e mai detti a chi ha mandato l'indirizzo. */
    public const MALFORMED = 'malformed';
    public const SCHEME = 'scheme';
    public const CREDENTIALS = 'credentials';
    public const PORT = 'port';
    public const HOST = 'host';
    public const NAME = 'name';
    public const UNRESOLVED = 'unresolved';
    public const LOOPBACK = 'loopback';
    public const PRIVATE_NETWORK = 'private';
    public const LINK_LOCAL = 'link_local';
    public const METADATA = 'metadata';
    public const MULTICAST = 'multicast';
    public const RESERVED = 'reserved';
    public const HOPS = 'hops';

    /** Gli schemi ammessi con la loro unica porta: solo il trasporto cifrato. */
    public const SCHEMES = ['https' => 443];

    /** Quante redirezioni si seguono al massimo: tre. */
    public const MAX_HOPS = 3;

    /** La lunghezza massima di un nome di host, come la dichiara il sistema dei nomi. */
    public const MAX_HOST_LENGTH = 253;

    /** Gli indirizzi dei metadati dell'ospite, nominati perché nel registro si capisca cosa si cercava. */
    public const METADATA_ADDRESSES = [
        '169.254.169.254',
        '169.254.170.2',
        '100.100.100.200',
        'fd00:ec2::254',
    ];

    /** I nomi che stanno per una destinazione interna, fermati prima di spendere una risoluzione. */
    public const INTERNAL_SUFFIXES = [
        'localhost',
        'local',
        'internal',
        'intranet',
        'lan',
        'localdomain',
        'home.arpa',
    ];

    /**
     * Gli intervalli che non si contattano, ognuno con il suo motivo nel registro.
     *
     * @var list<array{0: string, 1: int, 2: string}>
     */
    private const V4_BLOCKS = [
        ['0.0.0.0', 8, self::RESERVED],
        ['10.0.0.0', 8, self::PRIVATE_NETWORK],
        ['100.64.0.0', 10, self::PRIVATE_NETWORK],
        ['127.0.0.0', 8, self::LOOPBACK],
        ['169.254.0.0', 16, self::LINK_LOCAL],
        ['172.16.0.0', 12, self::PRIVATE_NETWORK],
        ['192.0.0.0', 24, self::RESERVED],
        ['192.0.2.0', 24, self::RESERVED],
        ['192.88.99.0', 24, self::RESERVED],
        ['192.168.0.0', 16, self::PRIVATE_NETWORK],
        ['198.18.0.0', 15, self::RESERVED],
        ['198.51.100.0', 24, self::RESERVED],
        ['203.0.113.0', 24, self::RESERVED],
        ['224.0.0.0', 4, self::MULTICAST],
        ['240.0.0.0', 4, self::RESERVED],
    ];

    /** @var list<array{0: string, 1: int, 2: string}> */
    private const V6_BLOCKS = [
        ['::', 128, self::RESERVED],
        ['::1', 128, self::LOOPBACK],
        ['100::', 64, self::RESERVED],
        ['2001::', 32, self::RESERVED],
        ['2001:db8::', 32, self::RESERVED],
        ['2002::', 16, self::RESERVED],
        ['fc00::', 7, self::PRIVATE_NETWORK],
        ['fe80::', 10, self::LINK_LOCAL],
        ['ff00::', 8, self::MULTICAST],
    ];

    /**
     * Gli intervalli che portano un indirizzo a quattro byte dentro uno a sedici.
     *
     * @var list<array{0: string, 1: int}>
     */
    private const WRAPPERS = [
        ['::ffff:0:0', 96],
        ['64:ff9b::', 96],
    ];

    /** La forma di un nome di host: etichette di lettere, cifre e trattini. */
    private const HOST_SHAPE = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/';

    /**
     * Riceve il registro e chi traduce un nome in indirizzi, per controllare dove si va prima di andarci.
     *
     * @param Closure(string): list<string> $resolver
     */
    private function __construct(
        private readonly Logger $logger,
        private readonly Closure $resolver,
    ) {
    }

    /** Il permesso che chiede i nomi al sistema dei nomi della macchina. */
    public static function system(Logger $logger): self
    {
        return new self($logger, self::lookup(...));
    }

    /**
     * Il permesso con un risolutore dato da fuori, per le prove senza rete.
     *
     * @param callable(string): list<string> $resolver
     */
    public static function withResolver(Logger $logger, callable $resolver): self
    {
        return new self($logger, $resolver(...));
    }

    /**
     * L'indirizzo a cui connettersi, oppure null se la destinazione è rifiutata.
     *
     * @param int $hop quante redirezioni sono già state seguite
     */
    public function address(string $url, int $hop = 0): ?string
    {
        $started = hrtime(true);
        $reason = self::shape($url, $hop);
        $addresses = [];

        if ($reason === null) {
            $host = (string) self::hostOf($url);
            $addresses = self::literal($host) === null ? ($this->resolver)($host) : [$host];
            $reason = self::forAddresses($addresses);
        }

        if ($reason !== null) {
            $this->logger->write(
                Logger::WARNING,
                self::EVENT,
                'refused',
                sprintf(
                    'Uscita negata verso %s: %s. Redirezione %d, %d ms.',
                    self::hostOf($url) ?? '-',
                    $reason,
                    $hop,
                    (int) round((hrtime(true) - $started) / 1000000),
                ),
            );

            return null;
        }

        return $addresses[0];
    }

    /**
     * Il motivo del rifiuto, oppure null se la destinazione è ammessa. Pura.
     *
     * @param list<string> $addresses gli indirizzi del nome, ignorati se l'host è già un indirizzo
     */
    public static function refusal(string $url, array $addresses = [], int $hop = 0): ?string
    {
        $reason = self::shape($url, $hop);

        if ($reason !== null) {
            return $reason;
        }

        $host = (string) self::hostOf($url);

        return self::forAddresses(self::literal($host) === null ? $addresses : [$host]);
    }

    /** Il motivo per cui la forma della destinazione si rifiuta prima di chiedere ai nomi, oppure null. Pura. */
    public static function shape(string $url, int $hop = 0): ?string
    {
        if ($hop < 0 || $hop > self::MAX_HOPS) {
            return self::HOPS;
        }

        if (preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return self::MALFORMED;
        }

        $parts = parse_url($url);

        if (!is_array($parts)) {
            return self::MALFORMED;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (!isset(self::SCHEMES[$scheme])) {
            return self::SCHEME;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return self::CREDENTIALS;
        }

        if ((int) ($parts['port'] ?? self::SCHEMES[$scheme]) !== self::SCHEMES[$scheme]) {
            return self::PORT;
        }

        return self::hostFault($url);
    }

    /** Il difetto del nome dell'host, oppure null se è utilizzabile. */
    private static function hostFault(string $url): ?string
    {
        $host = self::hostOf($url);

        if ($host === null || $host === '' || strlen($host) > self::MAX_HOST_LENGTH) {
            return self::HOST;
        }

        if (self::literal($host) !== null) {
            return null;
        }

        if (preg_match(self::HOST_SHAPE, $host) !== 1) {
            return self::HOST;
        }

        $labels = explode('.', $host);

        if (ctype_digit($labels[count($labels) - 1])) {
            return self::HOST;
        }

        return count($labels) < 2 || self::internal($host) ? self::NAME : null;
    }

    /**
     * Il motivo per cui non ci si connette a questi indirizzi, oppure null; ne basta uno negato. Pura.
     *
     * @param list<string> $addresses
     */
    public static function forAddresses(array $addresses): ?string
    {
        if ($addresses === []) {
            return self::UNRESOLVED;
        }

        foreach ($addresses as $address) {
            $reason = self::forAddress($address);

            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }

    /** Il motivo per cui l'indirizzo non si contatta, oppure null. Pura. */
    public static function forAddress(string $address): ?string
    {
        $packed = self::literal($address);

        if ($packed === null) {
            return self::MALFORMED;
        }

        if (strlen($packed) === 16) {
            $embedded = self::embedded($packed);
            $packed = $embedded ?? $packed;
        }

        foreach (self::METADATA_ADDRESSES as $known) {
            if (inet_pton($known) === $packed) {
                return self::METADATA;
            }
        }

        foreach (strlen($packed) === 4 ? self::V4_BLOCKS : self::V6_BLOCKS as [$network, $bits, $reason]) {
            if (self::within($packed, $network, $bits)) {
                return $reason;
            }
        }

        return null;
    }

    /** L'host della destinazione, normalizzato, oppure null. Pura. */
    public static function hostOf(string $url): ?string
    {
        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['host'])) {
            return null;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));

        return str_ends_with($host, '.') ? substr($host, 0, -1) : $host;
    }

    /** Se questo nome dichiara da sé una destinazione interna. */
    private static function internal(string $host): bool
    {
        foreach (self::INTERNAL_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        return false;
    }

    /** La forma binaria di un indirizzo scritto per esteso, oppure null; niente abbreviazioni. */
    private static function literal(string $host): ?string
    {
        $packed = inet_pton($host);

        return $packed === false ? null : $packed;
    }

    /** L'indirizzo di quattro byte trasportato dentro uno di sedici, se c'è. */
    private static function embedded(string $packed): ?string
    {
        foreach (self::WRAPPERS as [$network, $bits]) {
            if (self::within($packed, $network, $bits)) {
                return substr($packed, 12, 4);
            }
        }

        return null;
    }

    /** Se un indirizzo in forma binaria cade dentro un intervallo. */
    private static function within(string $packed, string $network, int $bits): bool
    {
        $reference = inet_pton($network);

        if ($reference === false || strlen($reference) !== strlen($packed)) {
            return false;
        }

        $whole = intdiv($bits, 8);

        if ($whole > 0 && strncmp($packed, $reference, $whole) !== 0) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($packed[$whole]) & $mask) === (ord($reference[$whole]) & $mask);
    }

    /**
     * Gli indirizzi di un nome; un nome che non risolve dà un elenco vuoto.
     *
     * @return list<string>
     */
    private static function lookup(string $host): array
    {
        try {
            $records = dns_get_record($host, DNS_A | DNS_AAAA);
        } catch (ErrorException) {
            return [];
        }

        if ($records === false) {
            return [];
        }

        $found = [];

        foreach ($records as $record) {
            $value = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($value) && $value !== '') {
                $found[] = $value;
            }
        }

        return $found;
    }
}
