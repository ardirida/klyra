<?php
declare(strict_types=1);

/**
 * Confronta l'elenco dei materiali di terzi, con licenza e origine, con i file su disco.
 *
 * Uso, dalla radice del repository:
 *   php tools/licenze.php              confronta l'elenco con i file su disco
 *   php tools/licenze.php --materiali  stampa i file trovati nelle cartelle sorvegliate
 *
 * Si cercano i due errori: un file senza riga e una riga senza file. Cartelle sorvegliate e licenze ammesse stanno
 * nell'elenco, e ogni licenza ammessa deve comparire anche nella specifica. Un materiale composto qui nomina lo strumento
 * che lo produce, e lo strumento deve esistere e nominare quel file. In una copia senza i documenti interni queste due
 * domande non si fanno, e il resoconto lo dice.
 *
 * Esiti: 0 elenco e file corrispondono, 1 divergono, 2 manca un file da leggere.
 */

final class ThirdParty
{
    /** L'elenco dei materiali e il documento con la politica sulle licenze. */
    public const ELENCO = 'LICENZE.md';
    public const POLITICA = 'docs/spec/21-documentazione-e-governance.md';

    /** I titoli delle tre sezioni con le tabelle da leggere. */
    public const SEZIONE_CARTELLE = 'Le cartelle sorvegliate';
    public const SEZIONE_LICENZE = 'Le licenze ammesse';
    public const SEZIONE_MATERIALI = 'I materiali serviti oggi';

    /** Le intestazioni attese di ciascuna tabella, nell'ordine. */
    public const COLONNE_CARTELLE = ['Cartella', 'Che cosa porta'];
    public const COLONNE_LICENZE = ['Licenza', 'Dove è ammessa', 'Perché'];
    public const COLONNE_MATERIALI = ['File', 'Materiale', 'Versione', 'Licenza', 'Origine'];

    /** L'inizio della cella di licenza di un materiale composto qui. */
    public const COMPOSTO = 'composto qui da';

    /** I file che dichiarano i materiali invece di esserlo. */
    public const DICHIARAZIONI = ['MANIFESTO.md', 'IMPRONTE.sha256', 'LICENZE.md', 'sbom.cdx.json'];

    /**
     * Le righe della sola tabella sotto un certo titolo, con il numero di riga.
     *
     * @param list<string> $colonne
     * @return array{0: list<array{celle: list<string>, riga: int}>, 1: bool}
     */
    public static function rowsUnder(string $testo, string $sezione, array $colonne): array
    {
        $righe = [];
        $dentro = false;
        $intestata = false;

        foreach (explode("\n", $testo) as $numero => $riga) {
            if (preg_match('/^#{2,4}\s+(.+?)\s*$/', $riga, $titolo) === 1) {
                $dentro = trim($titolo[1]) === $sezione;

                continue;
            }

            if (!$dentro || !str_starts_with(trim($riga), '|')) {
                continue;
            }

            $celle = array_map('trim', explode('|', trim(trim($riga), '|')));

            if ($celle === [] || preg_match('/^:?-{2,}:?$/', $celle[0]) === 1) {
                continue;
            }

            if ($celle === $colonne) {
                $intestata = true;

                continue;
            }

            $righe[] = ['celle' => $celle, 'riga' => $numero + 1];
        }

        return [$righe, $intestata];
    }

    /** Il primo nome fra apici inversi, oppure la cella ripulita. */
    public static function nameIn(string $cella): string
    {
        if (preg_match('/`([^`]+)`/', $cella, $trovato) === 1) {
            return $trovato[1];
        }

        return trim($cella);
    }

    /**
     * I file di una cartella sorvegliata, sottocartelle comprese, senza i segnaposto del versionamento.
     *
     * @return list<string>
     */
    public static function materialsIn(string $radice, string $cartella): array
    {
        $base = rtrim($radice . '/' . $cartella, '/');

        if (!is_dir($base)) {
            return [];
        }

        $trovati = [];
        $giro = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($giro as $file) {
            if (!$file->isFile() || str_starts_with($file->getFilename(), '.')) {
                continue;
            }

            if (in_array($file->getFilename(), self::DICHIARAZIONI, true)) {
                continue;
            }

            $trovati[] = substr($file->getPathname(), strlen($radice) + 1);
        }

        sort($trovati);

        return $trovati;
    }
}

// Incluso da altri, il file si ferma qui: il confronto con il disco serve solo da riga di comando.
if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$radice = dirname(__DIR__);

// La politica e gli strumenti che compongono viaggiano con i documenti interni, che una copia può non portare.
$interni = is_dir($radice . '/docs/spec');

foreach ($interni ? [ThirdParty::ELENCO, ThirdParty::POLITICA] : [ThirdParty::ELENCO] as $cosa) {
    if (!is_file($radice . '/' . $cosa)) {
        fwrite(STDERR, sprintf("Non esiste: %s\n", $cosa));

        exit(2);
    }
}

$testo = file_get_contents($radice . '/' . ThirdParty::ELENCO);
$politica = $interni ? file_get_contents($radice . '/' . ThirdParty::POLITICA) : '';

if ($testo === false || $politica === false) {
    fwrite(STDERR, "Elenco o politica non leggibili.\n");

    exit(2);
}

$problemi = [];

[$righeCartelle, $intestataCartelle] = ThirdParty::rowsUnder($testo, ThirdParty::SEZIONE_CARTELLE, ThirdParty::COLONNE_CARTELLE);
[$righeLicenze, $intestataLicenze] = ThirdParty::rowsUnder($testo, ThirdParty::SEZIONE_LICENZE, ThirdParty::COLONNE_LICENZE);
[$righeMateriali, $intestataMateriali] = ThirdParty::rowsUnder($testo, ThirdParty::SEZIONE_MATERIALI, ThirdParty::COLONNE_MATERIALI);

$tabelle = [
    ThirdParty::SEZIONE_CARTELLE => [$righeCartelle, $intestataCartelle, ThirdParty::COLONNE_CARTELLE],
    ThirdParty::SEZIONE_LICENZE => [$righeLicenze, $intestataLicenze, ThirdParty::COLONNE_LICENZE],
    ThirdParty::SEZIONE_MATERIALI => [$righeMateriali, $intestataMateriali, ThirdParty::COLONNE_MATERIALI],
];

foreach ($tabelle as $sezione => [$righe, $intestata, $colonne]) {
    if (!$intestata) {
        $problemi[] = sprintf(
            '%s: la sezione "%s" non porta la tabella con le colonne %s',
            ThirdParty::ELENCO,
            $sezione,
            implode(', ', $colonne)
        );
    }

    if ($righe === []) {
        $problemi[] = sprintf('%s: la tabella di "%s" non ha nessuna riga', ThirdParty::ELENCO, $sezione);
    }
}

if ($problemi !== []) {
    foreach ($problemi as $problema) {
        echo $problema, "\n";
    }

    exit(1);
}

// Le cartelle sorvegliate, lette dal documento: una dichiarata e assente è un errore.
$cartelle = [];

foreach ($righeCartelle as $riga) {
    $nome = ThirdParty::nameIn($riga['celle'][0]);
    $dove = sprintf('%s:%d', ThirdParty::ELENCO, $riga['riga']);

    if ($nome === '') {
        $problemi[] = sprintf('%s: la riga non nomina nessuna cartella', $dove);

        continue;
    }

    if (!is_dir($radice . '/' . $nome)) {
        $problemi[] = sprintf('%s: la cartella %s non esiste', $dove, $nome);

        continue;
    }

    if (trim($riga['celle'][1] ?? '') === '') {
        $problemi[] = sprintf('%s: la cartella %s non dice che cosa porta', $dove, $nome);
    }

    $cartelle[] = rtrim($nome, '/') . '/';
}

// Le licenze ammesse, confrontate con la specifica.
$licenze = [];

foreach ($righeLicenze as $riga) {
    $nome = trim($riga['celle'][0]);
    $dove = sprintf('%s:%d', ThirdParty::ELENCO, $riga['riga']);

    if ($nome === '') {
        $problemi[] = sprintf('%s: la riga non nomina nessuna licenza', $dove);

        continue;
    }

    if (isset($licenze[$nome])) {
        $problemi[] = sprintf('%s: la licenza %s è dichiarata due volte', $dove, $nome);

        continue;
    }

    if ($interni && !str_contains($politica, $nome)) {
        $problemi[] = sprintf(
            '%s: la licenza %s non compare in %s, che è la sede della politica',
            $dove,
            $nome,
            ThirdParty::POLITICA
        );
    }

    foreach ([1 => 'dove è ammessa', 2 => 'perché'] as $indice => $cosa) {
        if (trim($riga['celle'][$indice] ?? '') === '') {
            $problemi[] = sprintf('%s: la licenza %s non dichiara %s', $dove, $nome, $cosa);
        }
    }

    $licenze[$nome] = true;
}

// I materiali dichiarati, uno per file.
$dichiarati = [];
$composti = 0;

foreach ($righeMateriali as $riga) {
    $file = ThirdParty::nameIn($riga['celle'][0]);
    $dove = sprintf('%s:%d', ThirdParty::ELENCO, $riga['riga']);

    if ($file === '') {
        $problemi[] = sprintf('%s: la riga non nomina nessun file', $dove);

        continue;
    }

    if (isset($dichiarati[$file])) {
        $problemi[] = sprintf('%s: il file %s ha già la sua riga', $dove, $file);

        continue;
    }

    $dichiarati[$file] = true;
    $dentro = false;

    foreach ($cartelle as $cartella) {
        if (str_starts_with($file, $cartella)) {
            $dentro = true;

            break;
        }
    }

    if (!$dentro) {
        $problemi[] = sprintf(
            '%s: il file %s non sta in nessuna delle cartelle sorvegliate',
            $dove,
            $file
        );
    }

    if (!is_file($radice . '/' . $file)) {
        $problemi[] = sprintf('%s: il file %s non esiste, e la riga lo dichiara servito', $dove, $file);
    }

    foreach ([1 => 'il materiale', 2 => 'la versione', 4 => 'l\'origine'] as $indice => $cosa) {
        if (trim($riga['celle'][$indice] ?? '') === '') {
            $problemi[] = sprintf('%s: %s non dichiara %s', $dove, $file, $cosa);
        }
    }

    $licenza = trim($riga['celle'][3] ?? '');

    if ($licenza === '') {
        $problemi[] = sprintf('%s: %s non dichiara nessuna licenza', $dove, $file);

        continue;
    }

    if (str_starts_with($licenza, ThirdParty::COMPOSTO)) {
        $composti++;

        if (!$interni) {
            continue;
        }

        $strumento = ThirdParty::nameIn(substr($licenza, strlen(ThirdParty::COMPOSTO)));

        if ($strumento === '' || !is_file($radice . '/' . $strumento)) {
            $problemi[] = sprintf(
                '%s: %s dichiara di essere composto da %s, che non esiste',
                $dove,
                $file,
                $strumento === '' ? 'uno strumento senza nome' : $strumento
            );

            continue;
        }

        $sorgente = file_get_contents($radice . '/' . $strumento);

        if ($sorgente === false || !str_contains($sorgente, $file)) {
            $problemi[] = sprintf(
                '%s: %s nomina %s, che non scrive quel file',
                $dove,
                $file,
                $strumento
            );
        }

        continue;
    }

    $ammessa = false;

    foreach (array_keys($licenze) as $nome) {
        if (str_starts_with($licenza, $nome)) {
            $ammessa = true;

            break;
        }
    }

    if (!$ammessa) {
        $problemi[] = sprintf(
            '%s: la licenza "%s" di %s non è fra quelle ammesse, e le ammesse sono %s',
            $dove,
            $licenza,
            $file,
            implode(', ', array_keys($licenze))
        );
    }
}

// I file su disco, il verso che il documento da solo non copre.
$suDisco = [];

foreach ($cartelle as $cartella) {
    foreach (ThirdParty::materialsIn($radice, $cartella) as $file) {
        $suDisco[] = $file;
    }
}

sort($suDisco);

if (in_array('--materiali', $argv, true)) {
    foreach ($suDisco as $file) {
        echo $file, "\n";
    }

    exit(0);
}

foreach ($suDisco as $file) {
    if (!isset($dichiarati[$file])) {
        $problemi[] = sprintf(
            '%s: %s sta fra i materiali e nessuna riga ne dichiara licenza e origine',
            ThirdParty::ELENCO,
            $file
        );
    }
}

if ($problemi !== []) {
    foreach ($problemi as $problema) {
        echo $problema, "\n";
    }

    exit(1);
}

printf(
    "Dichiarazione: %d materiali in %d cartelle sorvegliate, %d licenze ammesse, di terzi %d e composti qui %d.\n",
    count($dichiarati),
    count($cartelle),
    count($licenze),
    count($dichiarati) - $composti,
    $composti
);

if (!$interni) {
    echo "Questa copia non porta i documenti interni: la politica delle licenze e gli strumenti che compongono non si confrontano.\n";
}

exit(0);
