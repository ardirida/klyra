-- I sigilli del registro delle azioni: una riga per ogni sigillo, con l'ultima
-- chiave coperta, quante righe copriva e l'impronta a catena calcolata allora.
--
-- Un'impronta calcolata e subito buttata non prova niente: per accorgersi che
-- una riga del registro è cambiata o tolta serve un'impronta di prima con cui
-- confrontare. Un sigillo lega la propria impronta a tutte le righe fino alla
-- chiave coperta, quindi una riga toccata dopo non torna più.
--
-- La difesa non sta in questa tabella, che chi riscrive il registro può
-- riscrivere: sta nella copia notturna fuori sede, che porta via anche i
-- sigilli. Per questo la tabella è nel database e non accanto.
--
-- A sola aggiunta come il registro: l'utente applicativo inserisce e legge.
-- CREATE TABLE IF NOT EXISTS rende il file rieseguibile.

CREATE TABLE IF NOT EXISTS wf_audit_seals (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'la chiave del sigillo',
  covered_to BIGINT UNSIGNED NOT NULL COMMENT 'l ultima chiave di wf_events coperta da questo sigillo',
  row_count  BIGINT UNSIGNED NOT NULL COMMENT 'quante righe del registro il sigillo copriva',
  digest     CHAR(64) NOT NULL COMMENT 'l impronta a catena SHA-256 esadecimale calcolata allora',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'quando il sigillo è stato scritto',
  PRIMARY KEY (id),
  KEY covered_to (covered_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
