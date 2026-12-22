<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Un rilievo della politica dei contenuti, ridotto a quello che si può contare.
 *
 * Ogni campo diventa un valore di un insieme chiuso, così chi manda non decide quante righe nascono. Pura.
 */
final class Violation
{
    /** La nostra origine. */
    public const OWN = ViolationSource::Own->value;

    /** Uno script o uno stile in linea. */
    public const INLINE = ViolationSource::Inline->value;

    /** Una stringa eseguita come codice. */
    public const EVALUATION = ViolationSource::Evaluation->value;

    /** Un indirizzo che contiene i dati. */
    public const EMBEDDED = ViolationSource::Embedded->value;

    /** Un'estensione del browser. */
    public const EXTENSION = ViolationSource::Extension->value;

    /** Un'altra origine: il caso da guardare. */
    public const EXTERNAL = ViolationSource::External->value;

    /** Niente di riconoscibile. */
    public const UNKNOWN = ViolationSource::Unknown->value;

    /**
     * Le nature ammesse di una risorsa rifiutata.
     *
     * @var list<string>
     */
    public const SOURCES = [
        self::OWN,
        self::INLINE,
        self::EVALUATION,
        self::EMBEDDED,
        self::EXTENSION,
        self::EXTERNAL,
        self::UNKNOWN,
    ];

    /** La direttiva che raccoglie quelle non dichiarate. */
    public const OTHER = 'other';

    /**
     * I suffissi di specializzazione di una direttiva.
     *
     * @var list<string>
     */
    private const SPECIALISATIONS = ['-elem', '-attr'];

    /**
     * I prefissi delle estensioni dei browser.
     *
     * @var list<string>
     */
    private const EXTENSION_SCHEMES = [
        'chrome-extension:',
        'moz-extension:',
        'safari-extension:',
        'safari-web-extension:',
        'ms-browser-extension:',
        'webkit-masked-url:',
    ];

    /**
     * Gli schemi che portano i dati nell'indirizzo.
     *
     * @var list<string>
     */
    private const EMBEDDED_SCHEMES = ['data:', 'blob:', 'filesystem:'];

    /**
     * Le parole che nominano un punto del documento.
     *
     * @var list<string>
     */
    private const INLINE_WORDS = ['inline'];

    /**
     * Le parole che nominano l'esecuzione di una stringa.
     *
     * @var list<string>
     */
    private const EVALUATION_WORDS = ['eval', 'wasm-eval', 'wasm-unsafe-eval'];

    /** Rilievi massimi per invio. */
    public const MAX_REPORTS = 16;

    /**
     * I rilievi di un corpo decodificato, nella forma comune e con un tetto.
     *
     * @param mixed $decoded
     * @return list<array{directive: string, blocked: string, document: string}>
     */
    public static function reports(mixed $decoded): array
    {
        if (!is_array($decoded)) {
            return [];
        }

        $candidates = isset($decoded['csp-report']) ? [$decoded] : $decoded;

        if (!is_array($candidates)) {
            return [];
        }

        $reports = [];

        foreach ($candidates as $candidate) {
            if (count($reports) >= self::MAX_REPORTS) {
                break;
            }

            $single = self::single($candidate);

            if ($single !== null) {
                $reports[] = $single;
            }
        }

        return $reports;
    }

    /**
     * La direttiva di un rilievo fra quelle dichiarate, senza suffisso.
     *
     * @param list<string> $declared i nomi delle direttive della politica
     */
    public static function directiveOf(string $reported, array $declared): string
    {
        $name = strtolower(trim(explode(' ', trim($reported))[0]));

        if ($name === '') {
            return self::OTHER;
        }

        foreach (self::SPECIALISATIONS as $suffix) {
            if (str_ends_with($name, $suffix)) {
                $name = substr($name, 0, -strlen($suffix));
                break;
            }
        }

        return in_array($name, $declared, true) ? $name : self::OTHER;
    }

    /**
     * La natura della risorsa rifiutata; l'ordine dei confronti conta.
     *
     * @param string $origin la nostra origine, nella forma schema://host
     */
    public static function sourceOf(string $blocked, string $origin): string
    {
        $value = strtolower(trim($blocked));

        if ($value === '') {
            return self::UNKNOWN;
        }

        if (in_array($value, self::INLINE_WORDS, true)) {
            return self::INLINE;
        }

        if (in_array($value, self::EVALUATION_WORDS, true)) {
            return self::EVALUATION;
        }

        if (in_array($value, ['self', 'same-origin'], true)) {
            return self::OWN;
        }

        foreach (self::EXTENSION_SCHEMES as $scheme) {
            if (str_starts_with($value, $scheme)) {
                return self::EXTENSION;
            }
        }

        foreach (self::EMBEDDED_SCHEMES as $scheme) {
            if (str_starts_with($value, $scheme)) {
                return self::EMBEDDED;
            }
        }

        $origin = strtolower(trim($origin));

        if ($origin !== '' && ($value === $origin || str_starts_with($value, $origin . '/'))) {
            return self::OWN;
        }

        return str_contains($value, '://') ? self::EXTERNAL : self::UNKNOWN;
    }

    /**
     * Un rilievo nella forma comune, o null; i nomi si cercano nelle due grafie.
     *
     * @return array{directive: string, blocked: string, document: string}|null
     */
    private static function single(mixed $candidate): ?array
    {
        if (!is_array($candidate)) {
            return null;
        }

        $body = $candidate['csp-report'] ?? $candidate['body'] ?? $candidate;

        if (!is_array($body)) {
            return null;
        }

        $directive = self::field($body, ['effective-directive', 'effectiveDirective', 'violated-directive', 'violatedDirective']);
        $blocked = self::field($body, ['blocked-uri', 'blockedURL', 'blockedURI']);
        $document = self::field($body, ['document-uri', 'documentURL', 'documentURI']);

        if ($directive === '' && $blocked === '' && $document === '') {
            return null;
        }

        return ['directive' => $directive, 'blocked' => $blocked, 'document' => $document];
    }

    /**
     * Il primo dei nomi che porta una stringa, vuoto se nessuno.
     *
     * @param array<array-key, mixed> $body
     * @param list<string> $names
     */
    private static function field(array $body, array $names): string
    {
        foreach ($names as $name) {
            $value = $body[$name] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return '';
    }
}
