<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli header di protezione di ogni risposta, compresi rifiuti e pagine di errore.
 * Il nonce della politica dei contenuti cambia a ogni richiesta.
 */
final class SecurityHeaders
{
    /** I byte casuali del nonce: sedici, cioè 128 bit. */
    private const NONCE_BYTES = 16;

    /** La durata del vincolo di trasporto: due anni. */
    private const TRANSPORT_MAX_AGE_SECONDS = 63072000;

    /** Il vincolo di trasporto per intero, uguale a quello del web server. */
    public const TRANSPORT_POLICY = 'max-age=' . self::TRANSPORT_MAX_AGE_SECONDS . '; includeSubDomains; preload';

    /** Le capacità del dispositivo che la pagina non può chiedere; le chiavi di accesso restano permesse. */
    private const DEVICE_POLICY = 'accelerometer=(), autoplay=(), camera=(), display-capture=(), '
        . 'encrypted-media=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), '
        . 'midi=(), payment=(), screen-wake-lock=(), serial=(), usb=(), xr-spatial-tracking=()';

    /** Il nome del punto di raccolta dei rilievi. */
    public const REPORT_GROUP = 'policy';

    /** Il nome dell'unica politica dei tipi fidati, ripetuto in public/assets/js/app.js. */
    public const WORKER_POLICY = 'klyra-worker';

    /**
     * Le direttive che dicono dove mandare i rilievi e non che cosa la pagina può fare.
     *
     * @var list<string>
     */
    private const COLLECTION_DIRECTIVES = ['report-uri', 'report-to'];

    /** Che cosa l'uscita chiede al browser di svuotare: cache, cookie e depositi. */
    public const CLEARED = ['cache', 'cookies', 'storage'];

    /** Il nome dell'intestazione che porta quella richiesta. */
    public const CLEARING_HEADER = 'Clear-Site-Data';

    /**
     * Riceve il numero usato una volta sola per gli script e lo stile in linea della pagina.
     *
     * @param string|\Closure(): string $inlineStyle l'impronta del foglio in linea, o la funzione che la calcola
     */
    private function __construct(private readonly string $nonce, private readonly string|\Closure $inlineStyle)
    {
    }

    /**
     * L'intestazione con cui l'uscita chiede al browser di svuotare i dati dell'origine. Pura.
     *
     * @return array<string, string>
     */
    public static function clearing(): array
    {
        return [self::CLEARING_HEADER => '"' . implode('", "', self::CLEARED) . '"'];
    }

    /**
     * Il nonce della richiesta e l'impronta del foglio in linea, calcolata solo quando l'intestazione si scrive.
     *
     * @param string|\Closure(): string $inlineStyle
     */
    public static function generate(string|\Closure $inlineStyle = ''): self
    {
        return new self(base64_encode(random_bytes(self::NONCE_BYTES)), $inlineStyle);
    }

    /** Il valore da stampare nell'attributo nonce di uno script in linea. */
    public function nonce(): string
    {
        return $this->nonce;
    }

    /**
     * Gli header da inviare, nome verso valore.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return [
            'Content-Security-Policy' => self::contentPolicy($this->nonce, is_string($this->inlineStyle) ? $this->inlineStyle : ($this->inlineStyle)()),

            'Reporting-Endpoints' => self::REPORT_GROUP . '="' . Url::to(Routes::VIOLATIONS) . '"',

            'Strict-Transport-Security' => self::TRANSPORT_POLICY,

            'X-Content-Type-Options' => 'nosniff',

            'X-Frame-Options' => 'DENY',

            'Referrer-Policy' => 'no-referrer',

            'Permissions-Policy' => self::DEVICE_POLICY,

            'X-Robots-Tag' => 'noindex, nofollow',
        ] + self::ISOLATION;
    }

    /**
     * Le tre politiche di isolamento fra origini, ognuna al valore più severo.
     *
     * @var array<string, string>
     */
    private const ISOLATION = [
        // La prima separa il gruppo di finestre, così chi apriamo non può portarci su una pagina falsa.
        'Cross-Origin-Opener-Policy' => 'same-origin',

        // La seconda vuole che ogni risorsa incorporata accetti di esserlo.
        'Cross-Origin-Embedder-Policy' => 'require-corp',

        // La terza impedisce ad altre origini di incorporare le nostre risposte.
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    /** Scrive gli header sulla risposta in partenza, da un posto solo. */
    public function send(): void
    {
        header_remove('X-Powered-By');

        foreach ($this->all() as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /**
     * Le direttive dichiarate dalla politica, ricavate dalla politica stessa. Pura.
     *
     * @return list<string>
     */
    public static function directives(): array
    {
        $names = [];

        foreach (explode('; ', self::contentPolicy('', '')) as $part) {
            $name = explode(' ', trim($part))[0];

            if ($name !== '' && !in_array($name, self::COLLECTION_DIRECTIVES, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /** La politica dei contenuti: tutto dalla propria origine, script con il nonce e stili con l'impronta. */
    private static function contentPolicy(string $nonce, string $inlineStyle): string
    {
        return implode('; ', array_merge([
            "default-src 'self'",
            "script-src 'self' 'nonce-" . $nonce . "'",
            "style-src 'self'" . ($inlineStyle === '' ? '' : " '" . $inlineStyle . "'"),
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "object-src 'none'",
        ], self::scriptSafety(), self::reporting()));
    }

    /**
     * Le direttive che tolgono agli script la strada verso markup o codice, salvo la politica nominata.
     *
     * @return list<string>
     */
    private static function scriptSafety(): array
    {
        return [
        "require-trusted-types-for 'script'",

        'trusted-types ' . self::WORKER_POLICY,
        ];
    }

    /**
     * Dove vanno i rilievi, e il passaggio al canale cifrato delle richieste in chiaro.
     *
     * @return list<string>
     */
    private static function reporting(): array
    {
        return [
        'report-uri ' . Url::to(Routes::VIOLATIONS),
        'report-to ' . self::REPORT_GROUP,

        'upgrade-insecure-requests',
        ];
    }
}
