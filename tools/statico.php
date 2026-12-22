<?php
declare(strict_types=1);

/**
 * Sei forme che costano poco a scrivere e molto a subire, cercate nel codice del prodotto.
 *
 * Uso, dalla radice del repository:
 *   php tools/statico.php             tutte le regole
 *   php tools/statico.php --elenco    i nomi delle regole, uno per riga
 *   php tools/statico.php fusione     una regola sola
 *
 *   fusione      un oggetto dalla rete versato dentro uno che c'è già
 *   xml          una lettura di XML, con un lettore che sa prendere file e indirizzi nominati
 *   ripetizione  una ripetizione dentro una ripetizione in un'espressione regolare
 *   alternanza   lettura e scrittura del documento alternate dentro un ciclo
 *   deposito     qualcosa di non dichiarato nel deposito del browser
 *   colonne      un'interrogazione che prende tutte le colonne
 *
 * Il perimetro è app-target/. Nessuna regola ha una scappatoia. La terza non vede l'ambiguità che nasce
 * da un'alternativa con rami sovrapponibili.
 *
 * Uscita: 0 nessuna regola violata, 1 almeno una, 2 cartella o regola inesistente.
 */

/** I nomi con cui un lettore di XML entra in un programma, in un elenco chiuso. */
const XML_READERS = [
    'simplexml_load_string',
    'simplexml_load_file',
    'SimpleXMLElement',
    'SimpleXMLIterator',
    'DOMDocument',
    'DOMXPath',
    'DOMImplementation',
    'XMLReader',
    'XMLWriter',
    'xml_parser_create',
    'xml_parser_create_ns',
    'libxml_disable_entity_loader',
    'libxml_set_external_entity_loader',
    'XSLTProcessor',
    'SoapClient',
    'SoapServer',
];

/** Gli stessi, dalla parte del browser. */
const XML_READERS_SCRIPT = [
    'DOMParser',
    'XSLTProcessor',
    'responseXML',
];

/** Le forme con cui un oggetto si versa in un altro: si negano tutte, perché la provenienza si perde per strada. */
const MERGE_FORMS = [
    'Object.assign',
    'Object.setPrototypeOf',
    '__proto__',
    'jQuery.extend',
    '$.extend',
];

/** Le proprietà e i metodi che costringono il browser a ricalcolare la disposizione. */
const LAYOUT_READS = [
    'offsetWidth',
    'offsetHeight',
    'offsetTop',
    'offsetLeft',
    'offsetParent',
    'clientWidth',
    'clientHeight',
    'clientTop',
    'clientLeft',
    'scrollWidth',
    'scrollHeight',
    'scrollTop',
    'scrollLeft',
    'getBoundingClientRect',
    'getClientRects',
    'getComputedStyle',
    'innerText',
];

/** Le forme che sporcano la disposizione e obbligano a rifare il conto. */
const LAYOUT_WRITES = [
    '.style.',
    '.style[',
    '.className',
    'classList.add',
    'classList.remove',
    'classList.toggle',
    'setAttribute(',
    'removeAttribute(',
    '.innerHTML',
    '.textContent',
    '.innerText',
    'appendChild(',
    'insertBefore(',
    'removeChild(',
    'insertAdjacentHTML(',
    'replaceChildren(',
];

/** Tutte le chiavi che il deposito del browser può portare, con il loro contenuto: l'elenco è totale. */
const STORAGE_KEYS = [
    'wf.beacon' => 'l\'istante dell\'ultimo rilievo di prestazione mandato da questa scheda, per non mandarne due di seguito',
    'wf.degraded' => 'se questa scheda ha spento gli effetti costosi perché lo scorrimento non reggeva, per non rifare la misura a ogni pagina',
    'wf.degradations' => 'quanti spegnimenti questa scheda deve ancora consegnare con il rilievo, un numero e nient\'altro',
    'wf.holder' => 'una sigla che dice se la scheda è ancora della stessa persona, senza dire chi è: quando cambia, la scheda dimentica tutto il resto',
    'wf.gone' => 'la parola con cui una scheda dice alle altre che la sessione non c\'è più, e l\'istante in cui l\'ha detta, dove il canale fra documenti non esiste; niente di chi guardava',
    'wf.install.opens' => 'quante volte questo dispositivo ha aperto il prodotto, fino alla soglia oltre la quale l\'invito a installare può comparire; un numero e nient\'altro',
    'wf.install.used' => 'se da questo dispositivo è stato salvato qualcosa, che è il gesto dopo il quale l\'invito a installare ha senso; niente di quello che è stato salvato',
    'wf.install.settled' => 'se l\'invito a installare è già stato accolto o rifiutato su questo dispositivo, perché un rifiuto vale per sempre e una proposta si fa una volta',
    'wf.install.counted' => 'se questa sessione della scheda è già stata contata fra le aperture, per non contarne una per pagina',
    'wf.keys.off' => 'se su questo dispositivo le scorciatoie di un tasto solo sono spente, una scelta e nient\'altro',
    'wf.draft.*' => 'la bozza di un modulo lungo, sotto il prefisso seguito da pagina e modulo: i campi scritti tranne password, campi nascosti e file, finché l\'invio non parte; vive nella sola scheda',
    'wf-import-kept' => 'il file di movimenti guardato in prova, per non sceglierlo di nuovo quando lo si applica; la pagina lo toglie appena lo riprende, e vive nella sola scheda',
    'wf-palette-recent' => 'le ultime sezioni aperte dal pannello dei comandi, per metterle in cima; vive nella sola scheda',
];

/** Le parole che, nel nome di un dato depositato, dicono che è di una persona. */
const PERSONAL_NAMES = [
    'email',
    'mail',
    'password',
    'passphrase',
    'secret',
    'token',
    'session',
    'cookie',
    'name',
    'surname',
    'account',
    'balance',
    'amount',
    'cents',
    'iban',
    'phone',
    'address',
    'birth',
    'user',
    'identity',
];

/**
 * Il testo di uno script con stringhe, commenti ed espressioni regolari coperti da spazi della stessa lunghezza,
 * così scostamenti e righe restano validi.
 *
 * @return array{masked: string, patterns: list<array{0: string, 1: int}>}
 */
function maskScript(string $source): array
{
    $length = strlen($source);
    $masked = '';
    $patterns = [];
    $i = 0;
    $previous = '';

    while ($i < $length) {
        $char = $source[$i];
        $next = $i + 1 < $length ? $source[$i + 1] : '';

        if ($char === '/' && $next === '/') {
            $end = strpos($source, "\n", $i);
            $end = $end === false ? $length : $end;
            $masked .= str_repeat(' ', $end - $i);
            $i = $end;

            continue;
        }

        if ($char === '/' && $next === '*') {
            $end = strpos($source, '*/', $i + 2);
            $end = $end === false ? $length : $end + 2;
            $masked .= preg_replace('~[^\n]~', ' ', substr($source, $i, $end - $i));
            $i = $end;

            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $j = $i + 1;

            while ($j < $length) {
                if ($source[$j] === '\\') {
                    $j += 2;

                    continue;
                }

                if ($source[$j] === $char) {
                    break;
                }

                $j++;
            }

            $j = min($j + 1, $length);
            $masked .= $char . preg_replace('~[^\n]~', ' ', substr($source, $i + 1, max($j - $i - 2, 0))) . $char;
            $i = $j;
            $previous = 'valore';

            continue;
        }

        if ($char === '/' && $previous !== 'valore') {
            $j = $i + 1;
            $inClass = false;

            while ($j < $length && $source[$j] !== "\n") {
                if ($source[$j] === '\\') {
                    $j += 2;

                    continue;
                }

                if ($source[$j] === '[') {
                    $inClass = true;
                } elseif ($source[$j] === ']') {
                    $inClass = false;
                } elseif ($source[$j] === '/' && !$inClass) {
                    break;
                }

                $j++;
            }

            if ($j < $length && $source[$j] === '/') {
                $patterns[] = [substr($source, $i + 1, $j - $i - 1), $i];
                $masked .= str_repeat(' ', $j - $i + 1);
                $i = $j + 1;
                $previous = 'valore';

                continue;
            }
        }

        $masked .= $char;

        if (!preg_match('~\s~', $char)) {
            $previous = preg_match('~[\w)\]$]~', $char) === 1 ? 'valore' : 'apertura';
        }

        $i++;
    }

    return ['masked' => $masked, 'patterns' => $patterns];
}

/** Il numero di riga a cui uno scostamento corrisponde. */
function lineAt(string $source, int $offset): int
{
    return substr_count(substr($source, 0, $offset), "\n") + 1;
}

/** Il corpo di una stringa che ha la forma di un modello, riconosciuta dalla forma e non dalla chiamata, oppure null. */
function patternBody(string $literal): ?string
{
    if (strlen($literal) < 3) {
        return null;
    }

    $opening = $literal[0];
    $pairs = ['(' => ')', '{' => '}', '[' => ']', '<' => '>'];
    $closing = $pairs[$opening] ?? $opening;

    if (preg_match('~[\\w\\s]~', $opening) === 1) {
        return null;
    }

    $end = strrpos($literal, $closing);

    if ($end === false || $end === 0) {
        return null;
    }

    if (preg_match('~^[imsxuADSUXJn]*$~', substr($literal, $end + 1)) !== 1) {
        return null;
    }

    return substr($literal, 1, $end - 1);
}

/**
 * L'insieme dei caratteri che un atomo di modello accetta.
 *
 * @return array<int, true>
 */
function characterSet(string $atom, bool $negated = false): array
{
    $set = [];
    $length = strlen($atom);

    for ($i = 0; $i < $length; $i++) {
        $char = $atom[$i];

        if ($char === '\\' && $i + 1 < $length) {
            $escaped = $atom[++$i];
            $shorthand = [
                'd' => '0123456789',
                'w' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_',
                's' => " \t\n\r\v\f",
            ];
            $lower = strtolower($escaped);

            if (isset($shorthand[$lower])) {
                $members = $shorthand[$lower];

                if ($escaped !== $lower) {
                    for ($byte = 0; $byte < 256; $byte++) {
                        if (!str_contains($members, chr($byte))) {
                            $set[$byte] = true;
                        }
                    }

                    continue;
                }

                foreach (str_split($members) as $member) {
                    $set[ord($member)] = true;
                }

                continue;
            }

            $literals = ['n' => "\n", 'r' => "\r", 't' => "\t", 'f' => "\f", 'v' => "\v"];
            $set[ord($literals[$escaped] ?? $escaped)] = true;

            continue;
        }

        if ($i + 2 < $length && $atom[$i + 1] === '-' && $atom[$i + 2] !== ']') {
            for ($byte = ord($char); $byte <= ord($atom[$i + 2]); $byte++) {
                $set[$byte] = true;
            }

            $i += 2;

            continue;
        }

        $set[ord($char)] = true;
    }

    if (!$negated) {
        return $set;
    }

    $complement = [];

    for ($byte = 0; $byte < 256; $byte++) {
        if (!isset($set[$byte])) {
            $complement[$byte] = true;
        }
    }

    return $complement;
}

/**
 * Gli atomi del corpo di un gruppo con i loro quantificatori, oppure null se il corpo porta forme non modellate.
 *
 * @return list<array{set: array<int, true>, optional: bool, repeating: bool}>|null
 */
function patternAtoms(string $body): ?array
{
    $atoms = [];
    $length = strlen($body);
    $i = 0;

    while ($i < $length) {
        $char = $body[$i];

        if ($char === '(' || $char === ')' || $char === '|' || $char === '^' || $char === '$') {
            return null;
        }

        if ($char === '[') {
            $j = $i + 1;
            $negated = $j < $length && $body[$j] === '^';
            $j += $negated ? 1 : 0;
            $start = $j;

            if ($j < $length && $body[$j] === ']') {
                $j++;
            }

            while ($j < $length && $body[$j] !== ']') {
                $j += $body[$j] === '\\' ? 2 : 1;
            }

            if ($j >= $length) {
                return null;
            }

            $set = characterSet(substr($body, $start, $j - $start), $negated);
            $i = $j + 1;
        } elseif ($char === '.') {
            $set = characterSet("\n", true);
            $i++;
        } elseif ($char === '\\') {
            if ($i + 1 >= $length) {
                return null;
            }

            if (preg_match('~^[0-9bBAZzGQEKpPX]$~', $body[$i + 1]) === 1) {
                return null;
            }

            $set = characterSet(substr($body, $i, 2));
            $i += 2;
        } else {
            $set = characterSet($char);
            $i++;
        }

        $optional = false;
        $repeating = false;

        if ($i < $length && ($body[$i] === '?' || $body[$i] === '*' || $body[$i] === '+')) {
            $optional = $body[$i] !== '+';
            $repeating = $body[$i] !== '?';
            $i++;
        } elseif ($i < $length && $body[$i] === '{' && preg_match('~^\{(\d*),?(\d*)\}~', substr($body, $i), $bounds) === 1) {
            $least = $bounds[1] === '' ? 0 : (int) $bounds[1];
            $most = str_contains($bounds[0], ',') ? ($bounds[2] === '' ? null : (int) $bounds[2]) : $least;
            $optional = $least === 0;
            $repeating = $most === null || $most > 1;
            $i += strlen($bounds[0]);
        }

        if ($i < $length && ($body[$i] === '?' || $body[$i] === '+')) {
            $repeating = $repeating && $body[$i] === '?';
            $i++;
        }

        $atoms[] = ['set' => $set, 'optional' => $optional, 'repeating' => $repeating];
    }

    return $atoms;
}

/** Se un gruppo che si ripete accetta lo stesso ingresso in più modi; un gruppo che accetta il vuoto lo è sempre. */
function ambiguousGroup(string $body): bool
{
    $atoms = patternAtoms($body);

    if ($atoms === null || $atoms === []) {
        return true;
    }

    $first = [];

    foreach ($atoms as $atom) {
        $first += $atom['set'];

        if (!$atom['optional']) {
            break;
        }
    }

    $last = [];
    $empty = true;

    foreach (array_reverse($atoms) as $atom) {
        if ($atom['repeating']) {
            $last += $atom['set'];
        }

        if (!$atom['optional']) {
            $empty = false;

            break;
        }
    }

    return $empty || array_intersect_key($first, $last) !== [];
}

/** Se un'espressione regolare porta un gruppo quantificato con dentro un altro quantificatore. */
function nestedRepetition(string $pattern): ?string
{
    $length = strlen($pattern);
    $opens = [];

    for ($i = 0; $i < $length; $i++) {
        $char = $pattern[$i];

        if ($char === '\\') {
            $i++;

            continue;
        }

        if ($char === '[') {
            while ($i < $length && $pattern[$i] !== ']') {
                $i += $pattern[$i] === '\\' ? 2 : 1;
            }

            continue;
        }

        if ($char === '(') {
            $opens[] = ['start' => $i, 'quantified' => false];

            continue;
        }

        if ($char === '+' || $char === '*' || ($char === '{' && preg_match('~^\{\d+,\d*\}~', substr($pattern, $i)) === 1)) {
            if ($opens !== []) {
                $opens[count($opens) - 1]['quantified'] = true;
            }

            continue;
        }

        if ($char === ')') {
            $group = array_pop($opens);

            if ($group === null) {
                continue;
            }

            $after = $i + 1 < $length ? $pattern[$i + 1] : '';
            $repeated = $after === '+' || $after === '*'
                || ($after === '{' && preg_match('~^\{\d+,\d*\}~', substr($pattern, $i + 1)) === 1);

            if ($repeated && $group['quantified']) {
                $body = substr($pattern, $group['start'] + 1, $i - $group['start'] - 1);
                $body = preg_replace('~^\?(:|<[A-Za-z_]\w*>|P<[A-Za-z_]\w*>|\'[A-Za-z_]\w*\')~', '', $body) ?? $body;

                if (ambiguousGroup($body)) {
                    return substr($pattern, $group['start'], $i - $group['start'] + 2);
                }
            }

            if ($repeated && $opens !== []) {
                $opens[count($opens) - 1]['quantified'] = true;
            }
        }
    }

    return null;
}

/**
 * I file del perimetro, per estensione.
 *
 * @return list<string>
 */
function filesIn(string $app, array $extensions): array
{
    $found = [];
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS));

    foreach ($walk as $entry) {
        if ($entry->isFile() && in_array(strtolower($entry->getExtension()), $extensions, true)) {
            $found[] = $entry->getPathname();
        }
    }

    sort($found);

    return $found;
}

/** Il percorso relativo alla cartella dell'applicazione. */
function shortPath(string $app, string $path): string
{
    return substr($path, strlen($app) + 1);
}

/**
 * I corpi dei cicli di uno script, delimitati contando le graffe sul testo coperto.
 *
 * @return list<array{0: int, 1: int, 2: string}>
 */
function loopBodies(string $masked): array
{
    $bodies = [];
    $pattern = '~\b(for|while)\s*\(|\bdo\s*\{|\.(forEach|map|filter|some|every|reduce|reduceRight|flatMap)\s*\(~';

    if (preg_match_all($pattern, $masked, $matches, PREG_OFFSET_CAPTURE) === 0) {
        return [];
    }

    foreach ($matches[0] as [$text, $offset]) {
        $name = trim($text, ' .({');
        $name = preg_replace('~\s*\($~', '', $name) ?? $name;
        $brace = strpos($masked, '{', $offset);

        if ($brace === false) {
            continue;
        }

        $depth = 0;
        $length = strlen($masked);

        for ($i = $brace; $i < $length; $i++) {
            if ($masked[$i] === '{') {
                $depth++;
            } elseif ($masked[$i] === '}') {
                $depth--;

                if ($depth === 0) {
                    $bodies[] = [$brace, $i, $name];

                    break;
                }
            }
        }
    }

    return $bodies;
}

/** Un oggetto che arriva dalla rete versato dentro uno che c'è già. */
function ruleMerge(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['js']) as $path) {
        $examined++;
        $source = (string) file_get_contents($path);
        $masked = maskScript($source)['masked'];
        $short = shortPath($app, $path);

        foreach (MERGE_FORMS as $form) {
            $at = 0;

            while (($at = strpos($masked, $form, $at)) !== false) {
                $findings[] = sprintf('%s:%d versa un oggetto dentro un altro con %s', $short, lineAt($source, $at), $form);
                $at += strlen($form);
            }
        }

        if (preg_match_all('~\{[^{}]*\}~', $masked, $braces, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($braces[0] as [$block, $offset]) {
                if (preg_match('~\.\.\.\s*[A-Za-z_$][\w$]*~', $block, $spread) !== 1) {
                    continue;
                }

                if (preg_match('~[,:]~', str_replace($spread[0], '', $block)) === 1) {
                    $findings[] = sprintf('%s:%d diffonde un oggetto dentro uno che porta già altro', $short, lineAt($source, $offset));
                }
            }
        }

        foreach (loopBodies($masked) as [$start, $end]) {
            $body = substr($masked, $start, $end - $start + 1);

            if (preg_match('~([A-Za-z_$][\w$]*)\s*\[\s*([A-Za-z_$][\w$]*)\s*\]\s*=\s*[A-Za-z_$][\w$]*\s*\[\s*\2\s*\]~', $body) === 1) {
                $findings[] = sprintf('%s:%d copia dentro un ciclo le chiavi di un oggetto dentro un altro', $short, lineAt($source, $start));
            }
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('file di script esaminati: %d', $examined)];
}

/** Una lettura di XML. */
function ruleXml(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['php']) as $path) {
        $examined++;
        $short = shortPath($app, $path);
        $tokens = @token_get_all((string) file_get_contents($path));
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (!is_array($token) || !in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            $name = ltrim($token[1], '\\');

            if (!in_array($name, XML_READERS, true)) {
                continue;
            }

            $j = $i - 1;

            while ($j >= 0 && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $j--;
            }

            if ($j >= 0 && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_OBJECT_OPERATOR, T_FUNCTION], true)) {
                continue;
            }

            $findings[] = sprintf('%s:%d legge XML con %s', $short, $token[2], $name);
        }
    }

    foreach (filesIn($app, ['js']) as $path) {
        $examined++;
        $source = (string) file_get_contents($path);
        $masked = maskScript($source)['masked'];
        $short = shortPath($app, $path);

        foreach (XML_READERS_SCRIPT as $reader) {
            $at = 0;

            while (($at = strpos($masked, $reader, $at)) !== false) {
                $findings[] = sprintf('%s:%d legge XML con %s', $short, lineAt($source, $at), $reader);
                $at += strlen($reader);
            }
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('file esaminati: %d', $examined)];
}

/** Una ripetizione dentro una ripetizione, in una espressione regolare. */
function ruleRepetition(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['php']) as $path) {
        $short = shortPath($app, $path);
        $tokens = @token_get_all((string) file_get_contents($path));

        foreach ($tokens as $token) {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $body = patternBody((string) substr($token[1], 1, -1));

            if ($body === null) {
                continue;
            }

            $examined++;
            $nested = nestedRepetition($body);

            if ($nested !== null) {
                $findings[] = sprintf('%s:%d ripete quello che già ripete: %s', $short, $token[2], $nested);
            }
        }
    }

    foreach (filesIn($app, ['js']) as $path) {
        $source = (string) file_get_contents($path);
        $short = shortPath($app, $path);
        $read = maskScript($source);

        foreach ($read['patterns'] as [$pattern, $offset]) {
            $examined++;
            $nested = nestedRepetition($pattern);

            if ($nested !== null) {
                $findings[] = sprintf('%s:%d ripete quello che già ripete: %s', $short, lineAt($source, $offset), $nested);
            }
        }

        if (preg_match_all('~new\s+RegExp\s*\(\s*([\'"])(.*?)\1~', $read['masked'], $built, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($built as $match) {
                $examined++;
                $body = substr($source, $match[2][1], strlen($match[2][0]));
                $nested = nestedRepetition($body);

                if ($nested !== null) {
                    $findings[] = sprintf('%s:%d ripete quello che già ripete: %s', $short, lineAt($source, $match[0][1]), $nested);
                }
            }
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('espressioni esaminate: %d', $examined)];
}

/** Lettura e scrittura del documento alternate dentro un ciclo. */
function ruleAlternation(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['js']) as $path) {
        $source = (string) file_get_contents($path);
        $masked = maskScript($source)['masked'];
        $short = shortPath($app, $path);

        foreach (loopBodies($masked) as [$start, $end, $name]) {
            $examined++;
            $body = substr($masked, $start, $end - $start + 1);
            $read = null;
            $write = null;

            foreach (LAYOUT_READS as $candidate) {
                if (str_contains($body, $candidate)) {
                    $read = $candidate;

                    break;
                }
            }

            if ($read === null) {
                continue;
            }

            foreach (LAYOUT_WRITES as $candidate) {
                if (str_contains($body, $candidate)) {
                    $write = $candidate;

                    break;
                }
            }

            if ($write === null) {
                continue;
            }

            $findings[] = sprintf(
                '%s:%d dentro il ciclo %s legge %s e scrive %s: la disposizione si rifà a ogni giro',
                $short,
                lineAt($source, $start),
                $name,
                $read,
                trim($write, '.('),
            );
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('cicli esaminati: %d', $examined)];
}

/** Un'interrogazione che prende tutte le colonne; COUNT(*) non conta. Si guardano solo le stringhe. */
function ruleTotalSelection(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['php']) as $path) {
        $short = shortPath($app, $path);
        $tokens = @token_get_all((string) file_get_contents($path));

        foreach ($tokens as $token) {
            if (!is_array($token) || !in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }

            $text = $token[1];

            if (stripos($text, 'select') === false) {
                continue;
            }

            $examined++;

            if (preg_match('~\bselect\s+(?:[a-z_][a-z0-9_]*\s*\.\s*)?\*~i', $text) !== 1) {
                continue;
            }

            $findings[] = sprintf('%s:%d chiede tutte le colonne invece di nominare quelle che usa', $short, $token[2]);
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('interrogazioni esaminate: %d', $examined)];
}

/** Qualcosa che nessuno ha dichiarato dentro il deposito del browser. */
function ruleStorage(string $app): array
{
    $findings = [];
    $examined = 0;

    foreach (filesIn($app, ['js', 'mjs']) as $path) {
        $source = (string) file_get_contents($path);
        $read = maskScript($source);
        $masked = $read['masked'];
        $short = shortPath($app, $path);

        $constants = [];

        if (preg_match_all('~\b(?:var|let|const)\s+([A-Za-z_$][\w$]*)\s*=\s*([\'"])~', $masked, $declared, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($declared as $match) {
                $quote = $match[2][0];
                $from = $match[2][1] + 1;
                $to = strpos($source, $quote, $from);

                if ($to !== false) {
                    $constants[$match[1][0]] = substr($source, $from, $to - $from);
                }
            }
        }

        $pattern = '~(localStorage|sessionStorage)\s*\.\s*setItem\s*\(\s*([^,]+),([^;]*?)\)\s*;~';

        if (preg_match_all($pattern, $masked, $writes, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($writes as $match) {
                $examined++;
                $line = lineAt($source, $match[0][1]);
                $rawKey = trim($match[2][0]);
                $key = $constants[$rawKey] ?? null;

                if ($key === null && preg_match('~^([A-Za-z_$][\w$]*)\s*\+~', $rawKey, $prefix) === 1 && isset($constants[$prefix[1]])) {
                    $key = $constants[$prefix[1]] . '*';
                }

                if ($key === null && preg_match('~^[\'"]~', $rawKey) === 1) {
                    $key = substr($source, $match[2][1] + 1, strlen($rawKey) - 2);
                }

                if ($key === null) {
                    $findings[] = sprintf('%s:%d deposita sotto una chiave che non si legge da qui: %s', $short, $line, $rawKey);

                    continue;
                }

                if (!array_key_exists($key, STORAGE_KEYS)) {
                    $findings[] = sprintf('%s:%d deposita sotto la chiave %s, che nessuno ha dichiarato', $short, $line, $key);
                }

                $value = strtolower($match[3][0]);

                foreach (PERSONAL_NAMES as $word) {
                    if (preg_match('~\b' . preg_quote($word, '~') . '~', $value) === 1) {
                        $findings[] = sprintf('%s:%d deposita sotto %s qualcosa che si chiama %s', $short, $line, $key, $word);

                        break;
                    }
                }
            }
        }

        if (preg_match_all('~(localStorage|sessionStorage)\s*\[[^\]]*\]\s*=~', $masked, $indexed, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($indexed as $match) {
                $examined++;
                $findings[] = sprintf('%s:%d deposita per indice, dove la chiave non si legge da qui', $short, lineAt($source, $match[0][1]));
            }
        }
    }

    return ['findings' => $findings, 'summary' => sprintf('depositi esaminati: %d, chiavi dichiarate: %d', $examined, count(STORAGE_KEYS))];
}

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

$root = dirname(__DIR__);
$app = $root . '/app-target';

if (!is_dir($app)) {
    fwrite(STDERR, "La cartella dell'applicazione non esiste: " . $app . "\n");

    exit(2);
}

$rules = [
    'fusione' => ['Un oggetto versato dentro uno che c\'è già', static fn (): array => ruleMerge($app)],
    'xml' => ['Una lettura di XML', static fn (): array => ruleXml($app)],
    'ripetizione' => ['Una ripetizione dentro una ripetizione', static fn (): array => ruleRepetition($app)],
    'alternanza' => ['Lettura e scrittura del documento alternate dentro un ciclo', static fn (): array => ruleAlternation($app)],
    'deposito' => ['Qualcosa che nessuno ha dichiarato nel deposito del browser', static fn (): array => ruleStorage($app)],
    'colonne' => ['Una interrogazione che prende tutte le colonne', static fn (): array => ruleTotalSelection($app)],
];

$argument = $argv[1] ?? null;

if ($argument === '--elenco') {
    foreach ($rules as $name => [$title, $ignored]) {
        printf("%-12s %s\n", $name, $title);
    }

    exit(0);
}

if ($argument !== null && !isset($rules[$argument])) {
    fwrite(STDERR, "Regola sconosciuta: " . $argument . ". I nomi sono in php tools/statico.php --elenco\n");

    exit(2);
}

$chosen = $argument === null ? $rules : [$argument => $rules[$argument]];
$violated = 0;

foreach ($chosen as $name => [$title, $run]) {
    $result = $run();
    $mark = $result['findings'] === [] ? '[ok]     ' : '[VIOLATA]';
    printf("%s %-12s %s%s\n", $mark, $name, $title, $result['summary'] === '' ? '' : ' (' . $result['summary'] . ')');

    foreach ($result['findings'] as $finding) {
        echo '           ' . $finding . "\n";
    }

    if ($result['findings'] !== []) {
        $violated++;
    }
}

echo "\n";

if ($violated > 0) {
    printf("Regole violate: %d.\n", $violated);

    exit(1);
}

printf("Regole rispettate: %d.\n", count($chosen));

exit(0);
