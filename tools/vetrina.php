<?php
declare(strict_types=1);

/**
 * La vetrina: il documento servito dalla radice, composto da modello, catalogo dei testi e fonti dei numeri, e la
 * politica che lo governa.
 *
 * Uso, dalla radice del repository:
 *   php tools/vetrina.php             verifica il documento servito, nei sei versi
 *   php tools/vetrina.php --genera    compone il documento e la mappa del sito
 *   php tools/vetrina.php --numeri    esegue le fonti e stampa ogni numero con il suo comando
 *   php tools/vetrina.php --peso      stampa il peso del percorso iniziale del documento servito
 *   php tools/vetrina.php --impronte  stampa le impronte degli script in linea
 *   php tools/vetrina.php --prodotto  stampa le costanti del prodotto che la sezione dei numeri mostra
 *
 * Controlla che script e stili in linea siano ammessi per impronta, che ogni numero sia quello che la sua fonte dice
 * oggi, che il documento sia esattamente quello che le sorgenti producono, che i dati strutturati compaiano nel testo
 * visibile, e che forma canonica, mappa del sito e regole per i robot siano coerenti. Il peso, che sta dentro la
 * pagina che pesa, si risolve ricomponendo finché non cambia.
 *
 * Uscita: 0 tutto vero, 1 qualcosa non lo è, 2 manca un file, una fonte non risponde o il dominio non è uno solo.
 */

require_once dirname(__DIR__) . '/app-target/src/Core/ClassMap.php';

use Wf\Core\Language;
use Wf\View\Formatter;

/** La pagina pubblica: come si compone dalle sue sorgenti, e i controlli che la tengono vera. */
final class Showcase
{
    /** Il documento servito dalla radice, dove lo script in linea vive. */
    public const DOCUMENTO = 'landing/public/index.html';

    /** Il modello da cui il documento nasce: sorgente, non derivato. */
    public const MODELLO = 'landing/templates/index.html';

    /** Il foglio critico del documento: deve restare un sottoinsieme dei fogli completi. */
    public const CRITICO = 'landing/templates/critico.css';

    /** La pagina 404 e il suo modello, dallo stesso catalogo delle altre. */
    public const ERRORE_SERVITO = 'landing/public/404.html';
    public const MODELLO_ERRORE = 'landing/templates/404.html';

    /** Il foglio critico delle pagine di testo, cioè la 404 e le pagine legali, alle stesse condizioni. */
    public const CRITICO_LEGALE = 'landing/templates/critico-legale.css';

    /** Un foglio critico come entra nel documento: i riferimenti relativi diventano indirizzi dalla radice. */
    public static function inlineCritical(string $css): string
    {
        return trim((string) preg_replace('#url\((["\']?)\.\./#', 'url($1/assets/', $css));
    }

    /** La galleria dei componenti e il suo modello: usa lo stesso foglio del documento servito. */
    public const GALLERIA_SERVITA = 'landing/public/componenti.html';
    public const MODELLO_GALLERIA = 'landing/templates/componenti.html';

    /** Il catalogo dei testi della vetrina, e le fonti dei suoi numeri. */
    public const CATALOGO = 'landing/text/it.php';
    public const FONTI = 'landing/text/sources.php';

    /** Il marchio che il documento porta in linea, letto dalla sorgente unica. */
    public const LOGO = 'brand/logo/logo-full.svg';

    /** La riga in linea che applica il tema forzato prima del primo dipinto, uguale in ogni pagina della vetrina. */
    public const TEMA = 'landing/templates/tema.js';

    /** La radice servita, da cui si risolvono i percorsi assoluti del documento. */
    public const RADICE_SERVITA = 'landing/public';

    /** La politica che il web server dichiara per la vetrina. */
    public const POLITICA = 'app-target/deploy/nginx/landing.conf';

    /** La configurazione del sito, dove il nome del dominio è dichiarato. */
    public const SITO = 'app-target/deploy/nginx/site.conf';

    /** Le protezioni dell'applicazione, dove sta la direttiva per i motori. */
    public const PROTEZIONI = 'app-target/deploy/nginx/protections.conf';

    /** Le regole per i robot e la mappa del sito, serviti dalla radice. */
    public const REGOLE_ROBOT = 'landing/public/robots.txt';
    public const MAPPA = 'landing/public/sitemap.xml';

    /** La pagina di errore: non è un indirizzo pubblico e non entra nella mappa. */
    public const ERRORE = '404.html';

    /** I documenti serviti che non sono indirizzi pubblici: niente mappa e niente indirizzo canonico. */
    public const FUORI_DALLE_PUBBLICHE = ['404.html', 'componenti.html'];

    /** Il nome del prodotto, letto dal catalogo del prodotto e non riscritto. */
    public const CHIAVE_NOME = 'app.name';

    /** La chiave della frase che dice, nel testo, il prezzo zero dichiarato dai dati strutturati. */
    public const CHIAVE_GRATUITO = 'free.title';

    /** Le chiavi dei dati strutturati che non portano un fatto da mostrare. */
    public const CHIAVI_SENZA_FATTI = [
        '@context', '@type', '@id', 'url', 'inLanguage', 'applicationCategory',
        'operatingSystem', 'priceCurrency', 'price', 'image', 'logo', 'sameAs',
    ];

    /** L'intestazione che porta la politica, con le direttive di script e stili in linea. */
    public const INTESTAZIONE = 'Content-Security-Policy';
    public const DIRETTIVA = 'script-src';
    public const DIRETTIVA_STILI = 'style-src';

    /** Gli attributi con cui un numero composto si riconosce nel documento e ne porta il valore grezzo. */
    public const ATTRIBUTO_NUMERO = 'data-lp-figure';
    public const ATTRIBUTO_VALORE = 'data-lp-value';

    /** Il nome del buco che porta il peso del documento stesso. */
    public const BUCO_PESO = 'weight';

    /** Quanti giri di composizione si concedono al peso per convergere. */
    public const GIRI_PESO = 4;

    /** Quanti byte fa un kilobyte. */
    public const KILOBYTE = 1024;

    /** Il tetto del testo intero di un documento servito, in kilobyte, prima della compressione. */
    public const TETTO_DOCUMENTO = 85;

    /** Il formato che un browser di oggi sceglie fra quelli offerti, il solo che entra nel peso. */
    public const FORMATO_PREFERITO = 'image/webp';

    /**
     * Gli script in linea di un documento, nel loro testo esatto. Funzione pura.
     *
     * @return list<string>
     */
    public static function inlineScripts(string $documento): array
    {
        preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>(.*?)<\/script>/si', $documento, $trovati, PREG_SET_ORDER);

        $scripts = [];

        foreach ($trovati as [, $attributi, $contenuto]) {
            if (!self::isExecutable($attributi)) {
                continue;
            }

            $scripts[] = $contenuto;
        }

        return $scripts;
    }

    /** Se un elemento di script porta codice eseguibile, dal tipo dichiarato; gli altri sono dati. Funzione pura. */
    public static function isExecutable(string $attributi): bool
    {
        $tipo = strtolower(trim((string) self::attribute($attributi, 'type')));

        return in_array($tipo, ['', 'module', 'text/javascript', 'application/javascript'], true);
    }

    /** Il marchio come decorazione, senza titolo e nascosto alle tecnologie assistive, dove il nome c'è già. Funzione pura. */
    public static function decorativeLogo(string $svg): string
    {
        $senzaTitolo = (string) preg_replace('~<title\b[^>]*>.*?</title>\s*~s', '', $svg);

        return (string) preg_replace_callback(
            '~<svg\b([^>]*)>~',
            static function (array $radice): string {
                $attributi = (string) preg_replace('~\s+(role|aria-labelledby|aria-label)="[^"]*"~', '', $radice[1]);

                return '<svg' . $attributi . ' aria-hidden="true" focusable="false">';
            },
            $senzaTitolo,
            1,
        );
    }

    /** L'impronta con cui la politica ammette un testo, calcolata sul testo esatto. Funzione pura. */
    public static function fingerprint(string $script): string
    {
        return 'sha256-' . base64_encode(hash('sha256', $script, true));
    }

    /**
     * Gli stili in linea di un documento, nel loro testo esatto. Funzione pura.
     *
     * @return list<string>
     */
    public static function inlineStyles(string $documento): array
    {
        preg_match_all('/<style\b[^>]*>(.*?)<\/style>/si', $documento, $trovati);

        return $trovati[1];
    }

    /**
     * Le dichiarazioni di un foglio per contesto, con gli spazi normalizzati. Funzione pura.
     *
     * @return array<string, list<string>>
     */
    public static function declarations(string $foglio): array
    {
        $compatta = static fn (string $testo): string => (string) preg_replace(
            ['/\s+/', '/ ?([,:!]) ?/'],
            [' ', '$1'],
            trim($testo),
        );
        $senzaCommenti = (string) preg_replace('~/\*.*?\*/~s', '', $foglio);
        $contesti = [];
        $catena = [];
        $tratto = '';

        foreach (preg_split('/([{};])/', $senzaCommenti, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $pezzo) {
            if ($pezzo === '{') {
                $catena[] = $compatta($tratto);
                $tratto = '';

                continue;
            }

            if ($pezzo !== ';' && $pezzo !== '}') {
                $tratto .= $pezzo;

                continue;
            }

            $dichiarazione = $compatta($tratto);
            $tratto = '';

            if ($catena !== [] && $dichiarazione !== '' && !str_starts_with($dichiarazione, '@')) {
                $contesti[implode(' / ', $catena)][] = $dichiarazione;
            }

            if ($pezzo === '}') {
                array_pop($catena);
            }
        }

        return $contesti;
    }

    /**
     * La riga della politica con le impronte date al posto di quelle scritte; il resto resta com'è.
     *
     * @param array<string, list<string>> $impronte la direttiva verso le impronte che deve ammettere
     */
    public static function policyWith(string $politica, array $impronte): string
    {
        return (string) preg_replace_callback(
            '/(add_header\s+' . self::INTESTAZIONE . '\s+")([^"]*)(")/',
            static function (array $riga) use ($impronte): string {
                $valore = $riga[2];

                foreach ($impronte as $direttiva => $fonti) {
                    $valore = (string) preg_replace_callback(
                        '/(' . preg_quote($direttiva, '/') . ')((?:\s+[^;]+?)?)(\s*;)/',
                        static function (array $trovato) use ($fonti): string {
                            $pezzi = array_values(array_filter(
                                preg_split('/\s+/', trim($trovato[2])) ?: [],
                                static fn (string $pezzo): bool => $pezzo !== '' && !str_starts_with(trim($pezzo, "'"), 'sha256-'),
                            ));

                            foreach ($fonti as $fonte) {
                                $pezzi[] = "'" . $fonte . "'";
                            }

                            return $trovato[1] . ' ' . implode(' ', $pezzi) . $trovato[3];
                        },
                        $valore,
                        1,
                    );
                }

                return $riga[1] . $valore . $riga[3];
            },
            $politica,
        );
    }

    /**
     * Le impronte che la politica deve ammettere per una serie di documenti: gli script e gli stili in linea di ciascuno.
     *
     * @param list<string> $documenti
     * @return array<string, list<string>>
     */
    public static function inlineFingerprints(array $documenti): array
    {
        $script = [];
        $stili = [];

        foreach ($documenti as $documento) {
            foreach (self::inlineScripts($documento) as $testo) {
                $script[] = self::fingerprint($testo);
            }

            foreach (self::inlineStyles($documento) as $testo) {
                $stili[] = self::fingerprint($testo);
            }
        }

        return [
            self::DIRETTIVA => array_values(array_unique($script)),
            self::DIRETTIVA_STILI => array_values(array_unique($stili)),
        ];
    }

    /**
     * Le sorgenti che una direttiva ammette, per difetto quella degli script; vuota se la direttiva manca. Funzione pura.
     *
     * @return list<string>
     */
    public static function allowed(string $politica, string $direttiva = self::DIRETTIVA): array
    {
        if (preg_match('/add_header\s+' . self::INTESTAZIONE . '\s+"([^"]*)"/', $politica, $dichiarata) !== 1) {
            return [];
        }

        if (preg_match('/' . $direttiva . '\s+([^;]*)/', $dichiarata[1], $trovato) !== 1) {
            return [];
        }

        $pezzi = preg_split('/\s+/', trim($trovato[1])) ?: [];

        return array_values(array_filter(array_map(
            static fn (string $pezzo): string => trim($pezzo, "'"),
            $pezzi,
        ), static fn (string $pezzo): bool => $pezzo !== ''));
    }

    /** Un numero con le migliaia raggruppate come nel prodotto. Funzione pura. */
    public static function format(int $valore): string
    {
        return Formatter::number($valore);
    }

    /** Il numero stampato da un comando di fonte, letto con il suo motivo; null, mai zero, se manca. Funzione pura. */
    public static function numberFrom(string $uscita, string $motivo): ?int
    {
        if (preg_match($motivo, $uscita, $trovato) !== 1 || !isset($trovato[1])) {
            return null;
        }

        return (int) $trovato[1];
    }

    /** I byte arrotondati al kilobyte più vicino. Funzione pura. */
    public static function kilobytes(int $byte): int
    {
        return intdiv($byte + intdiv(self::KILOBYTE, 2), self::KILOBYTE);
    }

    /**
     * Le risorse del percorso iniziale, in gruppi di alternative: uno per risorsa, tanti per un'immagine negoziata.
     * Restano fuori quello che uno script carica da sé e il formato di ripiego. Funzione pura.
     *
     * @return list<list<string>>
     */
    public static function initialPath(string $documento): array
    {
        $gruppi = [];

        preg_match_all('/<picture\b[^>]*>(.*?)<\/picture>/is', $documento, $negoziate, PREG_SET_ORDER);

        foreach ($negoziate as [$intero, $dentro]) {
            $documento = str_replace($intero, '', $documento);

            if (preg_match('/<img\b([^>]*)>/i', $dentro, $ripiego) !== 1
                || strtolower((string) self::attribute($ripiego[1], 'fetchpriority')) !== 'high') {
                continue;
            }

            $alternative = [];

            preg_match_all('/<source\b([^>]*)>/i', $dentro, $sorgenti, PREG_SET_ORDER);

            foreach ($sorgenti as [, $attributi]) {
                $tipo = strtolower((string) self::attribute($attributi, 'type'));

                foreach (self::candidates((string) self::attribute($attributi, 'srcset')) as $candidato) {
                    if (str_starts_with($candidato['path'], '/') && $tipo === self::FORMATO_PREFERITO) {
                        $alternative[] = $candidato['path'];
                    }
                }
            }

            if ($alternative !== []) {
                $gruppi[] = $alternative;
            }
        }

        $percorsi = [];

        preg_match_all('/<(link|script|img)\b([^>]*)>/i', $documento, $elementi, PREG_SET_ORDER);

        foreach ($elementi as [, $elemento, $attributi]) {
            $elemento = strtolower($elemento);
            $indirizzo = self::attribute($attributi, $elemento === 'link' ? 'href' : 'src');

            if ($indirizzo === null || !str_starts_with($indirizzo, '/') || str_starts_with($indirizzo, '//')) {
                continue;
            }

            $relazione = strtolower((string) self::attribute($attributi, 'rel'));

            $supporto = strtolower((string) self::attribute($attributi, 'media'));
            $entra = match ($elemento) {
                'link' => in_array($relazione, ['stylesheet', 'preload', 'modulepreload'], true)
                    && !in_array($supporto, ['print', 'speech'], true),
                'script' => true,
                'img' => strtolower((string) self::attribute($attributi, 'fetchpriority')) === 'high',
            };

            if ($entra && !in_array($indirizzo, $percorsi, true)) {
                $percorsi[] = $indirizzo;
                $gruppi[] = [$indirizzo];
            }
        }

        return $gruppi;
    }

    /** Il valore di un attributo nel testo degli attributi di un tag, o null. Funzione pura. */
    public static function attribute(string $attributi, string $nome): ?string
    {
        if (preg_match('/\b' . preg_quote($nome, '/') . '\s*=\s*"([^"]*)"/i', $attributi, $trovato) === 1) {
            return $trovato[1];
        }

        return null;
    }

    /**
     * Un testo del catalogo reso per il documento: testo codificato e buchi sostituiti; un buco senza valore fa fallire.
     * Un numero esce dentro un elemento che lo nomina, fuori dagli attributi; una costante esce come testo. Funzione pura.
     *
     * @param array<string, int> $numeri
     * @param array<string, string> $costanti
     *
     * @return array{0: ?string, 1: ?string} il testo reso e il motivo del rifiuto
     */
    public static function render(string $testo, array $numeri, bool $inAttributo, array $costanti = []): array
    {
        $pezzi = preg_split('/(\{[a-zA-Z]+\})/', $testo, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $reso = '';

        foreach ($pezzi as $pezzo) {
            if (preg_match('/^\{([a-zA-Z]+)\}$/', $pezzo, $buco) !== 1) {
                $reso .= htmlspecialchars($pezzo, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                continue;
            }

            $nome = $buco[1];

            if (array_key_exists($nome, $costanti)) {
                $reso .= htmlspecialchars($costanti[$nome], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                continue;
            }

            if (!array_key_exists($nome, $numeri)) {
                return [null, sprintf('il buco {%s} non ha nessun numero', $nome)];
            }

            $scritto = self::format($numeri[$nome]);
            $reso .= $inAttributo
                ? $scritto
                : sprintf('<span %s="%s" %s="%d">%s</span>', self::ATTRIBUTO_NUMERO, $nome, self::ATTRIBUTO_VALORE, $numeri[$nome], $scritto);
        }

        return [$reso, null];
    }

    /** Il titolo diviso nelle sue parole già nel documento, perché la divisione non sposti la pagina. Funzione pura. */
    public static function words(string $documento): string
    {
        $diviso = preg_replace_callback(
            '/(<h2\b[^>]*\sdata-v-domanda\b[^>]*)>(.*?)<\/h2>/s',
            static function (array $trovato): string {
                [, $apertura, $interno] = $trovato;
                $parole = '';
                $frase = [];

                preg_match_all('/<span class="k-grad">(.*?)<\/span>|([^<]+)/s', $interno, $parti, PREG_SET_ORDER);

                foreach ($parti as $parte) {
                    $accento = isset($parte[1]) && $parte[1] !== '';
                    $testo = $accento ? $parte[1] : ($parte[2] ?? '');

                    foreach (preg_split('/\s+/', trim($testo)) ?: [] as $parola) {
                        if ($parola === '') {
                            continue;
                        }

                        $frase[] = html_entity_decode($parola, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $parole .= ($parole === '' ? '' : ' ') . '<span class="' . ($accento ? 'v-parola k-grad' : 'v-parola') . '">'
                            . $parola . '</span>';
                    }
                }

                $nome = htmlspecialchars(implode(' ', $frase), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return $apertura . ' aria-label="' . $nome . '"><span aria-hidden="true">' . $parole . '</span></h2>';
            },
            $documento,
        );

        return $diviso ?? $documento;
    }

    /**
     * Il documento composto dal modello; un segnaposto senza valore fa fallire. Funzione pura.
     *
     * @param array<string, string> $catalogo
     * @param array<string, int> $numeri
     * @param array<string, array{command: string, pattern: string}> $fonti
     * @param array<string, string> $fissi
     * @param array<string, string> $costanti
     *
     * @return array{0: ?string, 1: ?string} il documento e il motivo del rifiuto
     */
    public static function compose(string $modello, array $catalogo, array $numeri, array $fonti, array $fissi, array $costanti = []): array
    {
        $rifiuto = null;

        $documento = preg_replace_callback(
            '/\{\{(t|source):([a-zA-Z0-9_.]+)\}\}/',
            static function (array $trovato) use ($modello, $catalogo, $numeri, $fonti, $costanti, &$rifiuto): string {
                [[$intero, $posizione], [$tipo], [$nome]] = $trovato;

                if ($tipo === 'source') {
                    if (!isset($fonti[$nome]['command'])) {
                        $rifiuto ??= sprintf('il modello cita la fonte %s, che nessuno dichiara', $nome);

                        return $intero;
                    }

                    return htmlspecialchars($fonti[$nome]['command'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }

                if (!array_key_exists($nome, $catalogo)) {
                    $rifiuto ??= sprintf('il modello chiede il testo %s, che il catalogo non ha', $nome);

                    return $intero;
                }

                $prima = substr($modello, 0, (int) $posizione);
                $inAttributo = strrpos($prima, '<') !== false && strrpos($prima, '<') > (int) strrpos($prima, '>');

                [$reso, $motivo] = self::render($catalogo[$nome], $numeri, $inAttributo, $costanti);

                if ($reso === null) {
                    $rifiuto ??= sprintf('%s: %s', $nome, $motivo);

                    return $intero;
                }

                return $reso;
            },
            $modello,
            -1,
            $sostituzioni,
            PREG_OFFSET_CAPTURE,
        );

        if ($rifiuto !== null || $documento === null) {
            return [null, $rifiuto ?? 'il modello non si legge'];
        }

        foreach ($fissi as $nome => $valore) {
            $documento = str_replace('{{' . $nome . '}}', $valore, $documento);
        }

        if (preg_match('/\{\{([a-zA-Z0-9_:.]+)\}\}/', $documento, $rimasto) === 1) {
            return [null, sprintf('il modello nomina %s, che nessuno riempie', $rimasto[1])];
        }

        return [self::words($documento), null];
    }

    /**
     * Ogni immagine dichiarata con la sua misura, a zero se manca. Funzione pura.
     *
     * @return list<array{path: string, width: int, height: int}>
     */
    public static function images(string $documento): array
    {
        $dichiarate = [];

        preg_match_all('/<(img|source)\b([^>]*)>/i', $documento, $elementi, PREG_SET_ORDER);

        foreach ($elementi as [, $elemento, $attributi]) {
            $larghezza = (int) self::attribute($attributi, 'width');
            $altezza = (int) self::attribute($attributi, 'height');
            $candidati = strtolower($elemento) === 'img'
                ? [['path' => (string) self::attribute($attributi, 'src'), 'width' => null]]
                : self::candidates((string) self::attribute($attributi, 'srcset'));

            foreach ($candidati as $candidato) {
                if (!str_starts_with($candidato['path'], '/')) {
                    continue;
                }

                $dichiarate[] = $candidato['width'] === null || $larghezza === 0
                    ? ['path' => $candidato['path'], 'width' => $larghezza, 'height' => $altezza]
                    : ['path' => $candidato['path'], 'width' => $candidato['width'], 'height' => intdiv($candidato['width'] * $altezza, $larghezza)];
            }
        }

        return $dichiarate;
    }

    /**
     * Le versioni offerte da un elenco di sorgenti, con la larghezza dichiarata. Funzione pura.
     *
     * @return list<array{path: string, width: ?int}>
     */
    public static function candidates(string $elenco): array
    {
        $versioni = [];

        foreach (preg_split('/,\s+/', trim($elenco)) ?: [] as $voce) {
            $parti = preg_split('/\s+/', trim($voce)) ?: [];

            if (($parti[0] ?? '') === '') {
                continue;
            }

            $versioni[] = [
                'path' => $parti[0],
                'width' => preg_match('/^([0-9]+)w$/', $parti[1] ?? '', $descrittore) === 1 ? (int) $descrittore[1] : null,
            ];
        }

        return $versioni;
    }

    /**
     * I numeri del documento servito, per nome; lo stesso nome deve portare lo stesso valore. Funzione pura.
     *
     * @return array{0: array<string, array{shown: string, raw: int}>, 1: list<string>} i numeri e i problemi
     */
    public static function figures(string $documento): array
    {
        $numeri = [];
        $problemi = [];

        preg_match_all(
            '/<span\s+' . self::ATTRIBUTO_NUMERO . '="([a-zA-Z]+)"\s+' . self::ATTRIBUTO_VALORE . '="(-?[0-9]+)">([^<]*)<\/span>/',
            $documento,
            $trovati,
            PREG_SET_ORDER,
        );

        foreach ($trovati as [, $nome, $grezzo, $mostrato]) {
            $valore = ['shown' => html_entity_decode($mostrato, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'raw' => (int) $grezzo];

            if (isset($numeri[$nome]) && $numeri[$nome] !== $valore) {
                $problemi[] = sprintf('il documento mostra %s con due valori diversi, %s e %s', $nome, $numeri[$nome]['shown'], $valore['shown']);
            }

            $numeri[$nome] = $valore;
        }

        return [$numeri, $problemi];
    }

    /** Il dominio canonico dalla configurazione del sito, senza il prefisso www; null se non è uno solo. Funzione pura. */
    public static function canonicalOrigin(string $sito): ?string
    {
        preg_match_all('/^\s*server_name\s+([^;]+);/m', $sito, $righe);

        $nomi = [];

        foreach ($righe[1] as $riga) {
            foreach (preg_split('/\s+/', trim($riga)) ?: [] as $nome) {
                if ($nome !== '' && !str_starts_with($nome, 'www.')) {
                    $nomi[$nome] = true;
                }
            }
        }

        return count($nomi) === 1 ? 'https://' . array_key_first($nomi) : null;
    }

    /** Il dominio canonico del progetto: lo dice la configurazione del sito, oppure il documento servito dove quella non c'è. */
    public static function originOf(string $radice): ?string
    {
        if (is_file($radice . '/' . self::SITO)) {
            return self::canonicalOrigin((string) file_get_contents($radice . '/' . self::SITO));
        }

        $documento = is_file($radice . '/' . self::DOCUMENTO) ? (string) file_get_contents($radice . '/' . self::DOCUMENTO) : '';

        return preg_match('~<link rel="canonical" href="(https://[^/"]+)/~', $documento, $trovato) === 1 ? $trovato[1] : null;
    }

    /**
     * I documenti pubblicati dalla radice servita, con la pagina iniziale davanti, letti dal disco.
     *
     * @return list<string>
     */
    public static function publicPages(string $radiceServita): array
    {
        $pagine = [];

        foreach ((array) glob($radiceServita . '/*.html') as $file) {
            $nome = basename((string) $file);

            if (!in_array($nome, self::FUORI_DALLE_PUBBLICHE, true)) {
                $pagine[] = $nome;
            }
        }

        usort($pagine, static fn (string $primo, string $secondo): int
            => [$primo !== 'index.html', $primo] <=> [$secondo !== 'index.html', $secondo]);

        return $pagine;
    }

    /** L'indirizzo canonico di un documento: senza estensione e senza barra finale. Funzione pura. */
    public static function publicAddress(string $pagina): string
    {
        return $pagina === 'index.html' ? '/' : '/' . substr($pagina, 0, -strlen('.html'));
    }

    /**
     * I dati strutturati costruiti dal catalogo dei testi, dove nascono anche le frasi della pagina. Funzione pura.
     *
     * @param array<string, string> $catalogo
     *
     * @return array<string, mixed>
     */
    public static function structuredData(array $catalogo, string $origine, string $nome, string $lingua): array
    {
        $applicazione = $origine . '/#applicazione';
        $organizzazione = $origine . '/#organizzazione';
        $domande = [];

        foreach ($catalogo as $chiave => $testo) {
            if (preg_match('/^questions\.([a-z]+)\.summary$/', (string) $chiave, $trovato) !== 1) {
                continue;
            }

            $risposta = $catalogo['questions.' . $trovato[1] . '.text'] ?? null;

            if (!is_string($risposta)) {
                continue;
            }

            $domande[] = [
                '@type' => 'Question',
                'name' => $testo,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $risposta],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $organizzazione,
                    'name' => $nome,
                    'url' => $origine . '/',
                    'logo' => $origine . '/apple-touch-icon.png',
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $origine . '/#sito',
                    'name' => $nome,
                    'url' => $origine . '/',
                    'inLanguage' => $lingua,
                    'publisher' => ['@id' => $organizzazione],
                ],
                [
                    '@type' => 'SoftwareApplication',
                    '@id' => $applicazione,
                    'name' => $nome,
                    'url' => $origine . '/',
                    'description' => $catalogo['opening.lead'] ?? '',
                    'applicationCategory' => 'FinanceApplication',
                    'operatingSystem' => 'Web',
                    'inLanguage' => $lingua,
                    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
                    'publisher' => ['@id' => $organizzazione],
                ],
                [
                    '@type' => 'FAQPage',
                    '@id' => $origine . '/#domande',
                    'inLanguage' => $lingua,
                    'mainEntity' => $domande,
                ],
            ],
        ];
    }

    /** I tipi di dati strutturati pubblicati, in un elenco chiuso: niente recensioni, briciole o ricerca, che non esistono. */
    public const TIPI_PUBBLICATI = ['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage'];

    /**
     * Che cosa non torna nei dati strutturati: tipi dichiarati, proprietà richieste e rimandi interni. Funzione pura.
     *
     * @param array<string, mixed> $dati
     *
     * @return list<string>
     */
    public static function structuredDataProblems(array $dati): array
    {
        $problemi = [];
        $nodi = $dati['@graph'] ?? null;

        if (($dati['@context'] ?? '') !== 'https://schema.org') {
            $problemi[] = 'i dati strutturati non dichiarano il vocabolario di riferimento';
        }

        if (!is_array($nodi) || $nodi === []) {
            return [...$problemi, 'i dati strutturati non contengono nessun nodo'];
        }

        $identificativi = [];

        foreach ($nodi as $nodo) {
            if (is_array($nodo) && isset($nodo['@id']) && is_string($nodo['@id'])) {
                $identificativi[$nodo['@id']] = true;
            }
        }

        $richieste = [
            'Organization' => ['name', 'url'],
            'WebSite' => ['name', 'url'],
            'SoftwareApplication' => ['name', 'description', 'offers'],
            'FAQPage' => ['mainEntity'],
        ];

        foreach ($nodi as $nodo) {
            if (!is_array($nodo) || !isset($nodo['@type']) || !is_string($nodo['@type'])) {
                $problemi[] = 'un nodo dei dati strutturati non dichiara il proprio tipo';

                continue;
            }

            $tipo = $nodo['@type'];

            if (!in_array($tipo, self::TIPI_PUBBLICATI, true)) {
                $problemi[] = sprintf('i dati strutturati pubblicano %s, che non è fra i tipi dichiarati', $tipo);

                continue;
            }

            foreach ($richieste[$tipo] as $proprieta) {
                if (!isset($nodo[$proprieta]) || $nodo[$proprieta] === '' || $nodo[$proprieta] === []) {
                    $problemi[] = sprintf('%s non dichiara %s', $tipo, $proprieta);
                }
            }

            if ($tipo === 'SoftwareApplication'
                && (!isset($nodo['offers']['price'], $nodo['offers']['priceCurrency']))) {
                $problemi[] = 'l\'offerta non dichiara prezzo e valuta, e un prezzo senza valuta non è un prezzo';
            }

            foreach ($nodo['mainEntity'] ?? [] as $domanda) {
                if (($domanda['@type'] ?? '') !== 'Question'
                    || ($domanda['name'] ?? '') === ''
                    || ($domanda['acceptedAnswer']['text'] ?? '') === '') {
                    $problemi[] = 'una domanda frequente non porta il proprio testo e la propria risposta';
                }
            }

            $rimando = $nodo['publisher']['@id'] ?? null;

            if (is_string($rimando) && !isset($identificativi[$rimando])) {
                $problemi[] = sprintf('%s rimanda a %s, che nessun nodo dichiara', $tipo, $rimando);
            }
        }

        return $problemi;
    }

    /**
     * Le frasi dichiarate dai dati strutturati, che il testo visibile deve contenere. Funzione pura.
     *
     * @param array<string, mixed> $dati
     *
     * @return list<string>
     */
    public static function claims(array $dati): array
    {
        $frasi = [];

        foreach ($dati as $chiave => $valore) {
            if (is_string($chiave) && in_array($chiave, self::CHIAVI_SENZA_FATTI, true)) {
                continue;
            }

            if (is_array($valore)) {
                $frasi = [...$frasi, ...self::claims($valore)];

                continue;
            }

            if (is_string($valore) && $valore !== '') {
                $frasi[] = $valore;
            }
        }

        return array_values(array_unique($frasi));
    }

    /** Il testo visibile di un documento: senza blocchi nascosti, senza tag, con le entità sciolte. Funzione pura. */
    public static function visibleText(string $documento): string
    {
        $pulito = (string) preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#si', ' ', $documento);
        $pulito = (string) preg_replace('#<[^>]+>#s', ' ', $pulito);
        $pulito = html_entity_decode($pulito, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $pulito));
    }

    /**
     * I dati strutturati di un documento, sciolti; null se mancano o non si leggono. Funzione pura.
     *
     * @return array<string, mixed>|null
     */
    public static function structuredDataIn(string $documento): ?array
    {
        if (preg_match('#<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>#si', $documento, $trovato) !== 1) {
            return null;
        }

        $letti = json_decode(trim($trovato[1]), true);

        return is_array($letti) ? $letti : null;
    }

    /**
     * La mappa del sito, con la data dell'ultima modifica di ogni pagina pubblica. Funzione pura.
     *
     * @param array<string, string> $indirizzi la data di ultima modifica, per indirizzo
     */
    public static function sitemap(array $indirizzi, string $origine): string
    {
        $righe = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($indirizzi as $percorso => $data) {
            $righe[] = sprintf(
                '    <url><loc>%s</loc><lastmod>%s</lastmod></url>',
                htmlspecialchars($origine . $percorso, ENT_QUOTES | ENT_XML1, 'UTF-8'),
                $data,
            );
        }

        $righe[] = '</urlset>';

        return implode("\n", $righe) . "\n";
    }

    /**
     * Gli indirizzi che una mappa del sito dichiara, con la loro data.
     *
     * Funzione pura.
     *
     * @return array<string, string>
     */
    public static function sitemapEntries(string $mappa): array
    {
        preg_match_all('#<url>\s*<loc>([^<]*)</loc>\s*<lastmod>([^<]*)</lastmod>\s*</url>#s', $mappa, $trovati, PREG_SET_ORDER);

        $voci = [];

        foreach ($trovati as [, $indirizzo, $data]) {
            $voci[html_entity_decode($indirizzo, ENT_QUOTES | ENT_XML1, 'UTF-8')] = $data;
        }

        return $voci;
    }

    /**
     * Le direttive di un file per i robot, senza i commenti. Funzione pura.
     *
     * @return array<string, list<string>>
     */
    public static function robotRules(string $regole): array
    {
        $direttive = [];

        foreach (explode("\n", $regole) as $riga) {
            $riga = trim($riga);

            if ($riga === '' || str_starts_with($riga, '#') || !str_contains($riga, ':')) {
                continue;
            }

            [$nome, $valore] = explode(':', $riga, 2);
            $direttive[strtolower(trim($nome))][] = trim($valore);
        }

        return $direttive;
    }
}

// Da qui il disco e le fonti: chi include il file ottiene solo la classe.
if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$radice = dirname(__DIR__);
$modo = $argv[1] ?? '';

Wf\Core\ClassMap::register($radice . '/app-target/src');

if (!in_array($modo, ['', '--genera', '--numeri', '--peso', '--impronte', '--prodotto'], true)) {
    fwrite(STDERR, "Uso: php tools/vetrina.php [--genera|--numeri|--peso|--impronte|--prodotto]\n");

    exit(2);
}

// Le costanti del prodotto mostrate come numeri, lette da quelle che il quadro usa.
if ($modo === '--prodotto') {
    printf("Anni guardati da ogni proiezione: %d\n", Wf\Http\Dashboard::PROJECTION_YEARS);
    printf("Storie simulate per ogni stima: %d\n", Wf\Http\Dashboard::PROJECTION_PATHS);

    exit(0);
}

/** Legge un file oppure si ferma dicendo quale manca. */
$leggi = static function (string $percorso) use ($radice): string {
    $contenuto = is_file($radice . '/' . $percorso) ? file_get_contents($radice . '/' . $percorso) : false;

    if ($contenuto === false) {
        fwrite(STDERR, sprintf("Non si legge: %s\n", $percorso));

        exit(2);
    }

    return $contenuto;
};

/**
 * Il peso del percorso iniziale di un documento; una risorsa nominata e assente ferma tutto.
 *
 * @return array{0: int, 1: int} i byte e il numero di file
 */
$pesoDi = static function (string $documento) use ($radice): array {
    $byte = strlen($documento);
    $file = 1;

    foreach (Showcase::initialPath($documento) as $alternative) {
        $piuPesante = 0;

        foreach ($alternative as $percorso) {
            $sulDisco = $radice . '/' . Showcase::RADICE_SERVITA . $percorso;

            if (!is_file($sulDisco)) {
                fwrite(STDERR, sprintf("Il documento nomina %s, che la radice servita non ha.\n", $percorso));

                exit(2);
            }

            $piuPesante = max($piuPesante, (int) filesize($sulDisco));
        }

        $byte += $piuPesante;
        ++$file;
    }

    return [$byte, $file];
};

/**
 * Esegue un comando di fonte e restituisce l'uscita, con l'errore a parte.
 *
 * @return array{0: string, 1: string}
 */
$esegui = static function (string $comando) use ($radice): array {
    $uscita = tmpfile();
    $errori = tmpfile();

    if ($uscita === false || $errori === false) {
        fwrite(STDERR, "Non si aprono i file di appoggio per l'uscita del comando.\n");

        exit(2);
    }

    $descrittori = [0 => ['file', '/dev/null', 'r'], 1 => $uscita, 2 => $errori];
    $processo = proc_open($comando, $descrittori, $canali, $radice);

    if (!is_resource($processo)) {
        fwrite(STDERR, sprintf("Il comando non parte: %s\n", $comando));

        exit(2);
    }

    proc_close($processo);

    rewind($uscita);
    rewind($errori);
    $letta = (string) stream_get_contents($uscita);
    $lettiErrori = (string) stream_get_contents($errori);
    fclose($uscita);
    fclose($errori);

    return [$letta, $lettiErrori];
};

/**
 * I numeri delle fonti per nome; ogni comando gira una volta, il peso non gira.
 *
 * @param array<string, array{command: string, pattern: string}> $fonti
 *
 * @return array<string, int>
 */
$numeriDalleFonti = static function (array $fonti, int $peso) use ($esegui): array {
    $uscite = [];
    $numeri = [];

    foreach ($fonti as $nome => $fonte) {
        if ($nome === Showcase::BUCO_PESO) {
            $numeri[$nome] = $peso;

            continue;
        }

        $uscite[$fonte['command']] ??= $esegui($fonte['command']);
        [$uscita, $errori] = $uscite[$fonte['command']];
        $numero = Showcase::numberFrom($uscita, $fonte['pattern']);

        if ($numero === null) {
            fwrite(STDERR, sprintf(
                "La fonte di %s non ha risposto con il numero.\n  Comando: %s\n  Motivo: %s\n%s",
                $nome,
                $fonte['command'],
                $fonte['pattern'],
                $errori === '' ? '' : '  ' . str_replace("\n", "\n  ", trim($errori)) . "\n",
            ));

            exit(2);
        }

        $numeri[$nome] = $numero;
    }

    return $numeri;
};

$catalogo = require $radice . '/' . Showcase::CATALOGO;
$fonti = require $radice . '/' . Showcase::FONTI;

if (!is_array($catalogo) || $catalogo === [] || !is_array($fonti)) {
    fwrite(STDERR, sprintf("Il catalogo o le fonti non sono un elenco: %s, %s\n", Showcase::CATALOGO, Showcase::FONTI));

    exit(2);
}

$origine = Showcase::originOf($radice);

if ($origine === null) {
    fwrite(STDERR, sprintf("Né %s né %s dicono un nome di dominio solo da cui prendere l'indirizzo canonico.\n", Showcase::SITO, Showcase::DOCUMENTO));

    exit(2);
}

// Il nome del prodotto viene dal catalogo del prodotto.
/** @var array<string, string> $catalogoProdotto */
$catalogoProdotto = require $radice . '/app-target/src/View/text/' . Language::DEFAULT . '.php';
$nomeProdotto = (string) ($catalogoProdotto[Showcase::CHIAVE_NOME] ?? '');

$datiStrutturati = Showcase::structuredData($catalogo, $origine, $nomeProdotto, Language::DEFAULT);

$fissi = [
    'lingua' => Language::DEFAULT,
    'logo' => trim($leggi(Showcase::LOGO)),
    // Senza lo spazio finale: l'impronta si calcola sul testo esatto.
    'temaInLinea' => trim($leggi(Showcase::TEMA)),
    'logoDecorativo' => Showcase::decorativeLogo(trim($leggi(Showcase::LOGO))),
    'nome' => $nomeProdotto,
    'canonico' => $origine . Showcase::publicAddress(basename(Showcase::DOCUMENTO)),
    'origine' => $origine,
    'cssCritico' => Showcase::inlineCritical($leggi(Showcase::CRITICO)),
    // I dati strutturati in una riga sola, con parentesi angolari e e commerciale codificate.
    'datiStrutturati' => (string) json_encode(
        $datiStrutturati,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP,
    ),
];

// L'anno del diritto d'autore viene dal momento della composizione.
$costanti = ['year' => date('Y')];
$modello = $leggi(Showcase::MODELLO);

// Prima della prima composizione il documento non c'è e il peso parte da zero.
$servito = is_file($radice . '/' . Showcase::DOCUMENTO) ? (string) file_get_contents($radice . '/' . Showcase::DOCUMENTO) : null;

if ($modo === '--peso') {
    if ($servito === null) {
        fwrite(STDERR, sprintf("Non si legge: %s\n", Showcase::DOCUMENTO));

        exit(2);
    }

    [$byte, $file] = $pesoDi($servito);

    printf("Peso del percorso iniziale: %d KB (%s byte in %d file)\n", Showcase::kilobytes($byte), number_format($byte, 0, ',', ' '), $file);

    exit(0);
}

if ($modo === '--impronte') {
    if ($servito === null) {
        fwrite(STDERR, sprintf("Non si legge: %s\n", Showcase::DOCUMENTO));

        exit(2);
    }

    foreach (Showcase::inlineScripts($servito) as $script) {
        printf("%s\n", Showcase::fingerprint($script));
    }

    exit(0);
}

// Il peso parte da quello del documento servito, che è il punto fisso.
$pesoServito = $servito === null ? 0 : Showcase::kilobytes($pesoDi($servito)[0]);
$numeri = $numeriDalleFonti($fonti, $pesoServito);

if ($modo === '--numeri') {
    foreach ($numeri as $nome => $numero) {
        printf("%-10s %10s   %s\n", $nome, Showcase::format($numero), $fonti[$nome]['command']);
    }

    exit(0);
}

/**
 * Compone finché il peso non cambia più, entro i giri concessi.
 *
 * @param array<string, int> $numeri
 *
 * @return array{0: ?string, 1: array<string, int>, 2: ?string} il documento, i numeri usati e il motivo del rifiuto
 */
$componi = static function (array $numeri) use ($pesoDi, $modello, $catalogo, $fonti, $fissi, $costanti): array {
    for ($giro = 0; $giro < Showcase::GIRI_PESO; ++$giro) {
        [$documento, $rifiuto] = Showcase::compose($modello, $catalogo, $numeri, $fonti, $fissi, $costanti);

        if ($documento === null) {
            return [null, $numeri, $rifiuto];
        }

        $peso = Showcase::kilobytes($pesoDi($documento)[0]);

        if (!array_key_exists(Showcase::BUCO_PESO, $numeri) || $peso === $numeri[Showcase::BUCO_PESO]) {
            return [$documento, $numeri, null];
        }

        $numeri[Showcase::BUCO_PESO] = $peso;
    }

    return [null, $numeri, sprintf('il peso del documento non converge in %d giri', Showcase::GIRI_PESO)];
};

[$composto, $numeri, $rifiuto] = $componi($numeri);

if ($composto === null) {
    fwrite(STDERR, $rifiuto . "\n");

    exit(1);
}

// Da qui in poi la pagina si guarda insieme alla politica che il server dichiara per lei.
if (!is_dir($radice . '/' . dirname(Showcase::POLITICA))) {
    fwrite(STDERR, "Questa copia non porta la configurazione del server, e senza quella la pagina non si compone né si verifica.\n");

    exit(2);
}

$politica = $leggi(Showcase::POLITICA);

/** La data dell'ultima revisione che ha cambiato la pagina; oggi se è modificata e non ancora registrata. */
$dataDi = static function (string $percorso) use ($radice): string {
    $modificato = [];
    $registrata = [];
    exec(sprintf('cd %s && git status --porcelain -- %s 2>/dev/null', escapeshellarg($radice), escapeshellarg($percorso)), $modificato);

    if (array_filter($modificato, static fn (string $riga): bool => trim($riga) !== '') !== []) {
        return date('Y-m-d');
    }

    exec(sprintf('cd %s && git log -1 --format=%%cs -- %s 2>/dev/null', escapeshellarg($radice), escapeshellarg($percorso)), $registrata);
    $data = trim((string) ($registrata[0] ?? ''));

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1 ? $data : date('Y-m-d', (int) filemtime($radice . '/' . $percorso));
};

/**
 * La mappa del sito come le pagine servite la scrivono adesso.
 *
 * @return array{0: string, 1: array<string, string>}
 */
$mappaDelSito = static function () use ($radice, $origine, $dataDi): array {
    $voci = [];

    foreach (Showcase::publicPages($radice . '/' . Showcase::RADICE_SERVITA) as $pagina) {
        $voci[Showcase::publicAddress($pagina)] = $dataDi(Showcase::RADICE_SERVITA . '/' . $pagina);
    }

    return [Showcase::sitemap($voci, $origine), $voci];
};

// La pagina di errore: stesso catalogo, nessun numero, nessun indirizzo canonico, il foglio critico delle pagine di testo.
[$errore, $rifiutoErrore] = Showcase::compose(
    $leggi(Showcase::MODELLO_ERRORE),
    $catalogo,
    [],
    $fonti,
    [...$fissi, 'cssCritico' => Showcase::inlineCritical($leggi(Showcase::CRITICO_LEGALE))],
    $costanti,
);

if ($errore === null) {
    fwrite(STDERR, sprintf("%s: %s\n", Showcase::MODELLO_ERRORE, (string) $rifiutoErrore));

    exit(1);
}

$erroreServito = is_file($radice . '/' . Showcase::ERRORE_SERVITO)
    ? (string) file_get_contents($radice . '/' . Showcase::ERRORE_SERVITO)
    : null;

// La galleria porta un numero dalla stessa fonte del documento.
[$galleria, $rifiutoGalleria] = Showcase::compose(
    $leggi(Showcase::MODELLO_GALLERIA),
    $catalogo,
    $numeri,
    $fonti,
    $fissi,
    $costanti,
);

if ($galleria === null) {
    fwrite(STDERR, sprintf("%s: %s\n", Showcase::MODELLO_GALLERIA, (string) $rifiutoGalleria));

    exit(1);
}

$galleriaServita = is_file($radice . '/' . Showcase::GALLERIA_SERVITA)
    ? (string) file_get_contents($radice . '/' . Showcase::GALLERIA_SERVITA)
    : null;

if ($modo === '--genera') {
    if ($servito !== $composto) {
        file_put_contents($radice . '/' . Showcase::DOCUMENTO, $composto);
    }

    if ($erroreServito !== $errore) {
        file_put_contents($radice . '/' . Showcase::ERRORE_SERVITO, $errore);
    }

    if ($galleriaServita !== $galleria) {
        file_put_contents($radice . '/' . Showcase::GALLERIA_SERVITA, $galleria);
    }

    // La mappa si scrive dopo il documento, perché la sua data viene dallo stato del file.
    [$mappa] = $mappaDelSito();
    $mappaServita = is_file($radice . '/' . Showcase::MAPPA) ? (string) file_get_contents($radice . '/' . Showcase::MAPPA) : null;

    if ($mappaServita !== $mappa) {
        file_put_contents($radice . '/' . Showcase::MAPPA, $mappa);
    }

    // Le impronte degli script e degli stili in linea al posto di quelle scritte nella politica.
    $stili = [];

    foreach (glob($radice . '/' . Showcase::RADICE_SERVITA . '/*.html') ?: [] as $file) {
        foreach (Showcase::inlineStyles((string) file_get_contents($file)) as $stile) {
            $stili[] = Showcase::fingerprint($stile);
        }
    }

    $impronte = [
        Showcase::DIRETTIVA => array_values(array_unique(array_map([Showcase::class, 'fingerprint'], Showcase::inlineScripts($composto)))),
        Showcase::DIRETTIVA_STILI => array_values(array_unique($stili)),
    ];
    $politicaNuova = Showcase::policyWith($politica, $impronte);

    if ($politicaNuova !== $politica) {
        file_put_contents($radice . '/' . Showcase::POLITICA, $politicaNuova);
    }

    printf(
        "Documento composto: %d numeri dalle loro fonti, %s. Pagina di errore %s, galleria %s. Mappa del sito: %d indirizzi, %s.\n",
        count($numeri),
        $servito === $composto ? 'già uguale' : 'riscritto',
        $erroreServito === $errore ? 'già uguale' : 'riscritta',
        $galleriaServita === $galleria ? 'già uguale' : 'riscritta',
        count(Showcase::sitemapEntries($mappa)),
        $mappaServita === $mappa ? 'già uguale' : 'riscritta',
    );

    exit(0);
}

if ($servito === null) {
    fwrite(STDERR, sprintf("Non si legge: %s\n", Showcase::DOCUMENTO));

    exit(2);
}

$problemi = [];

// Primo verso: gli script in linea e la politica.
$scripts = Showcase::inlineScripts($servito);
$ammesse = Showcase::allowed($politica);

foreach ($scripts as $script) {
    $impronta = Showcase::fingerprint($script);

    if (!in_array($impronta, $ammesse, true)) {
        $problemi[] = sprintf(
            "uno script in linea del documento non è ammesso dalla politica.\n"
            . "            La riga da dichiarare in %s, dentro %s: '%s'",
            Showcase::POLITICA,
            Showcase::DIRETTIVA,
            $impronta,
        );
    }
}

// Il verso opposto: un'impronta che nessuno script porta è rimasta indietro.
$portate = array_map([Showcase::class, 'fingerprint'], $scripts);

foreach ($ammesse as $sorgente) {
    if (str_starts_with($sorgente, 'sha256-') && !in_array($sorgente, $portate, true)) {
        $problemi[] = sprintf("la politica ammette '%s', che nessuno script del documento porta più", $sorgente);
    }
}

// Gli stessi due versi per gli stili in linea: ogni foglio critico deve stare dentro i fogli completi della pagina.
$stiliAmmessi = Showcase::allowed($politica, Showcase::DIRETTIVA_STILI);
$stiliPortati = [];

foreach (glob($radice . '/' . Showcase::RADICE_SERVITA . '/*.html') ?: [] as $file) {
    $pagina = Showcase::RADICE_SERVITA . '/' . basename($file);
    $testo = $leggi($pagina);

    if (strlen($testo) > Showcase::TETTO_DOCUMENTO * Showcase::KILOBYTE) {
        $problemi[] = sprintf('%s pesa %d byte, oltre il tetto di %d KB di un documento', $pagina, strlen($testo), Showcase::TETTO_DOCUMENTO);
    }

    $completi = [];

    preg_match_all('/<link\b([^>]*\bdata-lp-foglio\b[^>]*)>/i', $testo, $precaricati);

    foreach ($precaricati[1] as $attributi) {
        // Il foglio completo si confronta con gli indirizzi risolti dalla radice, come il browser li risolve.
        $foglio = Showcase::inlineCritical($leggi(Showcase::RADICE_SERVITA . (string) Showcase::attribute($attributi, 'href')));

        foreach (Showcase::declarations($foglio) as $contesto => $dichiarazioni) {
            $completi[$contesto] = [...($completi[$contesto] ?? []), ...$dichiarazioni];
        }
    }

    foreach (Showcase::inlineStyles($testo) as $stile) {
        $impronta = Showcase::fingerprint($stile);
        $stiliPortati[] = $impronta;

        if (!in_array($impronta, $stiliAmmessi, true)) {
            $problemi[] = sprintf(
                "uno stile in linea di %s non è ammesso dalla politica.\n"
                . "            La riga da dichiarare in %s, dentro %s: '%s'",
                $pagina,
                Showcase::POLITICA,
                Showcase::DIRETTIVA_STILI,
                $impronta,
            );
        }

        foreach (Showcase::declarations($stile) as $contesto => $dichiarazioni) {
            foreach (array_diff($dichiarazioni, $completi[$contesto] ?? []) as $dichiarazione) {
                $problemi[] = sprintf(
                    'lo stile in linea di %s dichiara «%s» dentro «%s», e i fogli completi che la pagina precarica no',
                    $pagina,
                    $dichiarazione,
                    $contesto,
                );
            }
        }
    }
}

foreach ($stiliAmmessi as $sorgente) {
    if (str_starts_with($sorgente, 'sha256-') && !in_array($sorgente, $stiliPortati, true)) {
        $problemi[] = sprintf("la politica ammette lo stile '%s', che nessuna pagina porta più", $sorgente);
    }
}

// Secondo verso: ogni numero servito è quello che la fonte dice oggi.
[$serviti, $contraddizioni] = Showcase::figures($servito);
$problemi = [...$problemi, ...$contraddizioni];

foreach ($numeri as $nome => $numero) {
    if (!isset($serviti[$nome])) {
        $problemi[] = sprintf('il documento servito non mostra il numero %s, che il catalogo dichiara', $nome);

        continue;
    }

    if ($serviti[$nome]['raw'] !== $numero || $serviti[$nome]['shown'] !== Showcase::format($numero)) {
        $problemi[] = sprintf(
            'il numero %s è servito come %s e la sua fonte oggi dice %s: %s',
            $nome,
            $serviti[$nome]['shown'],
            Showcase::format($numero),
            $fonti[$nome]['command'],
        );
    }
}

foreach (array_keys($serviti) as $nome) {
    if (!array_key_exists($nome, $numeri)) {
        $problemi[] = sprintf('il documento servito mostra il numero %s, che nessuna fonte dichiara', $nome);
    }
}

// Terzo verso: ogni immagine dichiara la sua misura vera.
foreach (Showcase::images($servito) as $immagine) {
    $file = $radice . '/' . Showcase::RADICE_SERVITA . $immagine['path'];

    if (!is_file($file)) {
        $problemi[] = sprintf('%s: il documento la dichiara e la radice servita non ce l\'ha', $immagine['path']);

        continue;
    }

    if ($immagine['width'] === 0 || $immagine['height'] === 0) {
        $problemi[] = sprintf('%s: non dichiara larghezza e altezza, quindi il browser non sa quanto spazio riservarle', $immagine['path']);

        continue;
    }

    $misura = @getimagesize($file);

    if ($misura === false) {
        $problemi[] = sprintf('%s: non si legge come immagine', $immagine['path']);

        continue;
    }

    if ((int) $misura[0] !== $immagine['width'] || (int) $misura[1] !== $immagine['height']) {
        $problemi[] = sprintf(
            '%s: dichiara %d per %d e il file misura %d per %d',
            $immagine['path'],
            $immagine['width'],
            $immagine['height'],
            (int) $misura[0],
            (int) $misura[1],
        );
    }
}

// Quarto verso: il documento servito è quello che le sorgenti producono.
if ($servito !== $composto) {
    $problemi[] = sprintf(
        '%s non è quello che %s, %s e le fonti producono adesso: si rigenera con php tools/vetrina.php --genera',
        Showcase::DOCUMENTO,
        Showcase::MODELLO,
        Showcase::CATALOGO,
    );
}

if ($galleriaServita === null) {
    $problemi[] = sprintf('manca %s, e nessuno potrebbe guardare un componente con i suoi stati', Showcase::GALLERIA_SERVITA);
} elseif ($galleriaServita !== $galleria) {
    $problemi[] = sprintf(
        '%s non è quello che %s e %s producono adesso: si rigenera con php tools/vetrina.php --genera',
        Showcase::GALLERIA_SERVITA,
        Showcase::MODELLO_GALLERIA,
        Showcase::CATALOGO,
    );
}

if ($erroreServito === null) {
    $problemi[] = sprintf('manca %s, e un indirizzo inventato non avrebbe nessuna pagina da mostrare', Showcase::ERRORE_SERVITO);
} elseif ($erroreServito !== $errore) {
    $problemi[] = sprintf(
        '%s non è quello che %s e %s producono adesso: si rigenera con php tools/vetrina.php --genera',
        Showcase::ERRORE_SERVITO,
        Showcase::MODELLO_ERRORE,
        Showcase::CATALOGO,
    );
}

// Quinto verso: ogni fatto dichiarato ai motori compare nel testo visibile.
$dichiarati = Showcase::structuredDataIn($servito);
$visibile = Showcase::visibleText($servito);

if ($dichiarati === null) {
    $problemi[] = 'il documento servito non porta nessun blocco di dati strutturati leggibile';
} else {
    $problemi = [...$problemi, ...Showcase::structuredDataProblems($dichiarati)];

    foreach (Showcase::claims($dichiarati) as $frase) {
        if (!str_contains($visibile, $frase)) {
            $problemi[] = sprintf(
                'i dati strutturati dichiarano una frase che la pagina non mostra: "%s"',
                mb_substr($frase, 0, 60),
            );
        }
    }

    // Al prezzo zero corrisponde nel testo la frase che dice che è gratis.
    foreach ($dichiarati['@graph'] ?? [] as $nodo) {
        $prezzo = $nodo['offers']['price'] ?? null;

        if ($prezzo === null) {
            continue;
        }

        $atteso = (string) $prezzo === '0' ? (string) ($catalogo[Showcase::CHIAVE_GRATUITO] ?? '') : (string) $prezzo;

        if ($atteso === '' || !str_contains($visibile, $atteso)) {
            $problemi[] = sprintf('i dati strutturati dichiarano il prezzo %s e la pagina non lo dice', (string) $prezzo);
        }
    }
}

// Sesto verso: forma canonica, mappa del sito e regole per i robot.
$pagine = Showcase::publicPages($radice . '/' . Showcase::RADICE_SERVITA);

foreach ($pagine as $pagina) {
    $documento = (string) file_get_contents($radice . '/' . Showcase::RADICE_SERVITA . '/' . $pagina);
    $atteso = $origine . Showcase::publicAddress($pagina);

    if (preg_match('#<link\s+rel="canonical"\s+href="([^"]*)"#i', $documento, $trovato) !== 1) {
        $problemi[] = sprintf('%s non dichiara nessun indirizzo canonico', $pagina);

        continue;
    }

    if ($trovato[1] !== $atteso) {
        $problemi[] = sprintf('%s dichiara come canonico %s invece di %s', $pagina, $trovato[1], $atteso);
    }
}

[$mappaAttesa, $indirizzi] = $mappaDelSito();
$mappaServita = is_file($radice . '/' . Showcase::MAPPA) ? (string) file_get_contents($radice . '/' . Showcase::MAPPA) : null;

if ($mappaServita === null) {
    $problemi[] = sprintf('manca %s, e nessun motore saprebbe quali indirizzi esistono', Showcase::MAPPA);
} elseif ($mappaServita !== $mappaAttesa) {
    $dichiarate = Showcase::sitemapEntries($mappaServita);
    $attese = Showcase::sitemapEntries($mappaAttesa);

    foreach (array_keys(array_diff_key($attese, $dichiarate)) as $indirizzo) {
        $problemi[] = sprintf('la mappa del sito non dichiara %s, che la radice serve', $indirizzo);
    }

    foreach (array_keys(array_diff_key($dichiarate, $attese)) as $indirizzo) {
        $problemi[] = sprintf('la mappa del sito dichiara %s, che la radice non serve', $indirizzo);
    }

    foreach ($attese as $indirizzo => $data) {
        if (isset($dichiarate[$indirizzo]) && $dichiarate[$indirizzo] !== $data) {
            $problemi[] = sprintf(
                'la mappa dice che %s è cambiato il %s, e la revisione dice il %s',
                $indirizzo,
                $dichiarate[$indirizzo],
                $data,
            );
        }
    }

    if ($dichiarate === $attese) {
        $problemi[] = sprintf('%s non è quello che le pagine servite producono adesso: si rigenera con php tools/vetrina.php --genera', Showcase::MAPPA);
    }
}

$regole = Showcase::robotRules($leggi(Showcase::REGOLE_ROBOT));
$mappaNominata = $origine . '/' . basename(Showcase::MAPPA);

if (!in_array($mappaNominata, $regole['sitemap'] ?? [], true)) {
    $problemi[] = sprintf('%s non nomina la mappa del sito con il suo indirizzo, %s', Showcase::REGOLE_ROBOT, $mappaNominata);
}

// Il segmento dell'applicazione non si nega ai robot: il divieto di indicizzazione sta nella sua intestazione.
$sito = $leggi(Showcase::SITO);
$negati = $regole['disallow'] ?? [];
$negatiVeri = array_values(array_filter($negati, static fn (string $valore): bool => $valore !== ''));

foreach ($negatiVeri as $segmento) {
    if (str_contains($sito, 'location ' . $segmento . '/ {')) {
        $problemi[] = sprintf('%s nega %s, che porta già il divieto nell\'intestazione: negato qui, il divieto non viene letto', Showcase::REGOLE_ROBOT, $segmento);
    }
}

if (!str_contains($leggi(Showcase::PROTEZIONI), 'X-Robots-Tag "noindex')) {
    $problemi[] = sprintf('%s non dichiara nell\'intestazione il divieto di indicizzazione dell\'applicazione', Showcase::PROTEZIONI);
}

if ($problemi !== []) {
    fwrite(STDERR, implode("\n", $problemi) . "\n");

    exit(1);
}

printf(
    "Vetrina: %d script in linea ammesso per impronta, %d numeri uguali alle loro fonti, %d immagini con la misura vera, documento uguale alla composizione.\n",
    count($scripts),
    count($numeri),
    count(Showcase::images($servito)),
);
printf(
    "Presenza: %d fatti dichiarati e mostrati, %d pagine con il proprio indirizzo canonico, %d nella mappa, il segmento dell'applicazione aperto ai robot e chiuso dall'intestazione.\n",
    count(Showcase::claims((array) $dichiarati)),
    count($pagine),
    count($indirizzi),
);

exit(0);
