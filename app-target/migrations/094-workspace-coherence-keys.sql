-- Porta nel motore la regola che la barriera dello spazio presuppone e che nessun vincolo imponeva: una riga che ne
-- nomina un'altra dello stesso dominio sta nello stesso spazio. Il movimento e il suo conto, lo storico degli importi e
-- il suo movimento, il legame fra movimento ed etichetta e le due righe che collega.
--
-- Le viste confinate controllano lo spazio della riga che si scrive, non quello della riga nominata: un movimento dello
-- spazio A con il conto dello spazio B passa il controllo della vista, perché la sua colonna dello spazio vale A. Oggi lo
-- impedisce il codice, che cerca il conto attraverso la propria vista; con questi vincoli lo impedisce anche il motore,
-- per ogni scrittura, comprese quelle che non passano dal codice.
--
-- Ogni chiave composta nomina la coppia (identificativo, spazio) della riga di arrivo, che riceve un indice unico su
-- quella coppia: l'identificativo è già unico da solo, quindi l'indice non aggiunge nessuna regola, serve perché il
-- motore accetti la chiave. Le regole di cancellazione sono quelle delle chiavi semplici che affiancano: RESTRICT dal
-- movimento al conto, CASCADE per storico e legami. Obiettivi e finanziamenti restano fuori: le loro chiavi verso conto e
-- finanziamento svuotano la colonna alla cancellazione (SET NULL), e una chiave composta svuoterebbe anche lo spazio,
-- che non ammette il vuoto.
--
-- Prima di ogni vincolo si contano le righe che lo violerebbero; se non è zero il file si ferma su una tabella che non
-- esiste, il cui nome è il messaggio, e le righe vanno corrette a mano. Le chiavi esterne si aggiungono copiando la
-- tabella, con le scritture ferme sulla tabella copiata: le tabelle sono piccole, ma la durata va misurata prima del
-- rilascio. Le chiavi semplici e i loro indici restano dove sono: il file aggiunge e non toglie.
--
-- Ogni istruzione agisce solo se il suo oggetto manca, quindi il file si riesegue. Il passo indietro è togliere le
-- quattro chiavi composte, poi gli indici di partenza e gli indici unici di arrivo che il file ha aggiunto.

SET @mismatch := (SELECT COUNT(*) FROM wf_recurring r JOIN wf_accounts a ON a.id = r.account_id
                  WHERE r.workspace_id <> a.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_094_movimento_con_conto_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @mismatch := (SELECT COUNT(*) FROM wf_amount_history h JOIN wf_recurring r ON r.id = h.recurring_id
                  WHERE h.workspace_id <> r.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_094_storico_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @mismatch := (SELECT COUNT(*) FROM wf_recurring_labels x JOIN wf_recurring r ON r.id = x.recurring_id
                  WHERE x.workspace_id <> r.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_094_legame_con_movimento_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @mismatch := (SELECT COUNT(*) FROM wf_recurring_labels x JOIN wf_labels l ON l.id = x.label_id
                  WHERE x.workspace_id <> l.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_094_legame_con_etichetta_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Le coppie di arrivo.

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts' AND INDEX_NAME = 'uq_accounts_id_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_accounts ADD UNIQUE KEY uq_accounts_id_space (id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring' AND INDEX_NAME = 'uq_recurring_id_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring ADD UNIQUE KEY uq_recurring_id_space (id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_labels' AND INDEX_NAME = 'uq_labels_id_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_labels ADD UNIQUE KEY uq_labels_id_space (id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Gli indici di partenza delle chiavi composte.

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring' AND INDEX_NAME = 'idx_recurring_account_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_account_space (account_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history' AND INDEX_NAME = 'idx_amount_history_recurring_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_amount_history ADD KEY idx_amount_history_recurring_space (recurring_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels' AND INDEX_NAME = 'idx_recurring_labels_movement_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring_labels ADD KEY idx_recurring_labels_movement_space (recurring_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels' AND INDEX_NAME = 'idx_recurring_labels_label_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring_labels ADD KEY idx_recurring_labels_label_space (label_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Le quattro chiavi composte.

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring' AND CONSTRAINT_NAME = 'fk_recurring_account_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT fk_recurring_account_space FOREIGN KEY (account_id, workspace_id) REFERENCES wf_accounts(id, workspace_id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history' AND CONSTRAINT_NAME = 'fk_amount_history_recurring_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_amount_history ADD CONSTRAINT fk_amount_history_recurring_space FOREIGN KEY (recurring_id, workspace_id) REFERENCES wf_recurring(id, workspace_id) ON DELETE CASCADE, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels' AND CONSTRAINT_NAME = 'fk_recurring_labels_movement_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_recurring_labels ADD CONSTRAINT fk_recurring_labels_movement_space FOREIGN KEY (recurring_id, workspace_id) REFERENCES wf_recurring(id, workspace_id) ON DELETE CASCADE, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels' AND CONSTRAINT_NAME = 'fk_recurring_labels_label_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_recurring_labels ADD CONSTRAINT fk_recurring_labels_label_space FOREIGN KEY (label_id, workspace_id) REFERENCES wf_labels(id, workspace_id) ON DELETE CASCADE, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
