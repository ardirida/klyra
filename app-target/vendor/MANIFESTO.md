# Materiali di terze parti spediti con l'applicazione

Ogni file che l'applicazione spedisce e che non è stato scritto in questo repository, o che è un
elenco composto qui e trattato come materiale, sta in questa tabella con nome e versione esatta.
Una voce senza versione, o con un intervallo di versioni, non è ammessa. Le impronte stanno in
`vendor/IMPRONTE.sha256` e si verificano con `sha256sum -c`; le licenze in `vendor/LICENZE.md`.

| Materiale | File spedito | Sorgente nel repository | Versione | Origine | Derivazione | Usato da |
| --- | --- | --- | --- | --- | --- | --- |
| Instrument Sans, variabile da 400 a 700 | `public/assets/font/instrument-sans-latin-wght-normal.woff2` | `brand/font/instrument-sans-latin-wght-normal.woff2` | 1.000 (tabella `name` id 5: `Version 1.000;gftools[0.9.28]`) | https://github.com/Instrument/instrument-sans, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/instrument-sans` (tabella `name` id 0) | variabile da 400 a 700, sottoinsieme latino, 244 glifi, 208 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php, src/View/partials/head.php (precaricato) |
| Instrument Sans, variabile da 400 a 700 | `public/assets/font/instrument-sans-latin-ext-wght-normal.woff2` | `brand/font/instrument-sans-latin-ext-wght-normal.woff2` | 1.000 (tabella `name` id 5: `Version 1.000;gftools[0.9.28]`) | https://github.com/Instrument/instrument-sans, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/instrument-sans` (tabella `name` id 0) | variabile da 400 a 700, sottoinsieme latino esteso, 170 glifi, 123 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php |
| Instrument Serif Italic, peso 400 | `public/assets/font/instrument-serif-latin-400-italic.woff2` | `brand/font/instrument-serif-latin-400-italic.woff2` | 1.000 (tabella `name` id 5: `Version 1.000; ttfautohint (v1.8.4.7-5d5b);gftools[0.9.27]`) | https://github.com/Instrument/instrument-serif, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` (tabella `name` id 0) | peso 400, sottoinsieme latino, 220 glifi, 206 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php |
| Instrument Serif Italic, peso 400 | `public/assets/font/instrument-serif-latin-ext-400-italic.woff2` | `brand/font/instrument-serif-latin-ext-400-italic.woff2` | 1.000 (tabella `name` id 5: `Version 1.000; ttfautohint (v1.8.4.7-5d5b);gftools[0.9.27]`) | https://github.com/Instrument/instrument-serif, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource/instrument-serif` (tabella `name` id 0) | peso 400, sottoinsieme latino esteso, 172 glifi, 123 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php |
| Geist Mono, variabile da 400 a 900 | `public/assets/font/geist-mono-latin-wght-normal.woff2` | `brand/font/geist-mono-latin-wght-normal.woff2` | 1.701 (tabella `name` id 5: `Version 1.701`) | https://github.com/vercel/geist-font, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/geist-mono` (tabella `name` id 0) | variabile da 400 a 900, sottoinsieme latino, con l'asse dei pesi ristretto da `fontTools.varLib.instancer` 4.63.0, 264 glifi, 225 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php, src/View/partials/head.php (precaricato) |
| Geist Mono, variabile da 400 a 900 | `public/assets/font/geist-mono-latin-ext-wght-normal.woff2` | `brand/font/geist-mono-latin-ext-wght-normal.woff2` | 1.701 (tabella `name` id 5: `Version 1.701`) | https://github.com/vercel/geist-font, nel taglio di Fontsource 5.3.0, pacchetto `@fontsource-variable/geist-mono` (tabella `name` id 0) | variabile da 400 a 900, sottoinsieme latino esteso, con l'asse dei pesi ristretto da `fontTools.varLib.instancer` 4.63.0, 232 glifi, 173 punti di codice | public/assets/css/app.css (`@font-face`), src/View/partials/critical.css, src/View/Asset.php |
| Elenco delle password diffuse | `vendor/common-passwords.txt` | lo stesso file | revisione del 2026-09-05 (commit `f6e0c2e9`, 10000 righe) | propria: composta in questo repository, nessuna sorgente pubblicata (messaggio del commit `f6e0c2e9`) | testo ASCII, una password per riga, minuscolo, 12-26 caratteri, ordinato per byte, senza duplicati | `src/Security/CommonPasswords.php` |

Le copie in `public/assets/font/` non sono versionate: le scrive `php tools/marchio.php --genera`
dalla sorgente in `brand/font/`, e devono restare identiche byte per byte (`brand/README.md`).
Chi aggiorna un font aggiorna la sorgente, questa tabella, `vendor/IMPRONTE.sha256` e, se la licenza
o il titolare cambiano, `vendor/LICENZE.md`, nello stesso commit.

## Classe di rischio e mitigazione

Ogni materiale sopra è classificato per rischio secondo ASVS 15.1.4: se esegue codice, se analizza
input non fidato, se contatta la rete, oppure se è solo dati statici. Nessun materiale di terze parti
spedito da Klyra esegue codice, analizza input non fidato o contatta la rete: sono tutti dati statici,
e le mitigazioni sotto valgono come difesa in profondità.

| Materiale | Classe di rischio | Perché | Mitigazione |
| --- | --- | --- | --- |
| Instrument Sans, variabile da 400 a 700, sottoinsieme latino | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.000), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Instrument Sans, variabile da 400 a 700, sottoinsieme latino esteso | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.000), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Instrument Serif Italic, peso 400, sottoinsieme latino | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.000), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Instrument Serif Italic, peso 400, sottoinsieme latino esteso | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.000), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Geist Mono, variabile da 400 a 900, sottoinsieme latino | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.701), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Geist Mono, variabile da 400 a 900, sottoinsieme latino esteso | solo dati statici | glifi resi dal browser; il server non li analizza | versione fissata (1.701), impronta in `vendor/IMPRONTE.sha256`, sottoinsieme ridotto, servito come asset statico |
| Elenco delle password diffuse | solo dati statici | letto come lista di confronto da `src/Security/CommonPasswords.php`; è un elenco fidato composto qui, non input dell'utente | versione fissata (revisione 2026-09-05), impronta in `vendor/IMPRONTE.sha256`, sola lettura, cartella `vendor/` negata dal web server (`vendor/.htaccess`, `deploy/nginx/denials.conf`) |

Se un materiale futuro ricade in una classe rischiosa (esegue codice, analizza input non fidato,
contatta la rete), la sua riga qui dichiara la mitigazione (isolamento, versione fissata, impronta,
aggiornamento) prima che il materiale entri in servizio.
