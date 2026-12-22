-- I contatori con cui si sa quanto costa il prodotto a chi lo usa, senza
-- sapere niente di chi lo usa.
--
-- Una riga per richiesta crescerebbe col traffico e sarebbe un diario di ciò
-- che ogni persona apre. Qui si incrementa un contatore su una riga già
-- esistente: le righe crescono con le combinazioni possibili, e nessuna colonna
-- nomina una persona, una sessione o un istante più fine del giorno.
--
-- Il giorno è la colonna su cui si legge e si cancella, quindi sta per prima
-- nella chiave. La misura distingue server e browser, due tempi che non si
-- contengono. La rotta è quella dichiarata in tabella e mai quella chiesta,
-- altrimenti indirizzi inventati farebbero crescere la tabella. La revisione
-- rende confrontabili due rilasci; la fascia di dispositivo vale ignota per il
-- server; l'esito tiene distinti rifiuto e guasto.
--
-- La fascia di durata è il prezzo dichiarato: da fasce piene esce un percentile
-- approssimato. La somma delle durate è esatta, perché la quota di macchina
-- occupata non tollera l'approssimazione. Nessuna chiave esterna né indice
-- oltre alla primaria: ogni lettura parte dal giorno.

CREATE TABLE IF NOT EXISTS wf_metrics (
  observed_on  DATE NOT NULL COMMENT 'il giorno a cui il contatore si riferisce',
  measure      VARCHAR(16) NOT NULL COMMENT 'chi ha misurato: il server o il browser',
  route        VARCHAR(64) NOT NULL COMMENT 'il percorso dichiarato in tabella, mai quello chiesto',
  revision     VARCHAR(40) NOT NULL COMMENT 'la revisione in servizio, vuota dove non esiste un manifesto',
  outcome      VARCHAR(16) NOT NULL COMMENT 'servita, respinta o guasta',
  device       VARCHAR(16) NOT NULL COMMENT 'fascia di larghezza dello schermo, ignota per le misure del server',
  band         SMALLINT UNSIGNED NOT NULL COMMENT 'estremo inferiore della fascia di durata, in millisecondi',
  hits         BIGINT UNSIGNED NOT NULL COMMENT 'quante misure sono cadute in questa riga',
  total_millis BIGINT UNSIGNED NOT NULL COMMENT 'la somma esatta delle durate misurate, in millisecondi',
  PRIMARY KEY (observed_on, measure, route, revision, outcome, device, band)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
