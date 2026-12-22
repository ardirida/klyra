-- Le violazioni della politica dei contenuti, contate invece che perse.
--
-- Il browser fa rispettare la politica da sé: manca la notizia. Una direttiva
-- troppo stretta rompe una funzione in un browser solo senza errori da leggere;
-- una che scatta senza che si sia cambiato niente è il primo segno che nella
-- pagina è comparso qualcosa di non scritto da noi.
--
-- Stessa forma dei contatori delle misure: la scrittura è un incremento, le
-- righe crescono con le combinazioni possibili e nessuna colonna nomina una
-- persona, una sessione, un indirizzo o un istante più fine del giorno. Chi
-- manda un rilievo non ha una sessione, e conservare da dove arriva
-- trasformerebbe una diagnosi in un diario di visite.
--
-- Le dimensioni sono chiuse. Il giorno sta per primo, come nelle misure. La
-- direttiva è ridotta alla famiglia dichiarata, altrimenti sarebbe il testo di
-- chi manda. La provenienza è la natura della risorsa (sette valori), non
-- l'indirizzo, che resta nel registro tecnico aggregato. La rotta è quella
-- dichiarata in tabella e mai quella arrivata, vuota se non ce n'è una.
-- Nessuna chiave esterna né indice oltre alla chiave primaria.

CREATE TABLE IF NOT EXISTS wf_violations (
  observed_on DATE NOT NULL COMMENT 'il giorno a cui il contatore si riferisce',
  directive   VARCHAR(32) NOT NULL COMMENT 'la direttiva della politica, ridotta alla famiglia dichiarata',
  source      VARCHAR(16) NOT NULL COMMENT 'di che natura era la risorsa rifiutata, mai il suo indirizzo',
  route       VARCHAR(64) NOT NULL COMMENT 'il percorso dichiarato in tabella, vuoto se il documento non ne ha uno',
  hits        BIGINT UNSIGNED NOT NULL COMMENT 'quanti rilievi sono caduti in questa riga',
  PRIMARY KEY (observed_on, directive, source, route)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
