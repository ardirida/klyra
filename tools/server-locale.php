<?php
declare(strict_types=1);

/**
 * Router del server di sviluppo di PHP, che non legge i .htaccess.
 *
 * Uso, dalla radice del repository:
 *   php -S localhost:8080 -t app-target/public tools/server-locale.php
 *   php -S localhost:8081 -t var/pacchetto tools/server-locale.php
 *
 * Serve la cartella che il server dichiara, negando quello che il server vero nega.
 */

$servita = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));

if ($servita === false) {
    http_response_code(500);
    fwrite(STDERR, "La cartella servita non esiste: si passa con -t quella giusta.\n");

    return true;
}

/** Se una cartella nega sé stessa, letto dalla direttiva di primo livello del suo .htaccess. */
function cartellaNegata(string $cartella): bool
{
    $regole = $cartella . '/.htaccess';

    if (!is_file($regole)) {
        return false;
    }

    $profondita = 0;

    foreach (explode("\n", (string) file_get_contents($regole)) as $riga) {
        $riga = trim($riga);

        if (str_starts_with($riga, '</')) {
            $profondita--;

            continue;
        }

        if (str_starts_with($riga, '<')) {
            $profondita++;

            continue;
        }

        if ($profondita === 0 && preg_match('/^Require\s+all\s+denied$/i', $riga) === 1) {
            return true;
        }
    }

    return false;
}

/** Se un nome di file è negato da un blocco del .htaccess della cartella. */
function nomeNegato(string $cartella, string $nome): bool
{
    $regole = $cartella . '/.htaccess';

    if (!is_file($regole)) {
        return false;
    }

    $selettore = null;

    foreach (explode("\n", (string) file_get_contents($regole)) as $riga) {
        $riga = trim($riga);

        if (str_starts_with($riga, '</')) {
            $selettore = null;

            continue;
        }

        if (preg_match('/^<FilesMatch\s+"([^"]*)"\s*>$/i', $riga, $pezzi) === 1) {
            $selettore = $pezzi[1];

            continue;
        }

        if ($selettore !== null
            && preg_match('/^Require\s+all\s+denied$/i', $riga) === 1
            && preg_match('/' . str_replace('/', '\/', $selettore) . '/', $nome) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Le intestazioni che il web server aggiunge alle risposte statiche della vetrina, lette dalla sua configurazione.
 *
 * @return list<array{0: string, 1: string}>
 */
function intestazioniDellaVetrina(string $servita): array
{
    $candidati = [
        dirname($servita) . '/deploy/nginx/landing.conf',
        dirname(__DIR__) . '/app-target/deploy/nginx/landing.conf',
    ];

    foreach ($candidati as $file) {
        if (!is_file($file)) {
            continue;
        }

        $trovate = [];

        foreach (explode("\n", (string) file_get_contents($file)) as $riga) {
            if (preg_match('/^add_header\s+(\S+)\s+(["\'])(.*)\2(\s+always)?;$/', trim($riga), $pezzi) === 1) {
                $trovate[] = [$pezzi[1], $pezzi[3]];
            }
        }

        return $trovate;
    }

    return [];
}

/** I tipi che la vetrina serve, per estensione; un tipo sconosciuto esce come flusso di byte. */
const TIPI_VETRINA = [
    'html' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8',
    'mjs' => 'text/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'webmanifest' => 'application/manifest+json; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8',
    'xml' => 'application/xml; charset=utf-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'ico' => 'image/x-icon',
    'woff2' => 'font/woff2',
];

/** Serve un file della vetrina con il proprio tipo e le proprie intestazioni. */
function serviDallaVetrina(string $file, string $servita): void
{
    foreach (intestazioniDellaVetrina($servita) as [$nome, $valore]) {
        header($nome . ': ' . $valore);
    }

    $estensione = strtolower(pathinfo($file, PATHINFO_EXTENSION));

    header('Content-Type: ' . (TIPI_VETRINA[$estensione] ?? 'application/octet-stream'));

    $contenuto = (string) file_get_contents($file);
    $accettate = strtolower((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));

    if (str_contains($accettate, 'gzip')) {
        $compresso = gzencode($contenuto, 9);

        if (is_string($compresso) && strlen($compresso) < strlen($contenuto) * 0.95) {
            header('Content-Encoding: gzip');
            header('Vary: Accept-Encoding');
            $contenuto = $compresso;
        }
    }

    header('Content-Length: ' . (string) strlen($contenuto));

    echo $contenuto;
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '/';

/* Vetrina alla radice e applicazione nella cartella del suo segmento: il primo segmento decide. */
$vetrinaAllaRadice = is_file($servita . '/index.html') && !is_file($servita . '/index.php');

if ($path === '/' && $vetrinaAllaRadice) {
    serviDallaVetrina($servita . '/index.html', $servita);

    return true;
}

/* Il segnale della misura lo chiude il router, con le regole del comando che lo legge; senza quel comando non si raccoglie. */
$misura = __DIR__ . '/segnale.php';

if ($vetrinaAllaRadice && is_file($misura)) {
    require_once $misura;

    if ($path === Signal::PERCORSO) {
        $evento = Signal::event((string) ($_GET['e'] ?? ''));

        if ($evento !== null) {
            $registro = dirname(__DIR__) . '/' . Signal::REGISTRO_LOCALE;

            if (!is_dir(dirname($registro))) {
                mkdir(dirname($registro), 0o755, true);
            }

            file_put_contents(
                $registro,
                Signal::line(
                    date('c'),
                    Signal::client((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                    $evento,
                    Signal::value((string) ($_GET['v'] ?? '')),
                ) . "\n",
                FILE_APPEND,
            );
        }

        header('Cache-Control: no-store');
        http_response_code(204);

        return true;
    }
}

/* Quale superficie risponde si decide prima di ogni regola, leggendo il disco. */
$primo = explode('/', ltrim($path, '/'), 2)[0];
$sotto = $primo === '' ? false : realpath($servita . '/' . $primo);
$applicazione = $sotto !== false && is_dir($sotto) && is_file($sotto . '/index.php') ? $sotto : null;

/* Le forme non canoniche di un indirizzo della vetrina rispondono con una redirezione permanente, come sul server. */
if ($vetrinaAllaRadice && $applicazione === null && $path !== '/') {
    $canonico = null;

    if (str_ends_with($path, '/index.html')) {
        $canonico = substr($path, 0, -strlen('index.html'));
    } elseif (str_ends_with($path, '.html')) {
        $canonico = substr($path, 0, -strlen('.html'));
    } elseif (str_ends_with($path, '/')) {
        $canonico = rtrim($path, '/');
    }

    if ($canonico !== null && $canonico !== '') {
        $domanda = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);

        header('Location: ' . $canonico . ($domanda === '' ? '' : '?' . $domanda), true, 301);

        return true;
    }
}

/* La pagina che installa va eseguita e non consegnata; cancellata, il percorso dà 404. */
if ($path === '/install.php' && is_file($servita . '/install.php')) {
    require $servita . '/install.php';

    return true;
}

/* Nessun altro file PHP è un punto di ingresso, tranne il front controller. */
if (str_ends_with($path, '.php') && $path !== '/' . $primo . '/index.php') {
    http_response_code(404);

    if ($vetrinaAllaRadice && is_file($servita . '/404.html')) {
        serviDallaVetrina($servita . '/404.html', $servita);
    }

    return true;
}

$public = $applicazione ?? $servita;
$path = $applicazione === null ? $path : (string) substr($path, strlen($primo) + 1);

if ($path === '') {
    $path = '/';
}

// Un percorso con un byte nullo passa al front controller, che risponde come a un percorso inesistente.
if ($path !== '/' && !str_contains($path, "\0")) {
    $file = realpath($public . '/' . ltrim($path, '/'));

    // Come sul server, si prova il nome con l'estensione prima di dire che non esiste.
    if ($file === false && $vetrinaAllaRadice) {
        $file = realpath($public . '/' . ltrim($path, '/') . '.html');
    }

    if ($file !== false && is_file($file) && str_starts_with($file, $public . DIRECTORY_SEPARATOR)) {
        // I file col punto davanti e le cartelle negate restano fuori anche qui.
        $cartella = dirname($file);

        while (str_starts_with($cartella, $public)) {
            if (cartellaNegata($cartella) || nomeNegato($cartella, basename($file))) {
                http_response_code(403);

                return true;
            }

            $cartella = dirname($cartella);
        }

        if (str_starts_with(basename($file), '.')) {
            http_response_code(403);

            return true;
        }

        // I file della vetrina escono da qui con le intestazioni del web server; quelli dell'applicazione no.
        if ($applicazione === null) {
            serviDallaVetrina($file, $servita);

            return true;
        }

        return false;
    }
}

// Senza front controller, un percorso che non è un file è un indirizzo inesistente.
if (!is_file($public . '/index.php')) {
    http_response_code(404);

    if (is_file($servita . '/404.html')) {
        serviDallaVetrina($servita . '/404.html', $servita);

        return true;
    }

    foreach (intestazioniDellaVetrina($servita) as [$nome, $valore]) {
        header($nome . ': ' . $valore);
    }

    return true;
}

require $public . '/index.php';

return true;
