# La vetrina

Qui vive quello che il dominio serve dalla radice: la pagina che presenta il prodotto a chi non lo conosce, e i documenti che chiunque deve poter leggere senza aprirsi un conto.

È una superficie di file e nient'altro. Nessun linguaggio di programmazione sul percorso della richiesta, nessuna composizione, nessun dato che venga da fuori: il file sul disco è quello che arriva al browser. Da questa proprietà discende la sola difesa che la sottocartella lascia in piedi, cioè che una vetrina senza superfici di ingresso non ha niente da iniettare, e per questo non si baratta con nessuna comodità.

| Cartella | Che cosa porta |
| --- | --- |
| `public/` | La radice servita: i documenti, i fogli di stile, gli script e gli asset |
| `templates/` | Le cornici da cui nascono i documenti generati e i fogli critici che portano in linea nella testa, che sono sorgente e non derivati |
| `text/` | Il catalogo dei testi della vetrina, e per ogni numero il comando che lo produce |

**Quello che sta qui dentro non è tutto scritto qui.** Il marchio, i caratteri e le informative arrivano dalla sorgente unica dell'identità, e le loro copie non si correggono a mano e non si versionano: le scrive `php tools/marchio.php --genera`, dopo un clone e dopo ogni modifica alla sorgente, e un controllo fallisce se una diverge o se una risulta versionata. La regola per esteso, con l'elenco di che cosa discende da che cosa, è in `brand/README.md`.

Il foglio di stile nasce dalle stesse sorgenti di quello del prodotto, i fogli di `app-target/src/View/style/`, e si compila con Tailwind sulla macchina di sviluppo in `public/assets/css/landing.css`, con le sole regole delle classi che le pagine della vetrina nominano: le due superfici dividono i token e il sistema visivo, e nessuna delle due scarica le regole dell'altra, perché servire a una tabella di movimenti le regole che disegnano una pagina di presentazione costerebbe a ogni caricamento di entrambe. Lo script invece è proprio.

**I documenti composti sono tre, e uno solo è una superficie pubblica.** Il documento della vetrina, la pagina che risponde a un indirizzo che non esiste, e la galleria dei componenti: tutti e tre nascono dallo stesso catalogo e li scrive `php tools/vetrina.php --genera`. La galleria è il posto dove si guarda ogni pezzo con le sue varianti e i suoi stati, con il foglio di stile della pagina servita: per questo non entra nella mappa del sito, chiede di non essere indicizzata e non va in servizio.

**Nessuna frase che una persona legge sta dentro la cornice.** Sta in `text/it.php`, con la chiave in inglese e il valore in italiano come nel catalogo del prodotto, e la cornice la nomina per chiave: `php tools/vetrina.php --genera` compone il documento servito, e un controllo fallisce su una frase rimasta nel markup. Una vetrina si riscrive molte volte prima di essere quella giusta, ed è proprio lì che una frase scritta dove capita non si ritrova più.

**Quello che i motori leggono nasce dagli stessi testi.** I dati strutturati, i metadati di condivisione e l'indirizzo canonico non si scrivono accanto al contenuto: li compone `php tools/vetrina.php --genera` dal catalogo e dal nome del dominio, che sta dichiarato una volta sola nella configurazione del sito. Lo stesso comando scrive `public/sitemap.xml`, con un indirizzo per ogni documento servito dalla radice, e il controllo pretende poi di ritrovare ogni frase dichiarata ai motori dentro il testo che una persona legge: un fatto detto ai soli motori è contenuto nascosto, e costa la posizione invece di guadagnarla.

**Nessun numero è scritto a mano.** Un testo che contiene un numero porta un buco con un nome, e `text/sources.php` dichiara per ogni nome il comando del progetto che lo produce. I comandi si eseguono per comporre la pagina e si rieseguono per verificarla, quindi un numero servito che diverge da quello che la propria fonte dice oggi fa fallire il controllo invece di restare scritto. Il comando dichiarato è alla lettera quello che la pagina mostra sotto il numero: chi non ci crede lo copia e lo esegue.

**La mappa del sito si consegna ai motori, non solo si pubblica.** `robots.txt` la nomina con il suo indirizzo intero, e questo basta a chi la cerca; ai due motori che contano per un pubblico italiano si consegna anche a mano, una volta alla prima messa in servizio e di nuovo quando cambia l'elenco delle pagine: in Google Search Console e in Bing Webmaster Tools, alla voce delle mappe del sito, con l'indirizzo `https://k-lyra.it/sitemap.xml`. La data `lastmod` di ogni indirizzo la scrive `php tools/vetrina.php --genera`, e un motore che la trova vera torna a leggere solo le pagine cambiate.
