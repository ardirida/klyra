-- Le viste salvate: un nome dato a una combinazione di filtri, ordinamento,
-- colonne e righe di un elenco, per ritrovarla dal prodotto.
--
-- Lo stato di una vista vive nell'indirizzo, e continua a viverci: la tabella
-- ne conserva una copia con un nome davanti, per chi ogni mese ricostruiva le
-- stesse viste. Non sostituisce i segnalibri: aggiunge il posto in cui la vista
-- si ritrova dallo stesso elenco a cui appartiene.
--
-- La vista appartiene alla persona e non allo spazio, come il tema e l'ordine
-- del quadro, ed è quindi fuori dalla barriera dello spazio.
--
-- Il nome è conservato due volte, come scritto e nella forma su cui si
-- confronta (vincolo di unicità, come per le etichette): salvare con un nome
-- esistente sostituisce la riga invece di aggiungerne una. La stringa di
-- ricerca si conserva senza punto interrogativo, senza i valori di partenza e
-- senza il segnalibro di pagina: una vista è un modo di guardare, non una pagina.
--
-- Il passo indietro è toglierla: costa le sole viste.

CREATE TABLE IF NOT EXISTS wf_saved_views (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  screen     VARCHAR(32) NOT NULL COMMENT 'l elenco a cui la vista appartiene, con il nome che il prodotto gli dà',
  name       VARCHAR(60) NOT NULL COMMENT 'come la persona ha chiamato la vista',
  slug       VARCHAR(60) NOT NULL COMMENT 'lo stesso nome nella forma su cui si confronta',
  query      VARCHAR(500) NOT NULL COMMENT 'la stringa di ricerca che ricompone la vista, senza il punto interrogativo, vuota per la vista di partenza',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_saved_views_name (user_id, screen, slug),
  CONSTRAINT fk_saved_views_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
