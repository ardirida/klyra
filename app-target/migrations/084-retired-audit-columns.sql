-- Toglie dal vecchio registro in pensione le due colonne che la conversione
-- ha lasciato indietro di proposito: il testo libero e l'indirizzo di origine.
--
-- La conversione del registro ha lasciato fuori il dettaglio (importi, nomi di
-- conto e stipendi in chiaro) e l'indirizzo di origine. La rinomina in pensione
-- ha tenuto le righe finché il confronto dei totali non fosse fatto, e con loro
-- questi due valori, in chiaro e senza una data in cui se ne vadano. Il
-- confronto usa identificativo, persona, azione e istante, che restano: se ne
-- vanno solo i due valori già rifiutati.
--
-- Nessun codice li legge o scrive. Togliere una colonna ricostruisce la tabella
-- in linea (ALGORITHM=INPLACE, LOCK=NONE), che ha le poche righe dello schema
-- vecchio. Ogni istruzione agisce solo se la colonna c'è, anche in
-- un'installazione nuova senza tabella. Il passo indietro non esiste nel
-- database: i valori restano solo nelle copie di sicurezza.

SET @retired_details := (SELECT COUNT(*) FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_wf_audit_log'
                           AND COLUMN_NAME = 'details');
SET @sql := IF(@retired_details = 1,
  'ALTER TABLE zz_wf_audit_log DROP COLUMN details, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @retired_address := (SELECT COUNT(*) FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_wf_audit_log'
                           AND COLUMN_NAME = 'ip_address');
SET @sql := IF(@retired_address = 1,
  'ALTER TABLE zz_wf_audit_log DROP COLUMN ip_address, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
