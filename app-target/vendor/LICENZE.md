# Licenze dei materiali spediti con l'applicazione

Una riga per materiale di terze parti, con la licenza, il titolare come lo dichiara il file e il
posto in cui il testo della licenza si legge. I sei caratteri portano l'avviso di copyright nella
propria tabella `name` (id 0) e l'indirizzo della licenza nella voce 14, che è la forma dei metadati
leggibili da una macchina ammessa dalla condizione 2 della SIL Open Font License 1.1; questa tabella
li rende leggibili senza uno strumento per i font. Nessun carattere dichiara un Reserved Font Name,
quindi i sottoinsiemi possono conservare il nome della famiglia.

| Materiale | File spedito | Licenza | Titolare (tabella `name` id 0) | Testo della licenza |
| --- | --- | --- | --- | --- |
| Instrument Sans 1.000, sottoinsieme latino | `public/assets/font/instrument-sans-latin-wght-normal.woff2` | SIL Open Font License 1.1 | Copyright 2022 The Instrument Sans Project Authors (https://github.com/Instrument/instrument-sans) | indirizzo nella tabella `name` id 14: https://scripts.sil.org/OFL |
| Instrument Sans 1.000, sottoinsieme latino esteso | `public/assets/font/instrument-sans-latin-ext-wght-normal.woff2` | SIL Open Font License 1.1 | Copyright 2022 The Instrument Sans Project Authors (https://github.com/Instrument/instrument-sans) | indirizzo nella tabella `name` id 14: https://scripts.sil.org/OFL |
| Instrument Serif Italic 1.000, sottoinsieme latino | `public/assets/font/instrument-serif-latin-400-italic.woff2` | SIL Open Font License 1.1 | Copyright 2022 The Instrument Serif Project Authors (https://github.com/Instrument/instrument-serif) | indirizzo nella tabella `name` id 14: https://scripts.sil.org/OFL |
| Instrument Serif Italic 1.000, sottoinsieme latino esteso | `public/assets/font/instrument-serif-latin-ext-400-italic.woff2` | SIL Open Font License 1.1 | Copyright 2022 The Instrument Serif Project Authors (https://github.com/Instrument/instrument-serif) | indirizzo nella tabella `name` id 14: https://scripts.sil.org/OFL |
| Geist Mono 1.701, sottoinsieme latino | `public/assets/font/geist-mono-latin-wght-normal.woff2` | SIL Open Font License 1.1 | Copyright 2024 The Geist Project Authors (https://github.com/vercel/geist-font.git) | indirizzo nella tabella `name` id 14: https://openfontlicense.org |
| Geist Mono 1.701, sottoinsieme latino esteso | `public/assets/font/geist-mono-latin-ext-wght-normal.woff2` | SIL Open Font License 1.1 | Copyright 2024 The Geist Project Authors (https://github.com/vercel/geist-font.git) | indirizzo nella tabella `name` id 14: https://openfontlicense.org |
| Elenco delle password diffuse | `vendor/common-passwords.txt` | propria del progetto: composta in questo repository (commit `f6e0c2e9`), nessun materiale di terzi | il progetto | nessun testo di terzi da riportare |

Le sorgenti versionate dei font stanno in `brand/font/` con lo stesso contenuto byte per byte; le
copie in `public/assets/font/` non si versionano (`brand/README.md`). Chi sostituisce un font con
una release il cui titolare o la cui licenza cambiano aggiorna questa tabella nello stesso commit.
