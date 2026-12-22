<?php
declare(strict_types=1);

namespace Wf\View;

use RuntimeException;
use Wf\Core\Url;

/**
 * L'indirizzo di un file statico, con l'impronta del contenuto nel nome.
 *
 * Senza elenco delle corrispondenze, come in sviluppo, resta l'indirizzo nudo. La regola sta solo qui:
 * la usano il pacchetto e le pagine.
 */
final class Asset
{
    /** Le cifre dell'impronta nel nome: bastano a non confondere due versioni dello stesso file. */
    public const HASH_LENGTH = 12;

    /** L'elenco delle corrispondenze, accanto a questo file nella cartella composta. */
    public const MANIFEST = 'asset-manifest.php';

    /** Il solo ramo i cui file cambiano nome con il contenuto. */
    public const BRANCH = '/assets';

    /** Il foglio comune a ogni schermata, compilato in anticipo dalle sorgenti in style/. */
    public const SHEET = '/assets/css/app.css';

    /**
     * I fogli che una rotta aggiunge, per nome. Nessuna loro regola deve servire al primo dipinto.
     *
     * @var array<string, string>
     */
    public const ROUTE_SHEETS = [
        'print' => '/assets/css/print.css',
    ];

    /**
     * I fogli per la sola stampa.
     *
     * @var list<string>
     */
    public const PRINT_SHEETS = ['print'];

    /**
     * I moduli che una rotta aggiunge a quello comune, per nome.
     *
     * @var array<string, string>
     */
    public const ROUTE_SCRIPTS = [
        'proof' => '/assets/js/proof.mjs',
        'live' => '/assets/js/live.mjs',
        'password' => '/assets/js/password.mjs',
        'passcode' => '/assets/js/passcode.mjs',
        'passkey' => '/assets/js/passkey.mjs',
    ];

    /**
     * Il guscio dell'applicazione: solo file statici, mai documenti o risposte con i dati.
     *
     * @var list<string>
     */
    public const SHELL = [
        self::SHEET,
        '/assets/js/app.js',
        '/assets/font/instrument-sans-latin-wght-normal.woff2',
        '/assets/font/instrument-serif-latin-400-italic.woff2',
        '/assets/font/geist-mono-latin-wght-normal.woff2',
    ];

    /**
     * @var array<string, string>|null
     */
    private static ?array $manifest = null;

    /** Il foglio critico da mettere in linea, con gli indirizzi relativi resi interi. */
    public static function inlineStyle(): string
    {
        static $composed = null;
        $manifest = self::manifest();
        $base = Url::base();

        if ($composed !== null && $composed['manifest'] === $manifest && $composed['base'] === $base) {
            return $composed['style'];
        }

        $text = (string) file_get_contents(__DIR__ . '/partials/critical.css');
        $text = trim((string) preg_replace('#/\*.*?\*/#s', '', $text)) . "\n";
        $map = [];

        foreach (self::references(self::SHEET, $text) as $spelling => $logical) {
            if (str_starts_with($logical, self::BRANCH . '/') && preg_match('#url\(\s*["\']?' . preg_quote($spelling, '#') . '#', $text) === 1) {
                $map[$spelling] = self::url($logical);
            }
        }

        $style = self::rewrite($text, $map);
        $composed = ['manifest' => $manifest, 'base' => $base, 'style' => $style];

        return $style;
    }

    /** L'impronta del foglio critico per la politica dei contenuti: è uguale per ogni pagina. */
    public static function inlineStyleSource(): string
    {
        return 'sha256-' . base64_encode(hash('sha256', self::inlineStyle(), true));
    }

    /** Un foglio senza commenti né righe vuote, una dichiarazione per riga. */
    public static function compactStyle(string $css): string
    {
        $text = (string) preg_replace_callback(
            '#("(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\')|/\*.*?\*/#s',
            static fn (array $match): string => $match[1] ?? '',
            $css,
        );
        $text = (string) preg_replace('/^[ \t]+|[ \t]+$/m', '', $text);

        return ltrim((string) preg_replace('/\n{2,}/', "\n", $text), "\n");
    }

    /** L'indirizzo di un file statico dal suo nome logico, con il percorso di base. */
    public static function url(string $logical): string
    {
        return Url::to(self::name($logical));
    }

    /** Il nome sul disco, senza il percorso di base. */
    public static function name(string $logical): string
    {
        return self::manifest()[$logical] ?? $logical;
    }

    /**
     * Gli indirizzi veri dei file del guscio, da passare al lavoratore di servizio.
     *
     * @return list<string>
     */
    public static function shell(): array
    {
        $urls = [];

        foreach (self::SHELL as $logical) {
            $urls[] = self::url($logical);
        }

        return $urls;
    }

    /**
     * L'indirizzo del foglio di una rotta.
     *
     * @throws RuntimeException se il nome non è dichiarato
     */
    public static function routeSheet(string $name): string
    {
        if (!isset(self::ROUTE_SHEETS[$name])) {
            throw new RuntimeException('Foglio di rotta non dichiarato: ' . $name . '.');
        }

        return self::url(self::ROUTE_SHEETS[$name]);
    }

    /** Il supporto di un foglio di rotta, oppure null per lo schermo. */
    public static function sheetMedia(string $name): ?string
    {
        return in_array($name, self::PRINT_SHEETS, true) ? 'print' : null;
    }

    /**
     * L'indirizzo del modulo di una rotta.
     *
     * @throws RuntimeException se il nome non è dichiarato
     */
    public static function routeScript(string $name): string
    {
        if (!isset(self::ROUTE_SCRIPTS[$name])) {
            throw new RuntimeException('Modulo di rotta non dichiarato: ' . $name . '.');
        }

        return self::url(self::ROUTE_SCRIPTS[$name]);
    }

    /**
     * L'elenco delle corrispondenze, letto una volta sola.
     *
     * @return array<string, string>
     */
    public static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $file = __DIR__ . '/' . self::MANIFEST;

        if (!is_file($file)) {
            return self::$manifest = [];
        }

        $loaded = require $file;

        return self::$manifest = is_array($loaded) ? $loaded : [];
    }

    /**
     * Riscrive i riferimenti ai file rinominati, in una passata: vince la chiave più lunga.
     *
     * @param array<string, string> $map dal nome vero a quello servito
     */
    public static function rewrite(string $contents, array $map): string
    {
        return $map === [] ? $contents : strtr($contents, $map);
    }

    /**
     * Il nome logico di un riferimento, risolto come fa il browser; null fuori dall'origine o sopra la radice.
     *
     * @param string $document il nome logico del documento che contiene il riferimento
     */
    public static function resolve(string $document, string $reference): ?string
    {
        $reference = (string) preg_replace('/[?#].*$/', '', $reference);

        if ($reference === '' || str_starts_with($reference, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $reference) === 1) {
            return null;
        }

        $base = str_starts_with($reference, '/') ? '' : self::directory($document);
        $resolved = [];

        foreach (explode('/', $base . $reference) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($resolved === []) {
                    return null;
                }

                array_pop($resolved);

                continue;
            }

            $resolved[] = $segment;
        }

        return '/' . implode('/', $resolved);
    }

    /**
     * I riferimenti a file scritti in un documento.
     *
     * @return array<string, string> dalla grafia al nome logico
     */
    public static function references(string $document, string $contents): array
    {
        preg_match_all('#url\(\s*(?:"([^"\s]*)"|\'([^\'\s]*)\'|([^"\')\s]+))\s*\)|"([^"\s]+)"|\'([^\'\s]+)\'#', $contents, $found, PREG_SET_ORDER);
        $references = [];

        foreach ($found as $match) {
            $spelling = (string) preg_replace('/[?#].*$/', '', $match[1] . ($match[2] ?? '') . ($match[3] ?? '') . ($match[4] ?? '') . ($match[5] ?? ''));

            if ($spelling === '' || isset($references[$spelling])) {
                continue;
            }

            if (!str_contains($spelling, '/') && preg_match('/\.[A-Za-z][A-Za-z0-9]*$/', $spelling) !== 1) {
                continue;
            }

            if (preg_match('#^[A-Za-z0-9._~:/@!$&()*+,;=%-]+$#', $spelling) !== 1) {
                continue;
            }

            $logical = self::resolve($document, $spelling);

            if ($logical !== null) {
                $references[$spelling] = $logical;
            }
        }

        return $references;
    }

    /** La cartella di un nome logico, con la barra finale. */
    private static function directory(string $document): string
    {
        $slash = strrpos($document, '/');

        return $slash === false ? '/' : substr($document, 0, $slash + 1);
    }

    /** Dimentica l'elenco letto; serve alle prove. */
    public static function forget(): void
    {
        self::$manifest = null;
    }

    /** La sigla del contenuto di un file, che entra nel suo nome: se il contenuto cambia, cambia il nome. */
    public static function fingerprint(string $contents): string
    {
        return substr(hash('sha256', $contents), 0, self::HASH_LENGTH);
    }

    /** Il nome con l'impronta, prima dell'ultima estensione. */
    public static function fingerprintedName(string $path, string $hash): string
    {
        $dot = strrpos($path, '.');
        $slash = strrpos($path, '/');

        if ($dot === false || ($slash !== false && $dot < $slash)) {
            return $path . '.' . $hash;
        }

        return substr($path, 0, $dot) . '.' . $hash . substr($path, $dot);
    }

    /** Se il nome porta già un'impronta; deve dare la stessa risposta dei server web. */
    public static function isFingerprinted(string $path): bool
    {
        return preg_match('/\.[0-9a-f]{' . self::HASH_LENGTH . '}\.[A-Za-z0-9]+$/', $path) === 1;
    }
}
