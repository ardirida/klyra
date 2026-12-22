# Licenze e origine dei materiali di terzi

Un file binario nel repository non dice da sé da dove viene. Il carattere servito da una pagina, l'elenco che una difesa consulta, l'icona che un menu mostra: aperti con un editore di testo non portano nessuna riga che dichiari chi li ha fatti, con quale licenza si possono distribuire e quale versione sono. Questo file lo dichiara, una riga per ogni materiale che il prodotto serve e che non è stato scritto qui.

Serve a due momenti diversi. Il primo è il rilascio, dove la distinta dei componenti deve dire che cosa gira; il secondo è il giorno in cui qualcuno chiede se il prodotto può essere distribuito, e la risposta dipende dalla licenza di ogni materiale che porta dentro.

**La regola è nei due versi, e la applica una macchina.** Un file nelle cartelle sorvegliate senza la sua riga qui fa fallire il controllo, perché un materiale entrato senza dichiarazione è un materiale di cui fra sei mesi nessuno sa più l'origine. Una riga qui senza il suo file fa fallire il controllo allo stesso modo, perché una dichiarazione che sopravvive al materiale è una dichiarazione falsa. Il controllo è `php tools/licenze.php`.

## Le cartelle sorvegliate

Sono le cartelle in cui un materiale di terzi può arrivare, e il controllo le legge da questa tabella: aggiungerne una qui è il modo di metterla sotto sorveglianza.

| Cartella | Che cosa porta |
| --- | --- |
| `brand/font/` | I caratteri, nella posizione da cui le due superfici ricevono la propria copia |
| `app-target/vendor/` | Il materiale che accompagna il codice senza esserne una dipendenza, cioè i dati che una difesa consulta |

I file che cominciano con un punto non sono materiale: sono i segnaposto che tengono in vita una cartella vuota nel versionamento, e il controllo li salta. Lo stesso vale per `MANIFESTO.md`, `IMPRONTE.sha256`, `LICENZE.md` e `sbom.cdx.json` dentro `app-target/vendor/`: dichiarano nome, versione, impronta e licenza del materiale spedito, e non sono materiale a loro volta.

La sorveglianza sta sulla sorgente e non sulle copie che le due superfici servono, e non è una svista. Una copia derivata non ha un'origine propria da dichiarare: ha la sorgente, e quello che deve valere di lei è che le sia identica, che è la domanda di un altro controllo. Dichiarare anche le copie vorrebbe dire tre righe per lo stesso carattere, e la prima a restare indietro sarebbe quella della superficie che nessuno guarda.

## Le licenze ammesse

L'insieme è quello che la specifica del progetto dichiara, e il controllo pretende che ogni nome scritto qui compaia anche là: allargare l'elenco senza toccare la specifica non è una modifica di questo file, è una modifica di una regola del progetto.

| Licenza | Dove è ammessa | Perché |
| --- | --- | --- |
| SIL Open Font License | I caratteri | È la licenza con cui i caratteri liberi si distribuiscono, e viaggia dentro il file nelle voci 13 e 14 della tabella dei nomi: un sottoinsieme che le perde non si può più distribuire |
| MIT | Codice e materiale grafico | Chiede solo di conservare l'avviso di copyright, e non impone niente a chi riceve il prodotto |
| BSD | Codice e materiale grafico | Come la precedente, nelle varianti a due e a tre clausole |
| Apache 2.0 | Codice e materiale grafico | Aggiunge la concessione esplicita sui brevetti, che è una protezione in più e nessun obbligo nuovo |
| ISC | Codice e materiale grafico | È la MIT scritta più corta: chiede di conservare l'avviso di copyright e il permesso, e non impone niente a chi riceve il prodotto |
| dominio pubblico | Qualunque materiale | Nessun vincolo da rispettare, e la dichiarazione serve comunque a sapere da dove viene |

La licenza di una riga comincia con uno di questi nomi e può portare la propria versione dietro, perché `SIL Open Font License 1.1` è una versione di una licenza ammessa e non un'altra licenza.

Fuori dall'elenco resta tutto il resto, e in particolare le licenze che impongono obblighi a chi riceve il prodotto: un materiale con quelle non entra, e non si tratta di un giudizio sul materiale ma della promessa di poter distribuire quello che si costruisce qui.

## I materiali serviti oggi

Nove file: otto caratteri e un elenco di dati. Due dei caratteri, il tondo di Instrument Serif, restano nella sorgente del marchio senza che nessuna superficie li serva, perché le parole che il titolo accende sono sempre in corsivo; la riga resta, perché il file sta in una cartella sorvegliata. La versione e l'origine dei caratteri si leggono dalla tabella dei nomi del file, la versione dalla voce 5 e l'origine dalla voce 0, perché quello che il file dichiara di sé vale più di quello che ricorda chi lo ha messo dentro.

| File | Materiale | Versione | Licenza | Origine |
| --- | --- | --- | --- | --- |
| `brand/font/instrument-sans-latin-wght-normal.woff2` | Instrument Sans, variabile da 400 a 700, sottoinsieme latino | 1.000 | SIL Open Font License 1.1 | The Instrument Sans Project Authors, `github.com/Instrument/instrument-sans`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/instrument-sans` |
| `brand/font/instrument-sans-latin-ext-wght-normal.woff2` | Instrument Sans, variabile da 400 a 700, sottoinsieme latino esteso | 1.000 | SIL Open Font License 1.1 | The Instrument Sans Project Authors, `github.com/Instrument/instrument-sans`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/instrument-sans` |
| `brand/font/instrument-serif-latin-400-normal.woff2` | Instrument Serif, peso 400, sottoinsieme latino | 1.000 | SIL Open Font License 1.1 | The Instrument Serif Project Authors, `github.com/Instrument/instrument-serif`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` |
| `brand/font/instrument-serif-latin-ext-400-normal.woff2` | Instrument Serif, peso 400, sottoinsieme latino esteso | 1.000 | SIL Open Font License 1.1 | The Instrument Serif Project Authors, `github.com/Instrument/instrument-serif`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` |
| `brand/font/instrument-serif-latin-400-italic.woff2` | Instrument Serif corsivo, peso 400, sottoinsieme latino | 1.000 | SIL Open Font License 1.1 | The Instrument Serif Project Authors, `github.com/Instrument/instrument-serif`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` |
| `brand/font/instrument-serif-latin-ext-400-italic.woff2` | Instrument Serif corsivo, peso 400, sottoinsieme latino esteso | 1.000 | SIL Open Font License 1.1 | The Instrument Serif Project Authors, `github.com/Instrument/instrument-serif`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` |
| `brand/font/geist-mono-latin-wght-normal.woff2` | Geist Mono, variabile da 400 a 900, sottoinsieme latino | 1.701 | SIL Open Font License 1.1 | The Geist Project Authors, `github.com/vercel/geist-font`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/geist-mono`, con l'asse dei pesi ristretto all'intervallo da 400 a 900 da `fontTools.varLib.instancer` alla 4.63.0: il peso 400 resta la partenza del file e sopra 400 le variazioni sono quelle del file intero, quindi a ogni peso servito i contorni coincidono con quelli di partenza entro mezza unità del carattere su mille |
| `brand/font/geist-mono-latin-ext-wght-normal.woff2` | Geist Mono, variabile da 400 a 900, sottoinsieme latino esteso | 1.701 | SIL Open Font License 1.1 | The Geist Project Authors, `github.com/vercel/geist-font`, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/geist-mono`, con l'asse dei pesi ristretto all'intervallo da 400 a 900 da `fontTools.varLib.instancer` alla 4.63.0: il peso 400 resta la partenza del file e sopra 400 le variazioni sono quelle del file intero, quindi a ogni peso servito i contorni coincidono con quelli di partenza entro mezza unità del carattere su mille |
| `app-target/vendor/common-passwords.txt` | L'elenco delle password troppo diffuse per essere accettate | Ricomposta a ogni modifica delle liste dello strumento | composto qui da `tools/password-diffuse.php` | Le liste di parole e di abitudini che stanno dentro lo strumento, che non copia nessun elenco pubblicato |

I caratteri sono i file che Fontsource distribuisce, già divisi nei due sottoinsiemi e senza un taglio nuovo, e la loro tabella dei nomi porta il copyright nella voce 0 e l'indirizzo della licenza nella voce 14.

**L'elenco delle password non porta una licenza perché non viene da nessuno.** Gli elenchi pubblicati sono fatti quasi per intero di parole corte, e questa applicazione impone una lunghezza minima che le rifiuterebbe tutte: copiarne uno sarebbe una difesa che non nega niente. Lo strumento lo compone dalle proprie liste, in modo deterministico, e la riga dichiara quindi lo strumento al posto di una licenza. Il controllo pretende che lo strumento nominato esista e che scriva davvero quel file.

## Il materiale di terzi dentro i file del prodotto

Due materiali di terzi non arrivano come file propri ma dentro un file del prodotto, e per questo non hanno una riga della tabella: la riga dichiara un file, e il file è del prodotto. Stanno qui con le stesse quattro dichiarazioni, e ciascuno porta con sé il proprio avviso, che è la condizione della sua licenza.

| Materiale | Dentro quale file | Versione | Licenza | Origine |
| --- | --- | --- | --- | --- |
| Le regole di base e le classi di utilità di Tailwind CSS | `app-target/public/assets/css/app.css` e `landing/public/assets/css/landing.css`, i due fogli compilati | 4.3.3 | MIT | Tailwind Labs, `github.com/tailwindlabs/tailwindcss`; l'avviso sta nella prima riga di ciascun foglio |
| I tracciati delle icone di Lucide | `app-target/src/View/partials/icons.php`, il foglio delle icone, e i disegni in linea di `landing/templates/index.html`, `404.html` e `componenti.html` | 0.575.0 | ISC, e MIT per le parti che vengono da Feather | Lucide Contributors, `github.com/lucide-icons/lucide`, dal pacchetto `lucide-react`; l'avviso sta in testa al disegno che la pagina riceve, e nelle pagine della vetrina subito dopo l'apertura del corpo |

**Il compilatore resta sulla macchina di sviluppo.** I fogli si compilano con `tailwindcss`, `@tailwindcss/node` e `@tailwindcss/oxide` alla 4.3.3, `lightningcss` alla 1.32.0 e `tw-animate-css` alla 1.4.0, versioni fissate che il comando di compilazione pretende uguali. Nessuno di loro è servito: nel foglio va quello che il compilatore scrive, cioè le regole di base di Tailwind e le classi che le sorgenti usano. `lightningcss` è sotto Mozilla Public License 2.0, che è fuori dall'elenco delle ammesse e non entra: gira come strumento e il foglio che produce non contiene niente di suo. `tw-animate-css`, MIT, è importato dalle sorgenti, e oggi nessuna classe che lo usa arriva nei fogli compilati, quindi nessuna sua riga è servita. Il minimizzatore di quello che va in servizio è `rolldown` alla 1.2.1, MIT, con il minimizzatore di Oxc che porta dentro di sé: gira sulla macchina di sviluppo quando si compone il pacchetto, e quello che scrive è il codice del prodotto senza spazi e con i nomi locali accorciati, senza niente di suo.

## Che cosa non è materiale di terzi, e perché non ha una riga

Il marchio, il logotipo, la grana del fondale e le immagini di condivisione sono materiale di prima parte. Lo sono anche il sistema visivo, con le sorgenti in `app-target/src/View/style/`, e gli script, che non hanno nessuna libreria dentro. È la ragione per cui questo elenco ha poche righe invece delle centinaia che avrebbe un progetto che serve un albero di dipendenze, ed è anche la ragione per cui tenerlo aggiornato costa poco.

## Come si prova il controllo

Si prova nei due versi, ed è la prova che dice se il controllo serve:

```
php tools/licenze.php
cp brand/font/geist-mono-latin-wght-normal.woff2 brand/font/prova.woff2
php tools/licenze.php
rm brand/font/prova.woff2
```

La prima esecuzione esce con codice 0 e stampa una riga di dichiarazione. La seconda esce con codice 1 e nomina il file che nessuna riga dichiara. Lo stesso vale togliendo una riga dalla tabella invece di aggiungere un file.
