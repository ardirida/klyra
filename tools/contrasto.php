<?php
declare(strict_types=1);

/**
 * Rapporto di contrasto WCAG 2.1 dei colori del sistema visivo, letti dai fogli sorgente.
 *
 * Uso:
 *   php tools/contrasto.php                       verifica le coppie del sistema e i suoi colori
 *   php tools/contrasto.php "#RRGGBB" "#RRGGBB"   verifica una o più coppie passate a mano
 *   php tools/contrasto.php --soglia=3 ...        cambia la soglia delle coppie passate a mano
 *
 * Le coppie sono nominate per ruolo e i valori si risolvono dai token, nel tema in cui la coppia si incontra. Soglie:
 * 4,5 per il testo, 3 per testo grande, bordi, fuoco e grafica, 7 nel contrasto alto, 1,2 per il segnaposto di caricamento.
 * Dove il sistema visivo approvato resta sotto soglia la coppia è una concessione, con la sua misura come soglia. Accanto
 * c'è il contrasto percettivo APCA, che non decide e serve a vedere dove le due misure divergono.
 *
 * Esiti: 1 se una coppia non raggiunge la sua soglia o un colore non si risolve, 2 uso sbagliato o foglio illeggibile.
 */

/** Il foglio di stile servito, per gli strumenti che leggono quello compilato. */
const FOGLIO_DI_STILE = 'app-target/public/assets/css/app.css';

/** I fogli sorgente con i token, nell'ordine della cascata. */
const FOGLI_DEL_SISTEMA = ['app-target/src/View/style/klyra.css', 'app-target/src/View/style/prodotto.css'];

/** Quanto un canale può sporgere dalla gamma sRGB: mezzo passo a otto bit. */
const TOLLERANZA_GAMMA = 0.5 / 255;

const SOGLIA_TESTO = 4.5;
const SOGLIA_GRAFICA = 3.0;
const SOGLIA_ALTO_CONTRASTO = 7.0;
const SOGLIA_SEGNAPOSTO = 1.2;

/** Le concessioni alla resa visiva: tema e coppia, con la misura arrotondata per difetto come soglia. */
const CONCESSIONI = [
    "light testo terziario su sfondo" => 2.40,
    "light testo terziario su superficie" => 2.63,
    "light testo terziario su superficie tenue" => 2.51,
    "light testo sul riflesso chiaro della scheda madre" => 3.12,
    "light bordo del campo su superficie" => 1.45,
    "light bordo del campo al passaggio" => 2.51,
    "light tinta ciano su superficie" => 2.36,
    "light tinta ambra su superficie" => 2.13,
    "light tinta verde su superficie" => 2.21,
    "light testo secondario sul vetro sopra il nero puro" => 1.85,
    "light anello di fuoco sul vetro sopra il nero puro" => 2.41,
    "dark testo terziario su sfondo" => 4.23,
    "dark testo terziario su superficie" => 3.74,
    "dark testo terziario su superficie tenue" => 3.06,
    "dark testo sul pieno della marca al passaggio" => 3.12,
    "dark testo sul riflesso chiaro della scheda madre" => 3.12,
    "dark bordo del campo su superficie" => 1.89,
    "dark testo sul vetro sopra il bianco puro" => 3.82,
    "dark testo secondario sul vetro sopra il bianco puro" => 1.52,
    "dark anello di fuoco sul vetro sopra il bianco puro" => 1.99,
    "dark marca come numero di un passo su superficie" => 3.84,
    "light codice dell'errore in filigrana sulla carta" => 1.28,
    "dark codice dell'errore in filigrana sulla carta" => 1.21,
    "light testo del comando principale disattivato" => 1.73,
    "light testo del comando disattivato su superficie" => 2.55,
    "dark testo del comando principale disattivato" => 2.35,
    "dark testo del comando disattivato su superficie" => 3.68,
];

/** I livelli APCA corrispondenti alle quattro soglie, solo per contare le divergenze. */
const LIVELLI_PERCETTIVI = [
    '4.5' => 60.0,
    '3' => 45.0,
    '7' => 75.0,
    '1.2' => 15.0,
];

/** Le costanti dell'algoritmo APCA, versione 0.0.98G-4g. */
const APCA_CURVA = 2.4;
const APCA_PESI = [0.2126729, 0.7151522, 0.0721750];
const APCA_FONDO_NORMALE = 0.56;
const APCA_TESTO_NORMALE = 0.57;
const APCA_TESTO_INVERSO = 0.62;
const APCA_FONDO_INVERSO = 0.65;
const APCA_SOGLIA_NERO = 0.022;
const APCA_ESPONENTE_NERO = 1.414;
const APCA_SCALA = 1.14;
const APCA_SCOSTAMENTO = 0.027;
const APCA_TAGLIO = 0.1;
const APCA_DELTA_MINIMO = 0.0005;

/** Un canale sRGB codificato portato in lineare. */
function canaleLineare(float $codificato): float
{
    return $codificato <= 0.04045 ? $codificato / 12.92 : (($codificato + 0.055) / 1.055) ** 2.4;
}

/** Un canale lineare riportato nella codifica sRGB, anche fuori intervallo. */
function canaleCodificato(float $lineare): float
{
    if ($lineare < 0) {
        return -canaleCodificato(-$lineare);
    }

    return $lineare <= 0.0031308 ? 12.92 * $lineare : 1.055 * ($lineare ** (1 / 2.4)) - 0.055;
}

/** La radice cubica con il segno. */
function radiceCubica(float $valore): float
{
    return $valore < 0 ? -((-$valore) ** (1 / 3)) : $valore ** (1 / 3);
}

/**
 * Da OKLCH ai canali sRGB lineari, senza troncare.
 *
 * @return array{0: float, 1: float, 2: float}
 */
function oklchInLineare(float $chiarezza, float $croma, float $tinta): array
{
    $a = $croma * cos(deg2rad($tinta));
    $b = $croma * sin(deg2rad($tinta));
    $l = ($chiarezza + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($chiarezza - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($chiarezza - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

    return [
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
}

/**
 * Dai canali sRGB lineari a OKLCH.
 *
 * @param array{0: float, 1: float, 2: float} $lineare
 * @return array{0: float, 1: float, 2: float}
 */
function lineareInOklch(array $lineare): array
{
    [$rosso, $verde, $blu] = $lineare;
    $l = radiceCubica(0.4122214708 * $rosso + 0.5363325363 * $verde + 0.0514459929 * $blu);
    $m = radiceCubica(0.2119034982 * $rosso + 0.6806995451 * $verde + 0.1073969566 * $blu);
    $s = radiceCubica(0.0883024619 * $rosso + 0.2817188376 * $verde + 0.6299787005 * $blu);
    $chiarezza = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
    $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
    $b = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

    return [$chiarezza, sqrt($a * $a + $b * $b), fmod(rad2deg(atan2($b, $a)) + 360, 360)];
}

/**
 * Un colore nella forma dello strumento: canali codificati non troncati, alfa e sporgenza dalla gamma.
 *
 * @param array{0: float, 1: float, 2: float} $lineare
 * @return array{r: float, g: float, b: float, a: float, eccesso: float}
 */
function coloreDaLineare(array $lineare, float $alfa = 1.0): array
{
    $codificati = array_map('canaleCodificato', $lineare);
    $eccesso = 0.0;

    foreach ($codificati as $canale) {
        $eccesso = max($eccesso, -$canale, $canale - 1);
    }

    return ['r' => $codificati[0], 'g' => $codificati[1], 'b' => $codificati[2], 'a' => $alfa, 'eccesso' => $eccesso];
}

/** Le sei cifre esadecimali di un colore, dentro la gamma e a otto bit. */
function esadecimale(array $colore): string
{
    $testo = '#';

    foreach (['r', 'g', 'b'] as $canale) {
        $testo .= sprintf('%02X', (int) round(max(0.0, min(1.0, $colore[$canale])) * 255));
    }

    return $testo;
}

/** I canali OKLCH di un colore già risolto. */
function oklchDiColore(array $colore): array
{
    return lineareInOklch([
        canaleLineare(max(0.0, min(1.0, $colore['r']))),
        canaleLineare(max(0.0, min(1.0, $colore['g']))),
        canaleLineare(max(0.0, min(1.0, $colore['b']))),
    ]);
}

/** La luminanza relativa WCAG 2.1, sui valori a otto bit. */
function luminanza(array|string $colore): float
{
    if (is_string($colore)) {
        $colore = coloreDaEsadecimale(ltrim($colore, '#'));

        if ($colore === null) {
            fwrite(STDERR, "Colore non valido.\n");
            exit(2);
        }
    }

    $cifre = esadecimale($colore);

    return 0.2126 * canaleLineare(hexdec(substr($cifre, 1, 2)) / 255)
         + 0.7152 * canaleLineare(hexdec(substr($cifre, 3, 2)) / 255)
         + 0.0722 * canaleLineare(hexdec(substr($cifre, 5, 2)) / 255);
}

/** Il rapporto di contrasto fra due colori opachi. */
function rapporto(array|string $primo, array|string $secondo): float
{
    $chiaro = luminanza($primo);
    $scuro = luminanza($secondo);

    return (max($chiaro, $scuro) + 0.05) / (min($chiaro, $scuro) + 0.05);
}

/** La luminanza secondo APCA: curva con esponente 2,4 sui valori a otto bit. */
function luminanzaPercettiva(array|string $colore): float
{
    $cifre = esadecimale(is_string($colore) ? (coloreDaEsadecimale(ltrim($colore, '#')) ?? ['r' => 0.0, 'g' => 0.0, 'b' => 0.0]) : $colore);
    $somma = 0.0;

    foreach (APCA_PESI as $indice => $peso) {
        $somma += $peso * ((hexdec(substr($cifre, 1 + 2 * $indice, 2)) / 255) ** APCA_CURVA);
    }

    return $somma;
}

/** Il contrasto percettivo Lc secondo APCA, con il segno della polarità. */
function contrastoPercettivo(array|string $testo, array|string $fondo): float
{
    $lTesto = luminanzaPercettiva($testo);
    $lFondo = luminanzaPercettiva($fondo);
    $lTesto = $lTesto > APCA_SOGLIA_NERO ? $lTesto : $lTesto + (APCA_SOGLIA_NERO - $lTesto) ** APCA_ESPONENTE_NERO;
    $lFondo = $lFondo > APCA_SOGLIA_NERO ? $lFondo : $lFondo + (APCA_SOGLIA_NERO - $lFondo) ** APCA_ESPONENTE_NERO;

    if (abs($lFondo - $lTesto) < APCA_DELTA_MINIMO) {
        return 0.0;
    }

    if ($lFondo > $lTesto) {
        $grezzo = ($lFondo ** APCA_FONDO_NORMALE - $lTesto ** APCA_TESTO_NORMALE) * APCA_SCALA;

        return ($grezzo < APCA_TAGLIO ? 0.0 : $grezzo - APCA_SCOSTAMENTO) * 100;
    }

    $grezzo = ($lFondo ** APCA_FONDO_INVERSO - $lTesto ** APCA_TESTO_INVERSO) * APCA_SCALA;

    return ($grezzo > -APCA_TAGLIO ? 0.0 : $grezzo + APCA_SCOSTAMENTO) * 100;
}

/** Il livello APCA che corrisponde a una soglia del rapporto. */
function livelloPercettivo(float $soglia): float
{
    return LIVELLI_PERCETTIVI[rtrim(rtrim(number_format($soglia, 1, '.', ''), '0'), '.')] ?? 60.0;
}

/** Un colore composto sopra un altro, nello spazio sRGB come fa il browser. */
function componi(array $sopra, array $sotto): array
{
    $composto = ['a' => 1.0, 'eccesso' => max($sopra['eccesso'], $sotto['eccesso'])];

    foreach (['r', 'g', 'b'] as $canale) {
        $composto[$canale] = $sopra[$canale] * $sopra['a'] + $sotto[$canale] * (1 - $sopra['a']);
    }

    return $composto;
}

/** Un colore da tre, quattro, sei o otto cifre esadecimali. */
function coloreDaEsadecimale(string $cifre): ?array
{
    if (preg_match('/^[0-9a-fA-F]+$/', $cifre) !== 1 || !in_array(strlen($cifre), [3, 4, 6, 8], true)) {
        return null;
    }

    if (strlen($cifre) < 6) {
        $cifre = implode('', array_map(static fn (string $c): string => $c . $c, str_split($cifre)));
    }

    $alfa = strlen($cifre) === 8 ? hexdec(substr($cifre, 6, 2)) / 255 : 1.0;

    return [
        'r' => hexdec(substr($cifre, 0, 2)) / 255,
        'g' => hexdec(substr($cifre, 2, 2)) / 255,
        'b' => hexdec(substr($cifre, 4, 2)) / 255,
        'a' => $alfa,
        'eccesso' => 0.0,
    ];
}

/**
 * I pezzi di un testo separati da un carattere fuori dalle parentesi, senza spazi e senza pezzi vuoti.
 *
 * @return list<string>
 */
function dividiFuori(string $testo, string $separatore): array
{
    $pezzi = [];
    $corrente = '';
    $livello = 0;
    $lunghezza = strlen($testo);

    for ($indice = 0; $indice < $lunghezza; $indice++) {
        $carattere = $testo[$indice];
        $livello += $carattere === '(' ? 1 : 0;
        $livello -= $carattere === ')' ? 1 : 0;

        if ($livello === 0 && ($carattere === $separatore || ($separatore === ' ' && ctype_space($carattere)))) {
            $pezzi[] = $corrente;
            $corrente = '';

            continue;
        }

        $corrente .= $carattere;
    }

    $pezzi[] = $corrente;

    return array_values(array_filter(array_map('trim', $pezzi), static fn (string $pezzo): bool => $pezzo !== ''));
}

/**
 * Una chiamata di funzione CSS divisa in nome e argomenti, oppure null.
 *
 * @return ?array{nome: string, argomenti: string}
 */
function chiamata(string $valore): ?array
{
    $trovato = [];

    if (preg_match('/^([a-zA-Z-]+)\((.*)\)$/s', trim($valore), $trovato) !== 1) {
        return null;
    }

    $livello = 0;

    foreach (str_split($trovato[2]) as $indice => $carattere) {
        $livello += $carattere === '(' ? 1 : 0;
        $livello -= $carattere === ')' ? 1 : 0;

        if ($livello < 0) {
            return null;
        }
    }

    return $livello === 0 ? ['nome' => strtolower($trovato[1]), 'argomenti' => trim($trovato[2])] : null;
}

/**
 * I token che valgono sulla radice in un tema e con alcune preferenze, nell'ordine della cascata. Contano solo i
 * blocchi che descrivono la radice e, fra le interrogazioni di media, solo la condizione dello schermo.
 *
 * @param array<string, string> $attributi
 * @return array<string, string>
 */
function tokenDellaRadice(string $css, string $schema = 'light', array $attributi = []): array
{
    $attributi = ['data-theme' => $schema] + $attributi;
    $token = [];

    foreach (blocchiDiPrimoLivello($css) as [$preludio, $corpo]) {
        if (!selettoreDellaRadice($preludio, $attributi)) {
            continue;
        }

        foreach (explode(';', $corpo) as $dichiarazione) {
            $parti = explode(':', $dichiarazione, 2);

            if (count($parti) === 2 && str_starts_with(trim($parti[0]), '--')) {
                $token[trim($parti[0])] = trim($parti[1]);
            }
        }
    }

    return $token;
}

/**
 * I blocchi di primo livello di un foglio, senza commenti, più quelli della sola condizione dello schermo.
 *
 * @return list<array{0: string, 1: string}>
 */
function blocchiDiPrimoLivello(string $css): array
{
    $spoglio = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    $blocchi = [];
    $profondita = 0;
    $preludio = '';
    $inizio = 0;
    $virgolette = '';
    $lunghezza = strlen($spoglio);

    for ($indice = 0; $indice < $lunghezza; $indice++) {
        $carattere = $spoglio[$indice];

        if ($virgolette !== '') {
            if ($carattere === $virgolette && $spoglio[$indice - 1] !== '\\') {
                $virgolette = '';
            }

            if ($profondita === 0) {
                $preludio .= $carattere;
            }

            continue;
        }

        if ($carattere === '"' || $carattere === "'") {
            $virgolette = $carattere;

            if ($profondita === 0) {
                $preludio .= $carattere;
            }

            continue;
        }

        if ($carattere === '{') {
            if ($profondita === 0) {
                $inizio = $indice + 1;
            }

            $profondita++;

            continue;
        }

        if ($carattere === '}') {
            $profondita--;

            if ($profondita === 0) {
                $testa = trim((string) preg_replace('/\s+/', ' ', $preludio));

                if ($testa !== '' && !str_starts_with($testa, '@')) {
                    $blocchi[] = [$testa, substr($spoglio, $inizio, $indice - $inizio)];
                } elseif ($testa === '@media screen') {
                    array_push($blocchi, ...blocchiDiPrimoLivello(substr($spoglio, $inizio, $indice - $inizio)));
                }

                $preludio = '';
            }

            continue;
        }

        if ($profondita === 0) {
            $preludio = $carattere === ';' ? '' : $preludio . $carattere;
        }
    }

    return $blocchi;
}

/**
 * Se un elenco di selettori descrive la radice con quegli attributi.
 *
 * @param array<string, string> $attributi
 */
function selettoreDellaRadice(string $preludio, array $attributi): bool
{
    foreach (dividiFuori($preludio, ',') as $selettore) {
        $resto = trim($selettore);

        if (str_starts_with($resto, ':root')) {
            $resto = substr($resto, 5);
        } elseif ($resto === '' || $resto[0] !== '[' && !str_starts_with($resto, ':not(')) {
            continue;
        }

        if (proveDellaRadice($resto, $attributi)) {
            return true;
        }
    }

    return false;
}

/**
 * Se una fila di prove di attributo vale sulla radice.
 *
 * @param array<string, string> $attributi
 */
function proveDellaRadice(string $fila, array $attributi): bool
{
    while ($fila !== '') {
        $prova = [];

        if (preg_match('/^\[([\w-]+)(?:=(["\']?)([^"\'\]]*)\2)?\]/', $fila, $prova) === 1) {
            $nome = $prova[1];
            $atteso = $prova[3] ?? null;

            if (!isset($attributi[$nome]) || ($atteso !== null && $prova[0] !== '[' . $nome . ']' && $attributi[$nome] !== $atteso)) {
                return false;
            }

            $fila = substr($fila, strlen($prova[0]));

            continue;
        }

        if (str_starts_with($fila, ':not(')) {
            $livello = 0;
            $fine = -1;

            for ($indice = 4; $indice < strlen($fila); $indice++) {
                $livello += $fila[$indice] === '(' ? 1 : ($fila[$indice] === ')' ? -1 : 0);

                if ($livello === 0) {
                    $fine = $indice;

                    break;
                }
            }

            if ($fine < 0) {
                return false;
            }

            foreach (dividiFuori(substr($fila, 5, $fine - 5), ',') as $negata) {
                if (proveDellaRadice(trim($negata), $attributi)) {
                    return false;
                }
            }

            $fila = substr($fila, $fine + 1);

            continue;
        }

        return false;
    }

    return true;
}

/** Il valore con ogni rimando a un token sostituito, come nel browser, usando il ripiego quando il token manca. */
function sostituisciToken(string $valore, array $token, int $profondita = 16): ?string
{
    if ($profondita <= 0) {
        return null;
    }

    $fallito = false;
    $sostituito = preg_replace_callback(
        '/var\(\s*(--[\w-]+)\s*(?:,\s*([^()]*(?:\([^()]*\)[^()]*)*))?\)/',
        static function (array $trovato) use ($token, &$fallito): string {
            if (isset($token[$trovato[1]])) {
                return $token[$trovato[1]];
            }

            if (isset($trovato[2]) && trim($trovato[2]) !== '') {
                return trim($trovato[2]);
            }

            $fallito = true;

            return '';
        },
        $valore
    );

    if ($fallito || !is_string($sostituito)) {
        return null;
    }

    return str_contains($sostituito, 'var(') ? sostituisciToken($sostituito, $token, $profondita - 1) : $sostituito;
}

/**
 * Il colore che un valore del foglio porta nel tema chiesto, oppure null.
 *
 * @param array<string, string> $token
 * @return ?array{r: float, g: float, b: float, a: float, eccesso: float}
 */
function risolviColore(string $valore, array $token, string $schema = 'light'): ?array
{
    $testo = sostituisciToken($valore, $token);

    if ($testo === null) {
        return null;
    }

    return leggiColore(trim($testo), $schema);
}

/** Il colore di un testo senza rimandi, nel tema chiesto. */
function leggiColore(string $testo, string $schema, int $profondita = 12): ?array
{
    if ($profondita <= 0) {
        return null;
    }

    $nominati = ['transparent' => [0, 0, 0, 0.0], 'white' => [1, 1, 1, 1.0], 'black' => [0, 0, 0, 1.0]];
    $minuscolo = strtolower($testo);

    if (isset($nominati[$minuscolo])) {
        [$r, $g, $b, $a] = $nominati[$minuscolo];

        return ['r' => (float) $r, 'g' => (float) $g, 'b' => (float) $b, 'a' => $a, 'eccesso' => 0.0];
    }

    if (str_starts_with($testo, '#')) {
        return coloreDaEsadecimale(substr($testo, 1));
    }

    $chiamata = chiamata($testo);

    if ($chiamata === null) {
        return null;
    }

    return match ($chiamata['nome']) {
        'light-dark' => coloreScelto($chiamata['argomenti'], $schema, $profondita),
        'rgb', 'rgba' => coloreRgb($chiamata['argomenti']),
        'oklch' => coloreOklch($chiamata['argomenti'], $schema, $profondita),
        'color-mix' => coloreMescolato($chiamata['argomenti'], $schema, $profondita),
        default => null,
    };
}

/** La scelta fra chiaro e scuro: il primo argomento nel tema chiaro, il secondo nello scuro. */
function coloreScelto(string $argomenti, string $schema, int $profondita): ?array
{
    $rami = dividiFuori($argomenti, ',');

    if (count($rami) !== 2) {
        return null;
    }

    return leggiColore($rami[$schema === 'dark' ? 1 : 0], $schema, $profondita - 1);
}

/** Un numero o una percentuale come frazione, oppure null. */
function numeroOFrazione(string $testo, float $interoPercento = 1.0): ?float
{
    $testo = trim($testo);

    if (preg_match('/^-?\d*\.?\d+%$/', $testo) === 1) {
        return (float) rtrim($testo, '%') / 100 * $interoPercento;
    }

    if (preg_match('/^-?\d*\.?\d+(deg)?$/', $testo) === 1) {
        return (float) rtrim($testo, 'deg');
    }

    return null;
}

/** Gli argomenti di rgb e rgba, con le virgole o con gli spazi. */
function coloreRgb(string $argomenti): ?array
{
    $alfa = 1.0;
    $parti = dividiFuori($argomenti, '/');

    if (count($parti) === 2) {
        $alfa = numeroOFrazione($parti[1]);
        $argomenti = $parti[0];
    }

    $canali = str_contains($argomenti, ',') ? dividiFuori($argomenti, ',') : dividiFuori($argomenti, ' ');

    if (count($canali) === 4) {
        $alfa = numeroOFrazione(array_pop($canali));
    }

    if (count($canali) !== 3 || $alfa === null) {
        return null;
    }

    $valori = [];

    foreach ($canali as $canale) {
        $valore = numeroOFrazione($canale, 255.0);

        if ($valore === null) {
            return null;
        }

        $valori[] = max(0.0, min(1.0, $valore / 255));
    }

    return ['r' => $valori[0], 'g' => $valori[1], 'b' => $valori[2], 'a' => $alfa, 'eccesso' => 0.0];
}

/** Gli argomenti di oklch, nella forma assoluta e in quella relativa. */
function coloreOklch(string $argomenti, string $schema, int $profondita): ?array
{
    $origine = null;

    if (preg_match('/^from\s+/', $argomenti) === 1) {
        $pezzi = dividiFuori((string) preg_replace('/^from\s+/', '', $argomenti), ' ');
        $origine = leggiColore((string) array_shift($pezzi), $schema, $profondita - 1);

        if ($origine === null) {
            return null;
        }

        $argomenti = implode(' ', $pezzi);
    }

    $alfaTesto = '1';
    $parti = dividiFuori($argomenti, '/');

    if (count($parti) === 2) {
        [$argomenti, $alfaTesto] = $parti;
    }

    $canali = dividiFuori($argomenti, ' ');

    if (count($canali) !== 3) {
        return null;
    }

    $noti = $origine === null ? [] : array_combine(['l', 'c', 'h'], oklchDiColore($origine)) + ['alpha' => $origine['a']];
    $chiarezza = canaleOklch($canali[0], $noti, 1.0);
    $croma = canaleOklch($canali[1], $noti, 0.4);
    $tinta = canaleOklch($canali[2], $noti, 1.0);
    $alfa = canaleOklch($alfaTesto, $noti, 1.0);

    if ($chiarezza === null || $croma === null || $tinta === null || $alfa === null) {
        return null;
    }

    return coloreDaLineare(oklchInLineare($chiarezza, $croma, $tinta), max(0.0, min(1.0, $alfa)));
}

/**
 * Un canale di oklch: numero, percentuale, parola del colore d'origine o calcolo.
 *
 * @param array<string, float> $noti
 */
function canaleOklch(string $testo, array $noti, float $interoPercento): ?float
{
    $testo = trim($testo);

    if ($testo === 'none') {
        return 0.0;
    }

    if (isset($noti[$testo])) {
        return $noti[$testo];
    }

    $chiamata = chiamata($testo);

    if ($chiamata !== null && $chiamata['nome'] === 'calc') {
        return valutaCalcolo($chiamata['argomenti'], $noti);
    }

    return numeroOFrazione($testo, $interoPercento);
}

/**
 * Un calcolo con le quattro operazioni, valutato senza eval.
 *
 * @param array<string, float> $noti
 */
function valutaCalcolo(string $espressione, array $noti): ?float
{
    $espressione = trim($espressione);

    while (preg_match('/\(([^()]*)\)/', $espressione, $interno) === 1) {
        $valore = valutaCalcolo($interno[1], $noti);

        if ($valore === null) {
            return null;
        }

        $espressione = str_replace($interno[0], (string) $valore, $espressione);
    }

    $pezzi = preg_split('/\s+/', $espressione) ?: [];
    $valori = [];
    $operatori = [];

    foreach ($pezzi as $indice => $pezzo) {
        if ($indice % 2 === 1) {
            if (!in_array($pezzo, ['+', '-', '*', '/'], true)) {
                return null;
            }

            $operatori[] = $pezzo;

            continue;
        }

        $valore = isset($noti[$pezzo]) ? $noti[$pezzo] : numeroOFrazione($pezzo);

        if ($valore === null) {
            return null;
        }

        $valori[] = $valore;
    }

    if (count($valori) !== count($operatori) + 1) {
        return null;
    }

    for ($indice = 0; $indice < count($operatori); $indice++) {
        if ($operatori[$indice] !== '*' && $operatori[$indice] !== '/') {
            continue;
        }

        if ($operatori[$indice] === '/' && $valori[$indice + 1] == 0) {
            return null;
        }

        $valori[$indice + 1] = $operatori[$indice] === '*'
            ? $valori[$indice] * $valori[$indice + 1]
            : $valori[$indice] / $valori[$indice + 1];
        $valori[$indice] = null;
    }

    $risultato = 0.0;
    $segno = 1.0;
    $primo = true;

    foreach ($valori as $indice => $valore) {
        if ($valore === null) {
            continue;
        }

        $risultato = $primo ? $valore : $risultato + $segno * $valore;
        $primo = false;
        $segno = ($operatori[$indice] ?? '+') === '-' ? -1.0 : 1.0;
    }

    return $risultato;
}

/** La mescolanza di due colori, in OKLCH o in sRGB, con le percentuali normalizzate. */
function coloreMescolato(string $argomenti, string $schema, int $profondita): ?array
{
    $parti = dividiFuori($argomenti, ',');

    if (count($parti) !== 3 || preg_match('/^in\s+(oklch|oklab|srgb)$/i', $parti[0], $spazio) !== 1) {
        return null;
    }

    $componenti = [];

    foreach ([$parti[1], $parti[2]] as $parte) {
        $pezzi = dividiFuori($parte, ' ');
        $peso = null;

        if (count($pezzi) === 2 && str_ends_with($pezzi[1], '%')) {
            $peso = numeroOFrazione(array_pop($pezzi));
        }

        $colore = leggiColore(implode(' ', $pezzi), $schema, $profondita - 1);

        if ($colore === null) {
            return null;
        }

        $componenti[] = ['colore' => $colore, 'peso' => $peso];
    }

    $primo = $componenti[0]['peso'] ?? (1 - ($componenti[1]['peso'] ?? 0.5));
    $secondo = $componenti[1]['peso'] ?? (1 - $primo);
    $totale = $primo + $secondo;

    if ($totale <= 0) {
        return null;
    }

    $riduzione = min(1.0, $totale);
    $primo /= $totale;
    $secondo /= $totale;
    [$a1, $a2] = [$componenti[0]['colore']['a'], $componenti[1]['colore']['a']];
    $alfa = $a1 * $primo + $a2 * $secondo;

    if ($alfa <= 0.0) {
        return ['r' => 0.0, 'g' => 0.0, 'b' => 0.0, 'a' => 0.0, 'eccesso' => 0.0];
    }

    $spazioScelto = strtolower($spazio[1]);

    if ($spazioScelto === 'srgb') {
        $misto = ['a' => $alfa * $riduzione, 'eccesso' => 0.0];

        foreach (['r', 'g', 'b'] as $canale) {
            $misto[$canale] = ($componenti[0]['colore'][$canale] * $a1 * $primo + $componenti[1]['colore'][$canale] * $a2 * $secondo) / $alfa;
        }

        return $misto;
    }

    [$l1, $c1, $h1] = oklchDiColore($componenti[0]['colore']);
    [$l2, $c2, $h2] = oklchDiColore($componenti[1]['colore']);

    if ($spazioScelto === 'oklab') {
        $x1 = [$l1, $c1 * cos(deg2rad($h1)), $c1 * sin(deg2rad($h1))];
        $x2 = [$l2, $c2 * cos(deg2rad($h2)), $c2 * sin(deg2rad($h2))];
        $x = [];

        for ($indice = 0; $indice < 3; $indice++) {
            $x[] = ($x1[$indice] * $a1 * $primo + $x2[$indice] * $a2 * $secondo) / $alfa;
        }

        $croma = sqrt($x[1] ** 2 + $x[2] ** 2);
        $tinta = fmod(rad2deg(atan2($x[2], $x[1])) + 360, 360);

        return coloreDaLineare(oklchInLineare($x[0], $croma, $tinta), $alfa * $riduzione);
    }

    if ($a1 <= 0.0) {
        $h1 = $h2;
    } elseif ($a2 <= 0.0) {
        $h2 = $h1;
    }

    if (abs($h2 - $h1) > 180) {
        $h1 += $h1 < $h2 ? 360 : 0;
        $h2 += $h2 < $h1 ? 360 : 0;
    }

    return coloreDaLineare(oklchInLineare(
        ($l1 * $a1 * $primo + $l2 * $a2 * $secondo) / $alfa,
        ($c1 * $a1 * $primo + $c2 * $a2 * $secondo) / $alfa,
        fmod($h1 * $primo + $h2 * $secondo, 360),
    ), $alfa * $riduzione);
}

/**
 * Le coppie del sistema visivo, per ruolo: segno, fondo, soglia, nome e, se serve, le preferenze della radice. Una
 * coppia sotto la soglia della norma è una concessione, con la sua riga nel registro delle deroghe.
 *
 * @return list<array{0: string, 1: string|array, 2: string|array, 3: float, 4: string, 5?: array<string, string>}>
 */
function coppieDesignSystem(): array
{
    $coppie = [];
    $concessioni = CONCESSIONI;

    $soglia = static function (string $schema, string $descrizione, float $norma) use ($concessioni): array {
        $chiave = $schema . ' ' . $descrizione;

        return isset($concessioni[$chiave]) ? [$concessioni[$chiave], $descrizione . ', concessione'] : [$norma, $descrizione];
    };

    $aggiungi = static function (string $schema, string|array $testo, string|array $fondo, float $norma, string $descrizione, array $attributi = []) use (&$coppie, $soglia): void {
        [$minimo, $nome] = $soglia($schema, $descrizione, $norma);
        $coppie[] = [$schema, $testo, $fondo, $minimo, ($schema === 'light' ? 'chiaro' : 'scuro') . ': ' . $nome, $attributi];
    };

    foreach (['light', 'dark'] as $schema) {
        foreach (['--k-bg' => 'sfondo', '--k-surface' => 'superficie', '--k-surface-2' => 'superficie tenue', '--k-surface-3' => 'superficie accesa'] as $fondo => $parola) {
            $aggiungi($schema, '--k-ink', $fondo, SOGLIA_TESTO, 'testo su ' . $parola);
        }

        $aggiungi($schema, '--k-seg-ink', '--k-surface-3', SOGLIA_TESTO, 'scelta non presa su superficie accesa');

        $aggiungi($schema, '--v-tema-ink', '--k-surface-3', SOGLIA_TESTO, 'comando del tema della vetrina su superficie accesa');

        foreach (['--k-bg' => 'sfondo', '--k-surface' => 'superficie', '--k-surface-2' => 'superficie tenue'] as $fondo => $parola) {
            $aggiungi($schema, '--k-ink-2', $fondo, SOGLIA_TESTO, 'testo secondario su ' . $parola);
            $aggiungi($schema, '--k-ink-3', $fondo, SOGLIA_TESTO, 'testo terziario su ' . $parola);
            $aggiungi($schema, '--k-focus', $fondo, SOGLIA_GRAFICA, 'anello di fuoco su ' . $parola);
        }

        $aggiungi($schema, '--k-brand-text', '--k-bg', SOGLIA_TESTO, 'marca come testo su sfondo');
        $aggiungi($schema, '--k-brand-text', '--k-surface', SOGLIA_TESTO, 'marca come testo su superficie');
        $aggiungi($schema, '--k-brand-text', ['sopra' => '--k-brand-soft', 'sotto' => '--k-surface'], SOGLIA_TESTO, 'marca come testo sul fondo tenue della marca');

        $aggiungi($schema, '--k-brand-ink', '--k-brand', SOGLIA_TESTO, 'testo sul pieno della marca');
        $aggiungi($schema, '--k-brand-ink', '--k-brand-hover', SOGLIA_TESTO, 'testo sul pieno della marca al passaggio');
        $aggiungi($schema, '--k-brand-ink', 'oklch(67.3% 0.182 276.935)', SOGLIA_TESTO, 'testo sul riflesso chiaro della scheda madre');
        $aggiungi($schema, ['sopra' => '--k-brand-ink-2', 'sotto' => '--k-brand'], '--k-brand', SOGLIA_TESTO, 'testo secondario sul pieno della marca');
        $aggiungi($schema, '--k-brand', '--k-surface', SOGLIA_GRAFICA, 'segno della marca su superficie');
        $carta = ['sopra' => 'color-mix(in oklch, var(--k-surface) 92%, transparent)', 'sotto' => '--k-bg'];
        $aggiungi($schema, ['sopra' => 'color-mix(in oklch, var(--k-brand) 19%, transparent)', 'sotto' => $carta], $carta, SOGLIA_GRAFICA, 'codice dell\'errore in filigrana sulla carta');
        $aggiungi($schema, '--k-brand', '--k-surface', SOGLIA_TESTO, 'marca come numero di un passo su superficie');

        foreach (['--k-up' => ['--k-up-soft', 'aumento'], '--k-down' => ['--k-down-soft', 'calo'], '--k-danger' => ['--k-danger-soft', 'pericolo']] as $tono => [$tenue, $parola]) {
            $aggiungi($schema, $tono, '--k-surface', SOGLIA_TESTO, $parola . ' come testo su superficie');
            $aggiungi($schema, $tono, ['sopra' => $tenue, 'sotto' => '--k-surface'], SOGLIA_TESTO, $parola . ' come testo sul proprio fondo tenue');
        }

        $aggiungi($schema, '--k-brand-ink', '--k-danger-pieno', SOGLIA_TESTO, 'testo sul comando che cancella');
        $aggiungi($schema, '--k-brand-ink', '--k-danger-pieno-hover', SOGLIA_TESTO, 'testo sul comando che cancella al passaggio');

        foreach (['--k-bg' => 'sfondo', '--k-surface' => 'superficie', '--k-surface-2' => 'superficie tenue'] as $fondo => $parola) {
            $aggiungi($schema, '--k-avviso-testo', $fondo, SOGLIA_TESTO, 'avviso come testo su ' . $parola);
        }

        $aggiungi($schema, ['sopra' => '--k-line-strong', 'sotto' => '--k-surface-2'], '--k-surface', SOGLIA_GRAFICA, 'bordo del campo su superficie');
        $aggiungi($schema, '--k-ink-3', '--k-surface-2', SOGLIA_GRAFICA, 'bordo del campo al passaggio');

        $spento = static fn (string $colore): array => ['sopra' => 'color-mix(in oklch, var(' . $colore . ') 40%, transparent)', 'sotto' => '--k-surface'];
        $aggiungi($schema, $spento('--k-brand-ink'), $spento('--k-brand'), SOGLIA_TESTO, 'testo del comando principale disattivato');
        $aggiungi($schema, $spento('--k-ink'), '--k-surface', SOGLIA_TESTO, 'testo del comando disattivato su superficie');

        foreach (['--tinta-ciano' => 'ciano', '--tinta-viola' => 'viola', '--tinta-ambra' => 'ambra', '--tinta-verde' => 'verde'] as $tinta => $parola) {
            $aggiungi($schema, $tinta, '--k-surface', SOGLIA_GRAFICA, 'tinta ' . $parola . ' su superficie');
        }

        $aggiungi($schema, '--k-skel', '--k-surface', SOGLIA_SEGNAPOSTO, 'segnaposto su superficie');

        foreach (['#FFFFFF' => 'il bianco puro', '#000000' => 'il nero puro'] as $dietro => $parola) {
            $aggiungi($schema, '--k-ink', ['sopra' => '--k-glass-bg', 'sotto' => $dietro], SOGLIA_TESTO, 'testo sul vetro sopra ' . $parola);
            $aggiungi($schema, '--k-ink-2', ['sopra' => '--k-glass-bg', 'sotto' => $dietro], SOGLIA_TESTO, 'testo secondario sul vetro sopra ' . $parola);
            $aggiungi($schema, '--k-focus', ['sopra' => '--k-glass-bg', 'sotto' => $dietro], SOGLIA_GRAFICA, 'anello di fuoco sul vetro sopra ' . $parola);
        }

        foreach (['--k-surface' => 'superficie', '--k-bg' => 'sfondo'] as $fondo => $parola) {
            $aggiungi($schema, '--k-ink', ['sopra' => 'color-mix(in oklab, var(--k-brand) 28%, transparent)', 'sotto' => $fondo], SOGLIA_TESTO, 'testo selezionato su ' . $parola);
        }

        foreach (['--k-bg' => 'sfondo', '--k-surface' => 'superficie', '--k-surface-2' => 'superficie tenue'] as $fondo => $parola) {
            $coppie[] = [$schema, '--k-ink', $fondo, SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo su ' . $parola, ['data-contrast' => 'high']];
            $coppie[] = [$schema, '--k-ink-2', $fondo, SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo secondario su ' . $parola, ['data-contrast' => 'high']];
            $coppie[] = [$schema, '--k-ink-3', $fondo, SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo terziario su ' . $parola, ['data-contrast' => 'high']];
            $coppie[] = [$schema, '--k-brand-text', $fondo, SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: marca come testo su ' . $parola, ['data-contrast' => 'high']];

            foreach (['--k-up' => 'aumento', '--k-down' => 'calo', '--k-danger' => 'pericolo'] as $tono => $nome) {
                $coppie[] = [$schema, $tono, $fondo, SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: ' . $nome . ' come testo su ' . $parola, ['data-contrast' => 'high']];
            }
        }

        $coppie[] = [$schema, '--k-brand-ink', '--k-brand', SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo sul pieno della marca', ['data-contrast' => 'high']];
        $coppie[] = [$schema, ['sopra' => '--k-brand-ink-2', 'sotto' => '--k-brand'], '--k-brand', SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo secondario sul pieno della marca', ['data-contrast' => 'high']];
        $coppie[] = [$schema, '--k-brand-ink', '--k-danger-pieno', SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo sul comando che cancella', ['data-contrast' => 'high']];

        $coppie[] = [$schema, ['sopra' => '--k-line-strong', 'sotto' => '--k-surface-2'], '--k-surface', SOGLIA_GRAFICA, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: bordo del campo su superficie', ['data-contrast' => 'high']];
        $coppie[] = [$schema, '--k-ink', ['sopra' => '--k-glass-bg', 'sotto' => '#000000'], SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo sul vetro sopra il nero puro', ['data-contrast' => 'high']];
        $coppie[] = [$schema, '--k-ink', ['sopra' => '--k-glass-bg', 'sotto' => '#FFFFFF'], SOGLIA_ALTO_CONTRASTO, ($schema === 'light' ? 'chiaro' : 'scuro') . ', contrasto alto: testo sul vetro sopra il bianco puro', ['data-contrast' => 'high']];
    }


    return $coppie;
}

/**
 * Un lato di una coppia risolto: token, esadecimale, espressione o colore traslucido composto su una superficie.
 *
 * @param string|array{sopra: string, sotto: string} $lato
 */
function risolviLato(string|array $lato, array $token, string $schema): ?array
{
    if (is_string($lato)) {
        $espressione = str_starts_with($lato, '--') ? 'var(' . $lato . ')' : $lato;

        return risolviColore($espressione, $token, $schema);
    }

    $sopra = risolviLato($lato['sopra'], $token, $schema);
    $sotto = risolviLato($lato['sotto'], $token, $schema);

    return $sopra === null || $sotto === null ? null : componi($sopra, $sotto);
}

/** Il nome di un lato composto nella riga stampata. */
function nomeLato(string|array $lato): string
{
    return is_string($lato) ? $lato : nomeLato($lato['sopra']) . ' su ' . nomeLato($lato['sotto']);
}

/**
 * Ogni token di colore della radice deve risolversi in tutti e due i temi; si annota quanto sporge dalla gamma.
 *
 * @return array{righe: list<string>, difetti: list<string>, colori: int, fuori: int}
 */
function verificaColori(string $css): array
{
    $righe = [];
    $difetti = [];
    $colori = 0;
    $fuori = 0;

    foreach (['light', 'dark'] as $schema) {
        $token = tokenDellaRadice($css, $schema);

        foreach ($token as $nome => $valore) {
            if (preg_match('/^(oklch|rgb|#|color-mix|light-dark|var\(--brand\))/', ltrim($valore)) !== 1 && preg_match('/oklch\(/', $valore) !== 1) {
                continue;
            }

            if (str_contains($valore, 'gradient(') || preg_match('/\d+px\s+\d/', $valore) === 1) {
                continue;
            }

            $colori++;
            $colore = risolviColore('var(' . $nome . ')', $token, $schema);

            if ($colore === null) {
                $difetti[] = sprintf('%s nel tema %s vale "%s" e non si risolve in un colore', $nome, $schema === 'light' ? 'chiaro' : 'scuro', $valore);

                continue;
            }

            if ($colore['eccesso'] > TOLLERANZA_GAMMA) {
                $fuori++;
                $righe[] = sprintf('%-5s %-22s %s  sporge dalla gamma sRGB di %.4f', $schema, $nome, esadecimale($colore), $colore['eccesso']);
            }
        }
    }

    return ['righe' => $righe, 'difetti' => $difetti, 'colori' => $colori, 'fuori' => $fuori];
}

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$argomenti = array_slice($argv, 1);
$soglia = SOGLIA_TESTO;

foreach ($argomenti as $indice => $argomento) {
    if (str_starts_with($argomento, '--soglia=')) {
        $soglia = (float) substr($argomento, 9);
        unset($argomenti[$indice]);
    }
}

$argomenti = array_values($argomenti);
$fallimenti = 0;
printf("%-9s %-9s %8s %7s %7s  %-8s %s\n", 'testo', 'sfondo', 'rapporto', 'soglia', 'Lc', 'esito', 'descrizione');

if ($argomenti !== []) {
    if (count($argomenti) % 2 !== 0) {
        fwrite(STDERR, "Serve un numero pari di colori.\n");
        exit(2);
    }

    for ($indice = 0; $indice < count($argomenti); $indice += 2) {
        $valore = rapporto($argomenti[$indice], $argomenti[$indice + 1]);
        $esito = $valore >= $soglia ? 'ok' : 'FALLITO';
        $fallimenti += $esito === 'FALLITO' ? 1 : 0;
        printf("%-9s %-9s %8.2f %7.1f %7.0f  %-8s %s\n", $argomenti[$indice], $argomenti[$indice + 1], $valore, $soglia, contrastoPercettivo($argomenti[$indice], $argomenti[$indice + 1]), $esito, 'coppia passata a mano');
    }

    echo "\n";
    printf("Coppie verificate: %d, fallite: %d\n", count($argomenti) / 2, $fallimenti);
    exit($fallimenti > 0 ? 1 : 0);
}

$css = '';

foreach (FOGLI_DEL_SISTEMA as $percorso) {
    if (!is_file(dirname(__DIR__) . '/' . $percorso)) {
        fwrite(STDERR, 'Il foglio di stile non esiste: ' . $percorso . "\n");
        exit(2);
    }

    $css .= (string) file_get_contents(dirname(__DIR__) . '/' . $percorso) . "\n";
}

if (tokenDellaRadice($css) === []) {
    fwrite(STDERR, "Il foglio di stile non ha un blocco di token della radice leggibile.\n");
    exit(2);
}

$coppie = coppieDesignSystem();
$divergenze = [];
$concesse = 0;

foreach ($coppie as $coppia) {
    [$schema, $testo, $fondo, $minimo, $descrizione] = $coppia;
    $token = tokenDellaRadice($css, $schema, $coppia[5] ?? []);
    $coloreTesto = risolviLato($testo, $token, $schema);
    $coloreFondo = risolviLato($fondo, $token, $schema);
    $concesse += str_contains($descrizione, 'concessione') ? 1 : 0;

    if ($coloreTesto === null || $coloreFondo === null) {
        $fallimenti++;
        printf(
            "%-9s %-9s %8s %7.2f %7s  %-8s %s: %s su %s non si risolve dal foglio di stile\n",
            '?',
            '?',
            '-',
            $minimo,
            '-',
            'FALLITO',
            $descrizione,
            nomeLato($testo),
            nomeLato($fondo)
        );

        continue;
    }

    $valore = rapporto($coloreTesto, $coloreFondo);
    $esito = $valore >= $minimo ? 'ok' : 'FALLITO';
    $fallimenti += $esito === 'FALLITO' ? 1 : 0;
    $percettivo = contrastoPercettivo($coloreTesto, $coloreFondo);
    $livello = livelloPercettivo($minimo);

    // La seconda misura non decide: si annota solo dove giudica diversamente.
    if (!str_contains($descrizione, 'concessione') && ($valore >= $minimo) !== (abs($percettivo) >= $livello)) {
        $divergenze[] = sprintf(
            '%s: rapporto %.2f contro %.2f, Lc %.0f contro %.0f',
            $descrizione,
            $valore,
            $minimo,
            abs($percettivo),
            $livello
        );
    }

    printf("%-9s %-9s %8.2f %7.2f %7.0f  %-8s %s\n", esadecimale($coloreTesto), esadecimale($coloreFondo), $valore, $minimo, $percettivo, $esito, $descrizione);
}

$colori = verificaColori($css);

echo "\nI colori del sistema che sporgono dalla gamma sRGB, riportati dentro dal browser:\n";

foreach ($colori['righe'] as $riga) {
    echo $riga, "\n";
}

foreach ($colori['difetti'] as $difetto) {
    echo 'FALLITO ', $difetto, "\n";
}

if ($divergenze !== []) {
    echo "\nDove la seconda metrica giudica diversamente dal rapporto, che resta quello che decide:\n";

    foreach ($divergenze as $divergenza) {
        echo '  ', $divergenza, "\n";
    }
}

echo "\n";
printf("Coppie verificate: %d, delle quali concesse alla resa visiva: %d, fallite: %d, divergenze fra le due metriche: %d\n", count($coppie), $concesse, $fallimenti, count($divergenze));
printf("Colori del sistema verificati: %d, che sporgono dalla gamma sRGB: %d, difetti: %d\n", $colori['colori'], $colori['fuori'], count($colori['difetti']));
exit($fallimenti > 0 || $colori['difetti'] !== [] ? 1 : 0);
