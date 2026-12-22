# Klyra

[English version](README.md)

Klyra è un'applicazione web personale di previsione patrimoniale. Raccoglie conti, entrate e uscite ricorrenti, obiettivi e finanziamenti, e stima dove può arrivare il patrimonio nei prossimi dieci anni.

È in servizio su [k-lyra.it](https://k-lyra.it). Le iscrizioni pubbliche sono chiuse.

Nel codice dell'applicazione i nomi sono in inglese; i commenti e l'interfaccia sono in italiano. Ogni file PHP comincia dicendo a che cosa serve, e ogni funzione ha sopra una frase che la spiega.

## Come si presenta

I dati delle immagini sono inventati.

![Il quadro: patrimonio, indicatori, proiezione a dieci anni e conti](screenshots/dashboard.png)

![Il confronto fra i numeri di oggi e lo scenario «Se cambio lavoro», nel tema scuro](screenshots/scenarios.png)

![Il quadro, le entrate e uscite e la pagina «Come risparmiare» sul telefono](screenshots/phone.png)

## Che cosa sa fare

- **Quadro.** Quanto c'è sui conti, quanto resta ogni mese, per quanti mesi basterebbe, a che punto è il fondo di emergenza.
- **Proiezione.** Mille storie simulate sui prossimi dieci anni, con una fascia che mostra quanto è incerta la stima.
- **Scenari.** Domande come «e se cambio lavoro?»: si spostano i numeri di partenza e si confrontano i risultati voce per voce.
- **Entrate e uscite ricorrenti.** Con scadenze, etichette, storico degli importi e segnalazione dei rincari fuori dal solito.
- **Obiettivi e finanziamenti.** Quanto manca e fra quanto ci si arriva; rata e piano di ammortamento.
- **Come risparmiare.** Quanto spostare ogni settimana su un conto a parte, e consigli divisi per area.
- **Spazi condivisi.** Proprietari e ospiti in sola lettura. Le operazioni che non si annullano chiedono il consenso di un secondo proprietario.
- **I dati restano di chi li scrive.** Movimenti in CSV, in entrata e in uscita; esportazione completa in ZIP; cestino di trenta giorni; chiusura del conto con trenta giorni per ripensarci.
- **API in sola lettura.** Ogni chiave ha un ambito e una scadenza.
- **Sicurezza del conto.** Secondo fattore, passkey, elenco delle sessioni aperte, registro delle azioni, e un collegamento per riprendersi il conto entro 72 ore da un cambio fatto da altri.
- **Aspetto.** Tema chiaro e scuro, contrasto alto, importi che si possono nascondere, foglio di stampa. Sul telefono si installa come un'applicazione.

Ogni stima dice di essere una stima, su quanti mesi di dati si basa e con quali ipotesi. Se un numero non si può calcolare, la pagina spiega perché.

## Tecnologie

Sul server e nel browser non gira nessuna libreria di terzi. Sono di terzi solo i caratteri, le icone e le regole di base del foglio di stile, dichiarati in [LICENZE.md](LICENZE.md).

### Linguaggi e struttura

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| PHP 8.5, minimo 8.4, con tipi stretti | Pagine, calcoli, comandi | L'applicazione deve poter girare anche su un hosting condiviso. La 8.5 è la stessa in sviluppo e in servizio, quindi non cambia niente fra i due |
| Nessun framework, nessun pacchetto Composer | Rotte, sessioni, cache, posta e modelli di pagina stanno in `app-target/src` | Un pacchetto girerebbe con gli stessi diritti di un'applicazione che custodisce dati patrimoniali |
| Un solo punto di ingresso e una tabella delle rotte | Ogni richiesta incontra gli stessi controlli, nello stesso ordine | Un controllo ripetuto in ogni pagina prima o poi si dimentica |
| Mappa esplicita delle classi | Dice quali file contengono codice eseguibile | Gira solo quello che la mappa nomina, e non si cerca sul disco |
| HTML composto sul server | Ogni pagina arriva completa | Una regola di calcolo sta in un posto solo, e la pagina si legge anche senza JavaScript |
| JavaScript senza librerie, con moduli ES | Bozze dei moduli, ricerca dei comandi, passkey, avvisi di sessione | Uno script di terzi potrebbe leggere i dati mostrati nella pagina. I moduli si scaricano solo dove servono |
| SVG disegnati dal server | Grafici e codice QR del secondo fattore | La libreria di grafici più diffusa supererebbe da sola il peso massimo che l'applicazione si dà per il JavaScript |

### Dati

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| MySQL 8.4, tabelle InnoDB in utf8mb4 | Tutti i dati | È la versione a supporto lungo. Le sue viste con diritti propri separano i dati di persone diverse |
| PDO con istruzioni preparate, senza ORM | Lettura e scrittura, un deposito per ogni tipo di dato | Ogni istruzione si legge nel codice così come viene eseguita, e un valore non entra mai nel testo della query |
| 96 migrazioni SQL numerate, con impronta | Cambiano lo schema del database | Si possono rieseguire senza danni, e una migrazione modificata dopo essere stata applicata si riconosce |
| Transazioni con savepoint, ripetute dopo uno stallo | Scritture che riescono o falliscono intere | Uno stallo passeggero non arriva a chi sta salvando |
| Revisione su ogni riga | Due persone modificano la stessa cosa | Nessuna modifica si perde in silenzio: la seconda vede il confronto e sceglie |
| Identificativo di operazione | Doppio clic, invio ripetuto | Un doppio invio riceve l'esito del primo invece di creare un'altra riga |
| Copia di lettura facoltativa | Le letture possono andare su un secondo database | Aggiungerla sarà una riga di configurazione, non una riscrittura |

### Cache, compressione e rete

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| Cache a tre livelli: memoria della richiesta, Valkey, file | Conserva i risultati costosi, come la proiezione | Se un livello manca si passa al successivo, e in fondo si ricalcola: la cache non è mai obbligatoria |
| Valkey, con l'estensione `redis` di PHP | Cache condivisa e conteggio delle richieste | Parla lo stesso protocollo di Redis e ha una licenza BSD |
| OPcache | Tiene in memoria il codice già compilato | In servizio non ricontrolla i file a ogni richiesta: si ricarica a ogni rilascio |
| `Cache-Control: no-store, private` | Vieta di conservare le pagine con dati personali | È il predefinito: una pagina si conserva solo se il codice dice che non contiene dati di nessuno |
| `ETag` e risposta 304 | Pagine uguali per tutti, come l'informativa e l'aiuto | Se non sono cambiate non si scaricano di nuovo |
| Impronta nel nome dei file, `immutable` per un anno | Fogli, script, caratteri e immagini | Un file si scarica una volta sola, e quando cambia ha un nome nuovo |
| gzip | I file statici sono già compressi sul disco; le pagine si comprimono al volo, al livello 5 | Un file compresso una volta non si ricomprime a ogni richiesta |
| Minificazione con Lightning CSS e Rolldown | Toglie spazi e commenti da fogli e script quando si compone una versione | Meno byte da scaricare. Succede sulla macchina di sviluppo: sul server non si compila niente |
| nginx | File statici, cifratura, primi limiti di frequenza | Costa meno memoria di Apache per ogni connessione |
| PHP-FPM su socket Unix | Esegue PHP con un utente dedicato | Chi esegue il codice non può modificarlo |
| HTTP/2 e HTTP/3 | Trasporto | Più richieste su una connessione sola; HTTP/3 sopporta il cambio di rete del telefono |
| TLS 1.3 e 1.2, con HSTS | Cifratura del traffico | HSTS dice al browser di usare sempre la connessione cifrata. La ripresa veloce di TLS 1.3 vale solo per chi legge, perché una copia di quei byte potrebbe ripetere una scrittura |
| Coda della posta su tabella, con il testo cifrato | Conferme, inviti e avvisi | Un servizio di posta lento non rallenta la pagina, e un messaggio non consegnato si ritenta |
| Attività periodiche, da comando o da richiesta protetta | Posta, pulizie, calcolo delle proiezioni | Funzionano anche dove non c'è un pianificatore di sistema |
| Interruttore sulle dipendenze e rifiuto del carico | Database e posta che non rispondono, server saturo | Una dipendenza ferma non deve fermare anche le pagine che non la usano |
| Registro in JSON, con i dati personali mascherati | Dice che cosa è successo, una riga per evento | Ogni riga porta un codice che si ritrova nella pagina d'errore |

### Pagine e aspetto

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| Tailwind CSS 4.3 | I due fogli di stile, compilati prima del rilascio | Il disegno dell'interfaccia usa le sue classi, e nel foglio finiscono solo le regole usate |
| Lucide 0.575 | Icone in linea nella pagina | Si includono solo i simboli usati, senza scaricare un carattere di icone |
| Instrument Sans e Instrument Serif, WOFF2 | Testo e titoli; il corsivo solo per la parola in evidenza | Una famiglia sola per testo e titoli: la gerarchia la fanno la misura e il peso |
| Geist Mono, WOFF2 | Numeri | Le cifre sono tutte larghe uguali: un importo che cambia non sposta gli altri |
| CSS critico in linea | Le regole della prima schermata stanno nella pagina | Il primo disegno non aspetta nessun file |
| Regole di speculazione | Il browser prepara la pagina quando il puntatore passa su una voce del menu | La pagina è pronta al clic, senza script. Solo per pagine che leggono e basta |
| Service worker e manifesto | L'applicazione si installa, e senza rete compare un avviso | Conserva solo l'aspetto, mai una pagina: su un dispositivo condiviso mostrerebbe i dati di un altro |
| Immagini WebP, con PNG di riserva | Schermate della pagina pubblica | Il browser sceglie il formato che conosce |

### Sicurezza

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| Argon2id, con un segreto aggiunto (pepe) | Password | Ogni tentativo costa 64 MiB di memoria. Il pepe sta fuori dal database: con la sola copia del database non si prova nemmeno una password |
| Elenco locale di password diffuse | Rifiuta quelle che si indovinano subito | Si controlla sul posto, senza mandare la password a nessuno. Gli elenchi pubblicati contengono quasi solo parole corte, che la lunghezza minima rifiuta già |
| TOTP e codici di rientro | Secondo fattore | Funziona con qualunque app di autenticazione |
| Passkey (WebAuthn), con lettore CBOR interno | Accesso senza password | La chiave privata resta sul dispositivo: sul server non c'è un segreto in più da proteggere |
| libsodium: XSalsa20-Poly1305 e XChaCha20-Poly1305, con chiavi derivate da HKDF | Note, segreti del secondo fattore, posta in coda, configurazione | Un byte modificato fa rifiutare il valore. La chiave si cambia senza perdere i dati già cifrati |
| Sessioni sul server, cookie `__Host-` e `SameSite=Strict` | Chi è entrato | Una sessione si può chiudere subito: un token firmato come JWT vale fino alla sua scadenza |
| Token CSRF, `Origin` e `Sec-Fetch-Site` | Ogni invio che cambia qualcosa | Un altro sito non può far partire un'operazione al posto di chi è entrato |
| Content Security Policy con nonce, e Trusted Types | Che cosa può girare nella pagina | Uno script iniettato non parte, e nessuna risorsa arriva da altri domini |
| COOP, COEP, CORP, `Permissions-Policy`, `Referrer-Policy`, `Clear-Site-Data` | Isolano la pagina dagli altri siti; all'uscita il browser svuota i suoi depositi | Tolgono permessi che l'applicazione non usa |
| HMAC-SHA256 | Chiavi dell'API, collegamenti, moduli | In tabella c'è solo l'impronta: chi legge il database non ottiene la chiave |
| Limiti di frequenza e prova di lavoro SHA-256 | Accesso e moduli pubblici | Chi sbaglia aspetta sempre di più, senza un captcha e senza un servizio esterno |
| Campo esca e marcatore di tempo firmato | Moduli pubblici | Fermano i programmi più semplici senza chiedere niente alle persone |
| Elenco degli host ammessi | Ogni richiesta | Un indirizzo falso riceve un rifiuto, e nessun collegamento nasce da quello che manda il browser |

### Prove e strumenti

| Tecnologia | A che cosa serve in Klyra | Perché è stata scelta |
| --- | --- | --- |
| Suite di prove in PHP | Circa 5.600 controlli senza rete e senza database | Nessun pacchetto da installare: basta PHP |
| Prove su un MySQL vero | Separazione fra spazi, permessi, membri | Le viste e i diritti stanno nel database: un database finto non li prova |
| Prove di mutazione | Rompono il codice apposta e guardano se una prova se ne accorge | Mostrano dove un errore passerebbe inosservato |
| Contrasto WCAG 2.1 e APCA | Misura i colori dei due temi | WCAG dà le soglie da rispettare; APCA mostra dove le due misure non vanno d'accordo |
| OpenAPI 3.1 | Descrive l'API pubblica | Nasce dalla tabella delle rotte e dagli schemi che il codice usa davvero |
| PHPStan al livello massimo, PHPMD, Rector | Analisi statica, complessità, riscritture di forma | PHPStan si distribuisce in un file solo, quindi entra senza un gestore di pacchetti |
| gitleaks e ganci di git | Cercano segreti prima di un commit e di un rilascio | Un segreto si ferma prima di entrare nella cronologia |
| CycloneDX | Elenco dei materiali di terzi, in un formato standard | Dice che cosa gira, con versione e impronta |
| Node.js e Bun | Eseguono Tailwind e Rolldown sulla macchina di sviluppo | Le versioni sono fissate in un file di lock |
| Docker | Il database di prova sulla macchina di sviluppo | Nasce vuoto e si butta via dopo l'uso |

## Com'è organizzato il codice

```
app-target/            l'applicazione
  public/              la sola cartella servita: punto di ingresso, script, fogli
  src/Domain/          i calcoli: funzioni pure, senza database
  src/Core/            configurazione, rotte, errori, cache, posta, attività periodiche
  src/Security/        password, sessioni, secondo fattore, passkey, limiti
  src/View/            pagine, grafici, testi, fogli di stile sorgente
  src/Data/            i depositi, cioè il codice che parla con il database
  src/Http/            un controller per ogni area, e l'API
  migrations/          lo schema, in file SQL numerati
  bin/                 comandi: migrazioni, attività periodiche, configurazione
landing/               la pagina pubblica
brand/                 logo, caratteri e immagini: la sorgente unica delle due superfici
tools/                 le prove e i controlli
```

I moduli di `src` hanno un ordine: ognuno può usare solo quelli che lo precedono nell'elenco. Un calcolo quindi non sa niente del database, e si prova da solo.

Una richiesta entra da `app-target/public/index.php`, che controlla host, dimensione, sessione, token, permesso, frequenza e campi, e solo dopo chiama il controller.

**Che cosa non c'è.** Questa copia non contiene la configurazione del server, gli script di rilascio, i documenti interni e gli strumenti che servono solo a compilare: i fogli di stile sono qui già compilati, insieme alle loro sorgenti. Qualche commento o documento può nominare un file che è rimasto fuori.

## Tre scelte tecniche

### Due barriere fra i dati di persone diverse

**Problema.** Tutti gli spazi stanno nello stesso database. Basta una query senza il filtro giusto per mostrare a qualcuno i conti di un altro, e una dimenticanza così non dà nessun errore.

**Soluzione.** Le barriere sono due, e nessuna si fida dell'altra. Nel codice, la classe base dei depositi si rifiuta di eseguire una query che non contiene il vincolo di appartenenza. Nel database, i dati si leggono da viste che mostrano solo le righe dello spazio dichiarato dalla connessione: se nessuno lo dichiara, non torna nessuna riga. In servizio l'utente dell'applicazione non ha diritti sulle tabelle sotto le viste. Le prove creano due proprietari e provano a incrociarli.

**Compromesso.** Viste e diritti sono scritti per MySQL: cambiare database vorrebbe dire riscriverli. E ogni tabella nuova ha bisogno della sua vista.

Si legge in [Repository.php](app-target/src/Data/Repository.php), [026-ownership-barrier.sql](app-target/migrations/026-ownership-barrier.sql) e [isolamento.php](tools/isolamento.php).

### Una stima che non cambia da sola

**Problema.** La proiezione simula mille storie di dieci anni, con rendimenti e spese estratti a sorte. È il calcolo più lungo del prodotto. E con un sorteggio nuovo a ogni apertura, la stessa persona vedrebbe numeri diversi senza aver cambiato niente.

**Soluzione.** Il seme del generatore nasce dai numeri che entrano nel calcolo: stessi dati, stessa fascia, cifra per cifra. Il calcolo gira fuori dalla richiesta, in un'attività periodica, e il risultato va in cache. La chiave della cache contiene l'istante dell'ultima modifica dei dati, quindi un risultato vecchio non si legge mai e non c'è niente da svuotare.

**Compromesso.** Dopo una modifica il grafico può dire per qualche minuto che si sta calcolando. E il modello semplifica: i mesi sono indipendenti fra loro e l'oscillazione del rendimento è un'ipotesi, che la pagina dichiara accanto al risultato.

Si legge in [MonteCarlo.php](app-target/src/Domain/MonteCarlo.php), [Chain.php](app-target/src/Core/Cache/Chain.php) e [Freshness.php](app-target/src/Data/Freshness.php).

### Gli importi sono centesimi interi

**Problema.** I numeri in virgola mobile non rappresentano 0,10 in modo esatto. Sommando molte righe può mancare un centesimo, e due schermate che dicono patrimoni diversi tolgono fiducia a tutto il resto.

**Soluzione.** Ogni importo è un numero intero di centesimi, dal database fino alla pagina. Diventa euro solo quando si stampa. Le percentuali seguono la stessa regola, in centesimi di punto. Un importo ambiguo come «1,500» si rifiuta invece di indovinarlo.

**Compromesso.** Ogni divisione deve dichiarare come arrotonda. Le formule con l'interesse composto usano la virgola mobile al loro interno e arrotondano alla fine: il loro risultato è già una stima.

Si legge in [Money.php](app-target/src/Domain/Money.php) e [Projection.php](app-target/src/Domain/Projection.php).

## Come si avvia in locale

Servono:

- git;
- PHP 8.4 o successivo da riga di comando, con le estensioni `pdo_mysql`, `mbstring`, `sodium` e `openssl`;
- Docker, per un database usa e getta. In alternativa va bene un MySQL 8.4 già installato, con un database vuoto e un utente che ha tutti i diritti su quel database.

I comandi si lanciano uno dopo l'altro, dalla stessa cartella. Le password qui sotto sono solo per la prova in locale.

**1. Prendere il codice**, e copiare logo, caratteri e icone nelle cartelle servite.

```bash
git clone https://github.com/ardirida/klyra.git
cd klyra
php tools/marchio.php --genera
```

**2. Creare il database.** L'opzione in fondo permette alle migrazioni di creare una funzione.

```bash
docker run --rm -d --name klyra-mysql -p 127.0.0.1:3306:3306 \
  -e MYSQL_ROOT_PASSWORD=klyra-root -e MYSQL_DATABASE=klyra \
  -e MYSQL_USER=klyra_app -e MYSQL_PASSWORD=klyra-app \
  mysql:8.4 --log-bin-trust-function-creators=ON
```

**3. Scrivere la configurazione.** I segreti si sorteggiano qui, e il file resta fuori da git.

```bash
php <<'EOF'
<?php
require 'app-target/src/Core/ClassMap.php';
Wf\Core\ClassMap::register('app-target/src');

use Wf\Security\Setup;

$values = Setup::values([
    'db_host' => '127.0.0.1', 'db_port' => '3306', 'db_name' => 'klyra',
    'db_user' => 'klyra_app', 'db_password' => 'klyra-app',
    'base_url' => 'http://localhost:8080', 'allowed_hosts' => 'localhost',
    'email_sender' => 'no-reply@example.org', 'owner_email' => 'demo@example.org',
], Setup::secrets());

// In locale non parte nessuna email.
$values['app.mail_enabled'] = false;

echo Setup::write('app-target/config', 'config.php', Setup::render($values)) ? "Configurazione scritta.\n" : "Non riuscita.\n";
EOF
```

**4. Creare le tabelle.** Ci vuole meno di un minuto. Al primo avvio MySQL non è pronto subito: se la connessione non riesce, si ripete il comando.

```bash
echo klyra-root | php app-target/bin/migrate.php --admin=root --allow-destructive=1
```

**5. Creare un conto**, con l'indirizzo già confermato e senza secondo fattore.

```bash
printf '%s' 'una frase lunga di prova' | php app-target/bin/waive.php demo@example.org Demo
```

**6. Avviare.**

```bash
php -S localhost:8080 -t app-target/public tools/server-locale.php
```

Si apre [http://localhost:8080](http://localhost:8080) e si entra con `demo@example.org` e la frase del passo 5. L'avvio guidato, all'indirizzo `/avvio`, chiede il reddito, un conto e una spesa: bastano questi tre dati per riempire il quadro.

La proiezione la calcola un'attività periodica. Per vederla subito si apre il quadro, si lancia questo comando da un altro terminale, nella stessa cartella, e si ricarica la pagina:

```bash
php app-target/bin/schedule.php
```

Per finire: Ctrl+C, poi `docker stop klyra-mysql`, che butta via anche i dati.

## Come si eseguono le prove

Senza database e senza rete, in meno di un minuto:

```bash
php tools/test.php
```

Alcune prove guardano parti che questa copia non contiene. Si saltano, e il riepilogo dice quante e perché.

Con il database del passo 2 e le tabelle del passo 4:

```bash
WF_DB_HOST=127.0.0.1 WF_DB_PORT=3306 WF_DB_NAME=klyra WF_DB_USER=root WF_DB_PASS='klyra-root' php tools/isolamento.php
```

Con l'applicazione avviata, da un altro terminale:

```bash
php tools/membri.php http://localhost:8080
php tools/matrice-permessi.php http://localhost:8080
```

La prima prova gli inviti e i ruoli di uno spazio. La seconda prova ogni rotta e ogni permesso per ogni ruolo, e confronta l'esito con quello dichiarato.

Altri controlli, senza niente di acceso:

| Comando | Che cosa controlla |
| --- | --- |
| `php tools/mutazioni.php` | Rompe il codice apposta e guarda se le prove se ne accorgono. Dura circa due minuti ed elenca le modifiche passate inosservate |
| `php tools/statico.php` | Sei forme di codice pericolose o costose |
| `php tools/contrasto.php` | La leggibilità dei colori nei due temi |
| `php tools/compatibilita.php` | Che il codice non chieda più di PHP 8.4 |
| `php tools/licenze.php` | Che ogni materiale di terzi sia dichiarato |
| `php tools/segreti.php` | Che nessun segreto sia nei file versionati |

## Il progetto

L'idea, gli obiettivi, i vincoli e le decisioni di Klyra sono di Rida Ardi.

La cronologia completa resta privata, perché contiene la gestione del server. Questo repository raccoglie il codice in un commit solo, per chi vuole leggerlo.

## Licenza

Copyright © 2026 Rida Ardi. Tutti i diritti riservati.

Il codice è visibile per essere valutato. Non è concesso usarlo, copiarlo, modificarlo o distribuirlo senza un permesso scritto.

I materiali di terzi restano sotto le loro licenze, elencate in [LICENZE.md](LICENZE.md). Per segnalare un problema di sicurezza: [SECURITY.md](SECURITY.md).
