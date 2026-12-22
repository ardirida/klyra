<?php
declare(strict_types=1);

/**
 * L'identità condivisa dalle due superfici: una sorgente sola in brand/ e copie che nessuno corregge a mano.
 *
 * Uso, dalla radice del repository:
 *   php tools/marchio.php             confronta i derivati con la sorgente
 *   php tools/marchio.php --genera    scrive i derivati dalla sorgente, anche su una cartella appena clonata
 *   php tools/marchio.php --elenco    stampa i percorsi derivati, uno per riga
 *   php tools/marchio.php --legale    stampa le impronte del contenuto legale
 *
 * Le copie sono byte per byte e non si versionano. Le pagine legali si generano dalle viste del prodotto,
 * restano versionate e si confrontano per contenuto, cioè titoli e paragrafi senza la cornice.
 * Che cosa discende da che cosa lo dichiara brand/README.md.
 *
 * Uscita: 0 tutto corrisponde, 1 un derivato diverge o manca, 2 manca un file da leggere.
 */

require_once __DIR__ . '/licenze.php';
require_once __DIR__ . '/vetrina.php';
require_once dirname(__DIR__) . '/app-target/src/Core/ClassMap.php';

use Wf\Core\Language;
use Wf\Core\LegalText;
use Wf\Http\Legal;
use Wf\View\Formatter;
use Wf\View\Text;

/** Il marchio: che cosa discende dalla sorgente, dove va a finire, e se le copie sono ancora uguali. */
final class Brand
{
    /** Il documento che dichiara che cosa discende da che cosa. */
    public const MANIFESTO = 'brand/README.md';

    /** La cartella sorgente, che nessun server serve. */
    public const SORGENTE = 'brand';

    /** I titoli delle sezioni che portano le tabelle da leggere. */
    public const SEZIONE_COPIE = 'Le copie derivate';
    public const SEZIONE_PAGINE = 'Le pagine legali generate';
    public const SEZIONE_CATTURE = 'Le catture del prodotto';

    /** Le intestazioni attese di ciascuna tabella, nell'ordine. */
    public const COLONNE_COPIE = ['Sorgente', 'Destinazioni'];
    public const COLONNE_PAGINE = ['Sorgente', 'Pagina della vetrina', 'Che cosa è'];
    public const COLONNE_CATTURE = ['Cattura', 'Schermata del prodotto', 'Che cosa mostra'];

    /** La cornice statica dentro cui il contenuto legale viene impaginato. */
    public const MODELLO = 'landing/templates/legal.html';

    /** Il marchio in testa alla cornice, in linea perché prenda il colore del testo nei due temi. */
    public const LOGO = 'brand/logo/logo-full.svg';

    /** Dove comincia e finisce il contenuto nelle due forme del documento: la cornice non si confronta. */
    public const CONTENUTO_VISTA = ['<main', '</main>'];
    public const CONTENUTO_PAGINA = ['<article', '</article>'];

    /** I blocchi di testo che compongono un documento. */
    public const BLOCCHI = ['h2', 'h3', 'p'];

    /** L'indirizzo dell'informativa sulle pagine della vetrina. */
    public const INFORMATIVA = '/informativa';

    /** I blocchi che un documento legale oggi non porta: se arrivano, il comando si ferma invece di perderli. */
    public const BLOCCHI_IGNOTI = ['ul', 'ol', 'li', 'table', 'blockquote', 'figure', 'dl'];

    /**
     * I blocchi di testo di un documento, con le espressioni risolte. Funzione pura.
     * Un blocco che nomina un valore non dichiarato è cornice e resta fuori.
     *
     * @param array{0: string, 1: string} $confine l'apertura e la chiusura del tratto da leggere
     * @param array<string, string>       $valori  quello che le espressioni nominano
     *
     * @return array{0: list<array{0: string, 1: string}>, 1: ?string} i blocchi e il motivo del rifiuto
     */
    public static function blocks(string $markup, array $confine, array $valori): array
    {
        [$apertura, $chiusura] = $confine;
        $inizio = strpos($markup, $apertura);

        if ($inizio === false) {
            return [[], sprintf('il documento non porta il confine %s', $apertura)];
        }

        $fine = strpos($markup, $chiusura, $inizio);

        if ($fine === false) {
            return [[], sprintf('il documento non chiude il confine %s', $chiusura)];
        }

        $tratto = substr($markup, $inizio, $fine - $inizio);

        foreach (self::BLOCCHI_IGNOTI as $ignoto) {
            if (preg_match('/<' . $ignoto . '[\s>]/i', $tratto) === 1) {
                return [[], sprintf('il blocco <%s> non si sa impaginare', $ignoto)];
            }
        }

        $blocchi = [];
        $tipi = implode('|', self::BLOCCHI);

        preg_match_all('/<(' . $tipi . ')\b[^>]*>(.*?)<\/\1>/si', $tratto, $trovati, PREG_SET_ORDER);

        foreach ($trovati as $trovato) {
            $risolto = self::resolve($trovato[2], $valori);

            if ($risolto === null) {
                continue;
            }

            $blocchi[] = [strtolower($trovato[1]), trim((string) preg_replace('/\s+/', ' ', $risolto))];
        }

        return [$blocchi, null];
    }

    /**
     * Le espressioni di un frammento sostituite con i valori. Funzione pura.
     * Null se anche una sola non si risolve: meglio nessun frammento che uno a metà.
     *
     * @param array<string, string> $valori
     */
    public static function resolve(string $frammento, array $valori): ?string
    {
        if (!str_contains($frammento, '<?')) {
            return $frammento;
        }

        $risolto = preg_replace_callback(
            '/<\?(?:php|=)?(.*?)\?>/s',
            static function (array $espressione) use ($valori): string {
                if (preg_match('/^\s*\$say\(\'([a-z0-9_.]+)\'\)\s*$/', $espressione[1], $frase) === 1) {
                    return array_key_exists('say:' . $frase[1], $valori) ? $valori['say:' . $frase[1]] : "\0";
                }

                if (preg_match('/Text::fill\(\$document\[\'([a-z0-9_.]+)\'\], \[((?:\'[a-z]+\' => \$data\[\'[a-zA-Z0-9_]+\'\](?:, )?)+)\]\)/', $espressione[1], $riempita) === 1) {
                    if (!array_key_exists('say:' . $riempita[1], $valori)) {
                        return "\0";
                    }

                    $testo = $valori['say:' . $riempita[1]];
                    preg_match_all('/\'([a-z]+)\' => \$data\[\'([a-zA-Z0-9_]+)\'\]/', $riempita[2], $coppie, PREG_SET_ORDER);

                    foreach ($coppie as [, $segnaposto, $nome]) {
                        if (!array_key_exists($nome, $valori)) {
                            return "\0";
                        }

                        $testo = str_replace('{' . $segnaposto . '}', $valori[$nome], $testo);
                    }

                    return $testo;
                }

                if (preg_match('/^\s*str_replace\(\'\{([a-z]+)\}\', \'<a class="wf-link" href="mailto:\' \. \$\1 \. \'">\' \. \$\1 \. \'<\/a>\', \$say\(\'([a-z0-9_.]+)\'\)\)\s*$/', $espressione[1], $posta) === 1) {
                    return array_key_exists('say:' . $posta[2], $valori) && array_key_exists($posta[1], $valori)
                        ? str_replace('{' . $posta[1] . '}', '<a class="wf-link" href="mailto:' . $valori[$posta[1]] . '">' . $valori[$posta[1]] . '</a>', $valori['say:' . $posta[2]])
                        : "\0";
                }

                if (preg_match('/^\s*htmlspecialchars\(\\\\Wf\\\\Core\\\\Url::to\(\\\\Wf\\\\Core\\\\Routes::NOTICE\),/', $espressione[1]) === 1) {
                    return self::INFORMATIVA;
                }

                if (preg_match_all('/\$data\[\'([a-zA-Z0-9_]+)\'\]/', $espressione[1], $nomi) !== 1) {
                    return "\0";
                }

                $nome = $nomi[1][0];

                return array_key_exists($nome, $valori) ? $valori[$nome] : "\0";
            },
            $frammento,
        );

        if ($risolto === null || str_contains($risolto, "\0")) {
            return null;
        }

        return $risolto;
    }

    /**
     * L'impronta della successione dei blocchi, tipo compreso. Funzione pura.
     *
     * @param list<array{0: string, 1: string}> $blocchi
     */
    public static function contentFingerprint(array $blocchi): string
    {
        $righe = '';

        foreach ($blocchi as [$tipo, $testo]) {
            $righe .= $tipo . "\t" . $testo . "\n";
        }

        return hash('sha256', $righe);
    }

    /**
     * I blocchi come markup statico senza classi, con il rientro della cornice. Funzione pura.
     *
     * @param list<array{0: string, 1: string}> $blocchi
     */
    public static function markup(array $blocchi, string $rientro): string
    {
        $righe = [];

        foreach ($blocchi as [$tipo, $testo]) {
            $righe[] = $rientro . '<' . $tipo . '>' . $testo . '</' . $tipo . '>';
        }

        return implode("\n", $righe);
    }

    /**
     * La cornice riempita; un segnaposto senza valore fa fallire. Funzione pura.
     *
     * @param array<string, string> $valori
     *
     * @return array{0: ?string, 1: ?string} la pagina e il motivo del rifiuto
     */
    public static function page(string $modello, array $valori): array
    {
        foreach ($valori as $nome => $valore) {
            $modello = str_replace('{{' . $nome . '}}', $valore, $modello);
        }

        if (preg_match('/\{\{([a-zA-Z0-9_]+)\}\}/', $modello, $rimasto) === 1) {
            return [null, sprintf('il modello nomina %s, che nessuno riempie', $rimasto[1])];
        }

        return [$modello, null];
    }

    /**
     * I file che stanno sotto la sorgente, senza i segnaposto del versionamento.
     *
     * @return list<string>
     */
    public static function sourcesIn(string $radice): array
    {
        return ThirdParty::materialsIn($radice, self::SORGENTE);
    }

    /**
     * I derivati per copia o per taglio con il contenuto atteso, letti dal documento della sorgente.
     * Generazione, pacchetto e controllo partono tutti da questa risposta.
     *
     * @return array{derivati: array<string, string>, discende: array<string, string>, nominate: array<string, true>, problemi: list<string>}
     */
    public static function derivatives(string $radice): array
    {
        $manifesto = @file_get_contents($radice . '/' . self::MANIFESTO);

        if ($manifesto === false) {
            return ['derivati' => [], 'discende' => [], 'nominate' => [], 'problemi' => [sprintf('%s: non si legge', self::MANIFESTO)]];
        }

        [$righeCopie, $intestataCopie] = ThirdParty::rowsUnder($manifesto, self::SEZIONE_COPIE, self::COLONNE_COPIE);
        $problemi = [];

        if ($righeCopie === [] || !$intestataCopie) {
            $problemi[] = sprintf('la sezione "%s" di %s non porta la sua tabella', self::SEZIONE_COPIE, self::MANIFESTO);
        }

        if ($problemi !== []) {
            return ['derivati' => [], 'discende' => [], 'nominate' => [], 'problemi' => $problemi];
        }

        $derivati = [];
        $discende = [];
        $nominate = [];

        foreach ($righeCopie as $riga) {
            $sorgente = ThirdParty::nameIn($riga['celle'][0]);
            $contenuto = @file_get_contents($radice . '/' . $sorgente);

            if ($contenuto === false) {
                $problemi[] = sprintf('%s: la sorgente non si legge', $sorgente);

                continue;
            }

            $nominate[$sorgente] = true;

            if (preg_match_all('/`([^`]+)`/', $riga['celle'][1], $trovate) < 1) {
                continue;
            }

            foreach ($trovate[1] as $destinazione) {
                $derivati[$destinazione] = $contenuto;
                $discende[$destinazione] = $sorgente;
            }
        }

        return ['derivati' => $derivati, 'discende' => $discende, 'nominate' => $nominate, 'problemi' => $problemi];
    }
}

// Da qui il comando: chi include il file ottiene solo la classe.
if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$radice = dirname(__DIR__);
$modo = $argv[1] ?? '';

if (!in_array($modo, ['', '--genera', '--elenco', '--legale'], true)) {
    fwrite(STDERR, "Uso: php tools/marchio.php [--genera|--elenco|--legale]\n");

    exit(2);
}

Wf\Core\ClassMap::register($radice . '/app-target/src');

/** Legge un file oppure si ferma dicendo quale manca. */
function leggi(string $percorso): string
{
    $contenuto = is_file($percorso) ? file_get_contents($percorso) : false;

    if ($contenuto === false) {
        fwrite(STDERR, sprintf("Non si legge: %s\n", $percorso));

        exit(2);
    }

    return $contenuto;
}

$manifesto = leggi($radice . '/' . Brand::MANIFESTO);

[$righePagine, $intestataPagine] = ThirdParty::rowsUnder($manifesto, Brand::SEZIONE_PAGINE, Brand::COLONNE_PAGINE);
[$righeCatture, $intestataCatture] = ThirdParty::rowsUnder($manifesto, Brand::SEZIONE_CATTURE, Brand::COLONNE_CATTURE);

foreach ([
    Brand::SEZIONE_PAGINE => [$righePagine, $intestataPagine],
    Brand::SEZIONE_CATTURE => [$righeCatture, $intestataCatture],
] as $sezione => [$righe, $intestata]) {
    if ($righe === [] || !$intestata) {
        fwrite(STDERR, sprintf("La sezione \"%s\" di %s non porta la sua tabella.\n", $sezione, Brand::MANIFESTO));

        exit(2);
    }
}

// Il contenuto atteso di ogni derivato, composto prima di scrivere o confrontare.
$identita = Brand::derivatives($radice);

if ($identita['problemi'] !== [] && $identita['derivati'] === []) {
    fwrite(STDERR, implode("\n", $identita['problemi']) . "\n");

    exit(2);
}

$problemi = $identita['problemi'];

/**
 * @var array<string, string> $derivati per percorso, il contenuto atteso
 * @var array<string, string> $discende da quale sorgente discende ciascun derivato
 */
$derivati = $identita['derivati'];
$discende = $identita['discende'];

/** I derivati che non si versionano: le copie e i fogli, senza le pagine. */
$nonVersionati = array_keys($identita['derivati']);

// Il catalogo e i valori dei documenti legali, presi da dove li tiene il prodotto.
$catalogo = new Text(require $radice . '/app-target/src/View/text/' . Language::DEFAULT . '.php', false);
$modello = leggi($radice . '/' . Brand::MODELLO);

// Il dominio è quello del documento della vetrina.
$origine = Showcase::originOf($radice);

if ($origine === null) {
    fwrite(STDERR, sprintf("Né %s né %s dicono un nome di dominio solo da cui prendere l'indirizzo canonico.\n", Showcase::SITO, Showcase::DOCUMENTO));

    exit(2);
}

// La versione dell'informativa è quella che stampa l'applicazione; il recapito è la casella della vetrina.
$contenuti = [
    'privacy-notice.php' => [
        'titolo' => 'notice.title',
        'descrizione' => 'notice.description',
        'valori' => [
            'version' => substr(LegalText::fingerprint(LegalText::PRIVACY_NOTICE), 0, 12),
            'updated' => (string) Formatter::date(Legal::PRIVACY_NOTICE_UPDATED),
            'channel' => Legal::REPORT_CHANNEL,
        ],
    ],
    'accessibility-statement.php' => [
        'titolo' => 'statement.title',
        'descrizione' => 'statement.description',
        'valori' => [
            'verified' => (string) Formatter::date(Legal::LAST_ACCESSIBILITY_REVIEW),
            'channel' => Legal::REPORT_CHANNEL,
        ],
    ],
    'terms.php' => ['titolo' => 'terms.title', 'descrizione' => 'terms.description', 'valori' => ['name' => $catalogo->t('app.name')]],
];

/** Le impronte del contenuto legale, per pagina, esibite da --legale. */
$impronte = [];

foreach ($righePagine as $riga) {
    $sorgente = ThirdParty::nameIn($riga['celle'][0]);
    $destinazione = ThirdParty::nameIn($riga['celle'][1]);
    $nome = basename($sorgente);

    if (!isset($contenuti[$nome])) {
        $problemi[] = sprintf('%s: nessun valore dichiarato per il contenuto di questo documento', $sorgente);

        continue;
    }

    $valori = $contenuti[$nome]['valori'];

    foreach (LegalText::TEXTS[$nome] ?? [] as $chiave) {
        $valori['say:' . $chiave] = $catalogo->t($chiave);
    }

    [$blocchi, $rifiuto] = Brand::blocks(leggi($radice . '/' . $sorgente), Brand::CONTENUTO_VISTA, $valori);

    if ($rifiuto !== null) {
        $problemi[] = sprintf('%s: %s', $sorgente, $rifiuto);

        continue;
    }

    if ($blocchi === []) {
        $problemi[] = sprintf('%s: nessun blocco di contenuto', $sorgente);

        continue;
    }

    [$pagina, $rifiutoModello] = Brand::page($modello, [
        'lingua' => Language::DEFAULT,
        'titolo' => $catalogo->t($contenuti[$nome]['titolo']),
        'descrizione' => htmlspecialchars($catalogo->t($contenuti[$nome]['descrizione']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'nome' => $catalogo->t('app.name'),
        'logo' => trim(leggi($radice . '/' . Brand::LOGO)),
        'temaInLinea' => trim(leggi($radice . '/' . Showcase::TEMA)),
        // Senza lo spazio finale: la politica dei contenuti dichiara l'impronta del testo esatto.
        'cssCritico' => Showcase::inlineCritical(leggi($radice . '/' . Showcase::CRITICO_LEGALE)),
        'canonico' => $origine . Showcase::publicAddress(basename($destinazione)),
        'contenuto' => Brand::markup($blocchi, str_repeat(' ', 0)),
        'origine' => $origine,
        'immagineAlt' => htmlspecialchars($catalogo->t('share.image.alt'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
    ]);

    if ($rifiutoModello !== null) {
        $problemi[] = sprintf('%s: %s', Brand::MODELLO, $rifiutoModello);

        continue;
    }

    $derivati[$destinazione] = (string) $pagina;
    $discende[$destinazione] = $sorgente;
    $impronte[$destinazione] = [$sorgente, Brand::contentFingerprint($blocchi)];
}

// Il documento della vetrina non sta qui: lo compone e lo verifica php tools/vetrina.php.

if ($modo === '--elenco') {
    foreach (array_keys($derivati) as $percorso) {
        echo $percorso, "\n";
    }

    exit($problemi === [] ? 0 : 1);
}

if ($modo === '--genera') {
    if ($problemi !== []) {
        fwrite(STDERR, implode("\n", $problemi) . "\n");

        exit(1);
    }

    $scritti = 0;

    foreach ($derivati as $percorso => $contenuto) {
        $file = $radice . '/' . $percorso;

        if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0o755, true) && !is_dir(dirname($file))) {
            fwrite(STDERR, sprintf("Cartella non creata: %s\n", dirname($percorso)));

            exit(2);
        }

        if (!is_file($file) || file_get_contents($file) !== $contenuto) {
            file_put_contents($file, $contenuto);
            ++$scritti;
        }
    }

    printf("Derivati: %d, riscritti %d.\n", count($derivati), $scritti);

    exit(0);
}

// Ogni derivato deve esistere e coincidere con la sorgente; se manca, --genera lo scrive.
foreach ($derivati as $percorso => $contenuto) {
    $file = $radice . '/' . $percorso;

    if (!is_file($file)) {
        $problemi[] = sprintf('%s: il derivato di %s non esiste, si scrive con php tools/marchio.php --genera', $percorso, $discende[$percorso]);

        continue;
    }

    if (file_get_contents($file) !== $contenuto) {
        $problemi[] = sprintf('%s: diverge da %s, modificato a mano invece che rigenerato', $percorso, $discende[$percorso]);
    }
}

// Le copie non si versionano: lo si chiede a git, che decide che cosa entra in un commit.
foreach (array_chunk($nonVersionati, 50) as $gruppo) {
    $tracciati = shell_exec('git -C ' . escapeshellarg($radice) . ' ls-files -- ' . implode(' ', array_map('escapeshellarg', $gruppo)) . ' 2>/dev/null');

    foreach (array_filter(explode("\n", (string) $tracciati)) as $tracciato) {
        $problemi[] = sprintf('%s: è tracciato dalla revisione, e una copia si toglie con git rm --cached', $tracciato);
    }

    $ignorati = shell_exec('git -C ' . escapeshellarg($radice) . ' check-ignore -- ' . implode(' ', array_map('escapeshellarg', $gruppo)) . ' 2>/dev/null');
    $ignorati = array_flip(array_filter(explode("\n", (string) $ignorati)));

    foreach ($gruppo as $percorso) {
        if (!isset($ignorati[$percorso])) {
            $problemi[] = sprintf('%s: il versionamento non lo ignora, e va aggiunto a .gitignore fra i derivati dell\'identità', $percorso);
        }
    }
}

// Un file della sorgente che nessuna riga nomina non lo mostra nessuna superficie.
$nominate = $identita['nominate'];

foreach ($discende as $sorgente) {
    $nominate[$sorgente] = true;
}

// Ogni cattura sotto la sorgente deve avere la sua riga; i ritagli nascono da un altro comando.
foreach ($righeCatture as $riga) {
    $nominate[ThirdParty::nameIn($riga['celle'][0])] = true;
}

foreach (Brand::sourcesIn($radice) as $sorgente) {
    if ($sorgente !== Brand::MANIFESTO && !isset($nominate[$sorgente])) {
        $problemi[] = sprintf('%s: sorgente senza nessuna riga nel manifesto, nessuna superficie la mostra', $sorgente);
    }
}

// L'impronta legale si calcola dalle due parti, non si deduce.
foreach ($impronte as $percorso => [$sorgente, $improntaSorgente]) {
    if (!is_file($radice . '/' . $percorso)) {
        continue;
    }

    [$blocchi, $rifiuto] = Brand::blocks(leggi($radice . '/' . $percorso), Brand::CONTENUTO_PAGINA, []);

    if ($rifiuto !== null) {
        $problemi[] = sprintf('%s: %s', $percorso, $rifiuto);

        continue;
    }

    $improntaPagina = Brand::contentFingerprint($blocchi);

    if ($improntaPagina !== $improntaSorgente) {
        $problemi[] = sprintf(
            '%s: il contenuto servito non è quello di %s (%s contro %s)',
            $percorso,
            $sorgente,
            substr($improntaPagina, 0, 12),
            substr($improntaSorgente, 0, 12),
        );
    }

    if ($modo === '--legale') {
        printf("%s\n  %s\n  %s  %s\n", $percorso, $improntaPagina, $improntaSorgente, $sorgente);
    }
}

if ($problemi !== []) {
    fwrite(STDERR, implode("\n", $problemi) . "\n");

    exit(1);
}

printf(
    "Derivati: %d dalla sorgente unica, %d copie e fogli non versionati e %d pagine legali versionate, tutti uguali alla sorgente.\n",
    count($derivati),
    count($nonVersionati),
    count($righePagine),
);

exit(0);
