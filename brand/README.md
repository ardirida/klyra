# L'identità, in una sola posizione

Qui vivono il logo, i caratteri, le icone e le sorgenti delle favicon. Nessun server serve questa cartella: quello che arriva a un browser è sempre una copia, e le copie stanno dentro le due radici servite, cioè `app-target/public/` per il prodotto e `landing/public/` per la vetrina.

La ragione di una cartella che nessuno serve è che le due superfici mostrano lo stesso marchio. Due posizioni modificabili diventano due identità diverse alla prima modifica fatta di fretta dalla parte sbagliata, e da quel momento nessuno sa più quale delle due sia quella giusta: non se ne accorge chi guarda una superficie sola, e chi le guarda tutte e due non sa da che parte tornare indietro.

Tre regole tengono ferma la sorgente unica, e la terza è quella che rende vere le prime due.

1. **Un file derivato non si modifica.** Si modifica la sorgente e si rigenera. Vale anche per la correzione di un pixel, e vale soprattutto quando modificare la copia sarebbe più veloce.
2. **Le copie non si versionano.** Nel repository l'identità esiste una volta sola, qui. Le copie che le superfici servono nascono da un comando: nella cartella di lavoro le scrive `php tools/marchio.php --genera`, che si esegue dopo un clone e dopo ogni modifica alla sorgente, e nella cartella che va in servizio le scrive chi compone il rilascio. Il versionamento le ignora, quindi una copia non può divergere dalla sorgente senza che il comando successivo la riscriva, e non può arrivare in un commit.
3. **Un controllo fallisce se una copia è nel posto sbagliato.** `php tools/marchio.php` confronta ogni derivato presente con quello che la sorgente produce oggi, nomina quello che diverge o che manca, e si rifiuta se un derivato risulta tracciato dalla revisione o se il versionamento non lo ignora. Senza quel controllo la regola varrebbe finché qualcuno se ne ricorda, cioè fino alla prima settimana storta.

```
php tools/marchio.php            confronta i derivati con la sorgente
php tools/marchio.php --genera   scrive i derivati dalla sorgente, anche su una cartella appena clonata
php tools/marchio.php --elenco   stampa i percorsi derivati, uno per riga
php tools/marchio.php --legale   stampa le impronte del contenuto dei documenti
```

## Le copie derivate

Copie byte per byte: il file di destinazione è identico alla sorgente e porta lo stesso nome. Una riga per sorgente, con tutte le sue destinazioni, perché la stessa cartella sorgente alimenta posizioni diverse: le favicon vivono alla radice servita per convenzione dei browser, le icone dell'applicazione installata dentro gli asset, e il marchio che il prodotto mette in linea vive accanto al parziale che lo legge, fuori dalla radice servita, perché nessun indirizzo lo chiede come file.

**Una superficie riceve soltanto quello che nomina.** Ogni destinazione di questa tabella è un file che una pagina, un foglio, un manifesto o un parziale della sua superficie chiede per nome. Una copia che nessuno chiede è peso da imprimere, comprimere e tenere allineato in cambio di niente, e per questo la vetrina non riceve il marchio come file, perché lo porta in linea dentro ogni documento, e nessuna delle due superfici riceve il segno da solo, perché il logo si serve intero. Le sorgenti che nessuna superficie serve oggi restano qui con la ragione al posto della destinazione.

| Sorgente | Destinazioni |
| --- | --- |
| `brand/font/instrument-sans-latin-wght-normal.woff2` | `app-target/public/assets/font/instrument-sans-latin-wght-normal.woff2`, `landing/public/assets/font/instrument-sans-latin-wght-normal.woff2` |
| `brand/font/instrument-sans-latin-ext-wght-normal.woff2` | `app-target/public/assets/font/instrument-sans-latin-ext-wght-normal.woff2`, `landing/public/assets/font/instrument-sans-latin-ext-wght-normal.woff2` |
| `brand/font/instrument-serif-latin-400-normal.woff2` | nessuna: il carattere accende le parole dei titoli sempre in corsivo, e nessuna regola delle due superfici chiede il tondo |
| `brand/font/instrument-serif-latin-ext-400-normal.woff2` | nessuna: il carattere accende le parole dei titoli sempre in corsivo, e nessuna regola delle due superfici chiede il tondo |
| `brand/font/instrument-serif-latin-400-italic.woff2` | `app-target/public/assets/font/instrument-serif-latin-400-italic.woff2`, `landing/public/assets/font/instrument-serif-latin-400-italic.woff2` |
| `brand/font/instrument-serif-latin-ext-400-italic.woff2` | `app-target/public/assets/font/instrument-serif-latin-ext-400-italic.woff2`, `landing/public/assets/font/instrument-serif-latin-ext-400-italic.woff2` |
| `brand/font/geist-mono-latin-wght-normal.woff2` | `app-target/public/assets/font/geist-mono-latin-wght-normal.woff2`, `landing/public/assets/font/geist-mono-latin-wght-normal.woff2` |
| `brand/font/geist-mono-latin-ext-wght-normal.woff2` | `app-target/public/assets/font/geist-mono-latin-ext-wght-normal.woff2`, `landing/public/assets/font/geist-mono-latin-ext-wght-normal.woff2` |
| `brand/logo/logo-full.svg` | `app-target/src/View/brand/logo-full.svg` |
| `brand/logo/logo-mark.svg` | nessuna: il logo si serve intero, e il segno da solo è la sorgente da cui la favicon è stata disegnata |
| `brand/logo/logo-on-light.png` | `app-target/public/logo-on-light.png`: serve dove un vettore non entra, cioè nella posta, che lo prende dall'indirizzo dell'installazione; sta fuori dal ramo degli asset perché il suo nome non cambi con il contenuto, e un messaggio già arrivato continui a trovarlo |
| `brand/logo/logo-on-dark.png` | `app-target/public/logo-on-dark.png`: la stessa ragione, per i programmi di posta che mostrano la lettera su fondo scuro |
| `brand/favicon/favicon.svg` | `app-target/public/favicon.svg`, `landing/public/favicon.svg` |
| `brand/favicon/favicon.ico` | `app-target/public/favicon.ico`, `landing/public/favicon.ico` |
| `brand/favicon/apple-touch-icon.png` | `app-target/public/apple-touch-icon.png`, `landing/public/apple-touch-icon.png` |
| `brand/favicon/icon-192.png` | `app-target/public/assets/img/icon-192.png`, `landing/public/icon-192.png` |
| `brand/favicon/icon-512.png` | `app-target/public/assets/img/icon-512.png`, `landing/public/icon-512.png` |
| `brand/favicon/icon-maskable-512.png` | `app-target/public/assets/img/icon-maskable-512.png`, `landing/public/icon-maskable-512.png` |
| `brand/favicon/icon-monochrome.svg` | `app-target/public/assets/img/icon-monochrome.svg` |
| `brand/img/grain.svg` | nessuna: la grana del sistema visivo è un disegno in linea nel foglio di stile, dentro il suo token, e nessuna pagina chiede il file |
| `brand/img/share-card.png` | `app-target/public/assets/img/share-card.png`, `landing/public/assets/img/share-card.png` |
| `app-target/public/.well-known/security.txt` | `landing/public/.well-known/security.txt` |

L'ultima riga non viene da `brand/` e non è fuori posto: di canali di segnalazione ne esiste uno solo per origine, chi lo cerca lo cerca alla radice, e la radice la serve la vetrina. La sorgente resta quella dell'applicazione, che a sua volta la genera dal documento in cui il canale e la sua scadenza sono dichiarati per esteso: due stesure direbbero due indirizzi, e a leggere quello sbagliato sarebbe proprio chi ha trovato qualcosa.

Il marchio intero ha una destinazione sola ed è dentro `src/`, non dentro la radice servita: il prodotto lo mette in linea in ogni documento leggendolo dal disco, e la vetrina lo mette in linea leggendolo da qui al momento in cui si compone. Le due icone grandi le nomina il manifesto di ciascuna superficie: quello dell'applicazione per l'applicazione installata, quello della vetrina, che si apre nel browser e non si installa, per la scorciatoia sulla schermata iniziale e per i browser che chiedono un'icona più grande della favicon. Nella vetrina stanno alla radice accanto alla favicon, perché il manifesto è un file della radice e la radice non riceve le impronte nel nome.

**Le icone della schermata iniziale sono quadrate e piene.** L'icona di Apple e la variante adattabile del manifesto (`icon-maskable-512.png`) portano il segno alla stessa misura delle altre, su un fondo viola che arriva fino al bordo, senza angoli trasparenti: iOS e Android ritagliano l'icona con la propria forma, e un'icona già arrotondata dentro quel ritaglio lascia agli angoli il fondo che il sistema ci mette sotto, chiaro o scuro. Le due icone del manifesto per gli usi qualunque, `icon-192.png` e `icon-512.png`, restano arrotondate, perché il computer che installa l'applicazione le mostra come sono, senza ritagliarle. La favicon non cambia per la stessa ragione.

L'anteprima di condivisione è la stessa per le due superfici, perché mostra il prodotto.

**Sul server ogni superficie porta la propria copia**, e non è una svista: le due superfici sono due ambiti diversi, e l'applicazione deve funzionare da qualunque sottocartella senza che alla radice ci sia la vetrina. Se chiedesse i caratteri alla radice del dominio, installata da sola sotto un altro segmento resterebbe senza. Il costo è che chi passa dalla vetrina all'applicazione scarica i caratteri una seconda volta, una volta sola, poi conservati per un anno.

**Ogni carattere arriva in due sottoinsiemi**, quello latino e quello latino esteso, e il foglio dichiara a quali lettere serve ciascuno: il browser scarica il secondo solo se la pagina scrive una lettera che il primo non ha, per esempio in un nome.

## I fogli di stile

Non tutto quello che le due superfici dividono è un file che si copia. I valori visivi sono token, e i token vivono nelle sorgenti del sistema visivo dentro `app-target/src/View/style/`: il foglio di ciascuna superficie si compila da quelle sorgenti, e porta le sole regole delle classi che la superficie usa. Una terza stesura dei token scritta per la vetrina sarebbe la posizione modificabile di troppo, e una fetta copiata dal foglio del prodotto porterebbe alla vetrina anche quello che la vetrina non usa.

## Le pagine legali generate

Un'informativa che esiste in due stesure è il modo di averne una falsa senza accorgersene: il registro dei consensi conserva l'impronta del testo che una persona aveva davanti, e due stesure diverse dello stesso documento producono un consenso registrato su un testo che nessuno ha letto.

La sorgente è quindi una sola, ed è quella da cui il prodotto mostra il documento. La vetrina ne serve una versione statica, generata: il testo è lo stesso e cambia la sola cornice, perché la cornice del prodotto presuppone un server che esegue e la vetrina è fatta di file.

| Sorgente | Pagina della vetrina | Che cosa è |
| --- | --- | --- |
| `app-target/src/View/legal/privacy-notice.php` | `landing/public/informativa.html` | L'informativa che si accetta alla registrazione |
| `app-target/src/View/legal/accessibility-statement.php` | `landing/public/accessibilita.html` | La dichiarazione di accessibilità, e come si segnala una barriera |
| `app-target/src/View/legal/terms.php` | `landing/public/condizioni.html` | Le condizioni con cui si usa il servizio |

Il modello della cornice statica è `landing/templates/legal.html`, che è sorgente e non derivato: chi cambia la cornice della vetrina cambia lui e rigenera.

**Il controllo non si accontenta di sapere che il file è stato generato.** Estrae il contenuto dalle due parti, cioè la successione dei titoli e dei paragrafi spogliata dalla cornice, e confronta le due impronte. È la sola forma che risponde alla domanda che conta, cioè se chi legge sulla vetrina e chi legge dentro il prodotto stanno leggendo la stessa cosa.

Le condizioni del servizio stanno nella tabella con la stessa regola delle altre due pagine: la sorgente è una sola, dentro il prodotto, e la vetrina ne serve la versione generata. Il prodotto non le mostra ancora con una rotta propria; quando lo farà, leggerà la stessa sorgente.

## Il documento della vetrina

Il marchio si serve intero e in linea, cioè il vettore dentro il documento e non caricato come immagine, perché il logotipo è disegnato nel colore del testo che gli sta attorno: in linea passa da solo dal chiaro allo scuro, senza una seconda versione da scegliere e senza un lampo al cambio di tema.

Da lì discende che `landing/public/index.html` contiene una copia del vettore, e una copia si rigenera invece di essere corretta a mano. Il documento è quindi un derivato, ma non discende dal solo marchio: discende anche da `landing/templates/index.html`, che è la cornice, da `landing/text/it.php`, che è il catalogo dei suoi testi, e dalle fonti di `landing/text/sources.php`, che sono i comandi da cui i suoi numeri si leggono.

Per questo non sta nelle tabelle qui sopra e non lo scrive `php tools/marchio.php`: lo compone `php tools/vetrina.php --genera`, che il marchio lo legge da questa stessa sorgente. Due comandi che scrivessero lo stesso file lascerebbero vincere l'ultimo eseguito, e nessuno dei due direbbe di averlo fatto.

## Le catture del prodotto

Le immagini che la vetrina mostra del prodotto sono il prodotto: si catturano dal prodotto servito, entrando con un conto dimostrativo, che porta i conti, i movimenti, gli obiettivi, lo scenario e lo storico del riferimento visivo, e non si ridisegnano da nessuna parte. Una vetrina che mostra una interfaccia che non esiste si smaschera in cinque secondi, e una che mostra un conto vuoto dice di un prodotto vuoto.

Qui sotto stanno le sorgenti, cioè le catture a densità doppia, una per schermata, per tema e per taglio. I file che il browser riceve non sono copie di queste: sono ritagli in un altro formato e in un'altra misura, e a produrli non è il comando dell'identità ma quello delle immagini. Lo stesso comando rifà le catture: fa nascere da sé un database di prova con il conto dimostrativo, e lo porta via alla fine.

**Tre tagli e non una misura sola.** Il taglio largo è la schermata da computer; quello medio è la stessa schermata alla larghezza di un tablet, che una cornice di metà pagina mostra leggibile dove la schermata da computer diventerebbe una miniatura; quello alto è la stessa schermata presa dal telefono, che è un'altra composizione e non la stessa immagine rimpicciolita, alta quanto la schermata di telefono più alta che la vetrina mostra, e le cornici più basse la tagliano dal fondo. Un quadro largo ridotto a 320 px non si legge più ed è peso speso per niente, e il telefono è dove la vetrina si guarda.

| Cattura | Schermata del prodotto | Che cosa mostra |
| --- | --- | --- |
| `brand/img/prodotto/quadro-light-largo.png` | il quadro | La schermata iniziale, sul computer, tema chiaro |
| `brand/img/prodotto/quadro-light-medio.png` | il quadro | La schermata iniziale, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/quadro-light-alto.png` | il quadro | La schermata iniziale, sul telefono, tema chiaro |
| `brand/img/prodotto/quadro-dark-largo.png` | il quadro | La schermata iniziale, sul computer, tema scuro |
| `brand/img/prodotto/quadro-dark-medio.png` | il quadro | La schermata iniziale, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/quadro-dark-alto.png` | il quadro | La schermata iniziale, sul telefono, tema scuro |
| `brand/img/prodotto/stima-light-largo.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, sul computer, tema chiaro |
| `brand/img/prodotto/stima-light-medio.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/stima-light-alto.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, sul telefono, tema chiaro |
| `brand/img/prodotto/stima-dark-largo.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, sul computer, tema scuro |
| `brand/img/prodotto/stima-dark-medio.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/stima-dark-alto.png` | il quadro, dalla scheda della proiezione | La proiezione dei prossimi dieci anni con la sua fascia, i conti e le scadenze, sul telefono, tema scuro |
| `brand/img/prodotto/conti-light-largo.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, sul computer, tema chiaro |
| `brand/img/prodotto/conti-light-medio.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/conti-light-alto.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, sul telefono, tema chiaro |
| `brand/img/prodotto/conti-dark-largo.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, sul computer, tema scuro |
| `brand/img/prodotto/conti-dark-medio.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/conti-dark-alto.png` | i conti | L'elenco dei conti, con quanto è disponibile subito e quanto è vincolato, sul telefono, tema scuro |
| `brand/img/prodotto/movimenti-light-largo.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, sul computer, tema chiaro |
| `brand/img/prodotto/movimenti-light-medio.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/movimenti-light-alto.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, sul telefono, tema chiaro |
| `brand/img/prodotto/movimenti-dark-largo.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, sul computer, tema scuro |
| `brand/img/prodotto/movimenti-dark-medio.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/movimenti-dark-alto.png` | le entrate e le uscite | Quanto entra ed esce ogni mese, e le spese ricorrenti, sul telefono, tema scuro |
| `brand/img/prodotto/scenari-light-largo.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, sul computer, tema chiaro |
| `brand/img/prodotto/scenari-light-medio.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/scenari-light-alto.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, sul telefono, tema chiaro |
| `brand/img/prodotto/scenari-dark-largo.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, sul computer, tema scuro |
| `brand/img/prodotto/scenari-dark-medio.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/scenari-dark-alto.png` | il confronto fra scenari, con lo scenario nella seconda colonna | Le due colonne voce per voce, con la differenza, sul telefono, tema scuro |
| `brand/img/prodotto/obiettivi-light-largo.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, sul computer, tema chiaro |
| `brand/img/prodotto/obiettivi-light-medio.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, alla larghezza di un tablet, tema chiaro |
| `brand/img/prodotto/obiettivi-light-alto.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, sul telefono, tema chiaro |
| `brand/img/prodotto/obiettivi-dark-largo.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, sul computer, tema scuro |
| `brand/img/prodotto/obiettivi-dark-medio.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, alla larghezza di un tablet, tema scuro |
| `brand/img/prodotto/obiettivi-dark-alto.png` | gli obiettivi | Gli obiettivi con quanto serve, quanto manca e fra quanto, sul telefono, tema scuro |

**Quando si rifanno.** A ogni cambiamento visibile dell'interfaccia che tocca una di queste schermate. È il costo dichiarato di mostrare il prodotto vero, e non si toglie mostrandone uno finto.

## Che cosa non sta qui

Le icone dell'interfaccia non sono file: sono i simboli del foglio delle icone del prodotto, `app-target/src/View/partials/icons.php`, che ogni pagina porta in linea una volta sola e richiama per riferimento.

Gli script delle due superfici non si dividono: il prodotto ha i suoi e la vetrina i suoi. I fogli di stile nascono dalle stesse sorgenti ma sono due, e ciascuno porta le sole regole della propria superficie: servire alla vetrina le regole che disegnano una tabella di movimenti, o al prodotto quelle che disegnano una pagina di presentazione, costerebbe a ogni caricamento di entrambe.

I testi che una persona legge stanno nel catalogo del prodotto e non qui, con le due eccezioni dichiarate sopra, che sono documenti e non righe di catalogo.
