-- Porta nel motore la stessa regola di spazio per gli altri due legami facoltativi: l'obiettivo e il conto da cui si
-- alimenta, la rata e il finanziamento che paga. Una riga che ne nomina un'altra sta nel suo stesso spazio, e il motore
-- lo pretende per ogni scrittura, comprese quelle che non passano dal codice.
--
-- La chiave composta rifiuta (RESTRICT) la cancellazione di un conto o di un finanziamento ancora nominato: chi cancella
-- scioglie prima il legame, nella stessa transazione. Svuotare la coppia (SET NULL) non si può, perché svuoterebbe anche
-- lo spazio, che non ammette il vuoto. Un legame vuoto non si controlla: obiettivi senza conto e movimenti senza
-- finanziamento restano liberi.
--
-- Prima di ogni vincolo si contano le righe che lo violerebbero; se non è zero il file si ferma su una tabella che non
-- esiste, il cui nome è il messaggio, e le righe vanno corrette a mano. Le chiavi esterne si aggiungono copiando la
-- tabella, con le scritture ferme sulla tabella copiata.
--
-- Ogni istruzione agisce solo se il suo oggetto manca, quindi il file si riesegue. Il passo indietro è togliere le due
-- chiavi composte, poi i due indici di partenza e l'indice unico di arrivo.

SET @mismatch := (SELECT COUNT(*) FROM wf_goals g JOIN wf_accounts a ON a.id = g.account_id
                  WHERE g.workspace_id <> a.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_099_obiettivo_con_conto_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @mismatch := (SELECT COUNT(*) FROM wf_recurring r JOIN wf_loans l ON l.id = r.loan_id
                  WHERE r.workspace_id <> l.workspace_id);
SET @sql := IF(@mismatch > 0,
  'SELECT 1 FROM wf_errore_migrazione_099_rata_di_altro_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La coppia di arrivo che manca: quella dei conti c'è già.

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans' AND INDEX_NAME = 'uq_loans_id_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_loans ADD UNIQUE KEY uq_loans_id_space (id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Gli indici di partenza delle chiavi composte.

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals' AND INDEX_NAME = 'idx_goals_account_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_goals ADD KEY idx_goals_account_space (account_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring' AND INDEX_NAME = 'idx_recurring_loan_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_loan_space (loan_id, workspace_id), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Le due chiavi composte.

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals' AND CONSTRAINT_NAME = 'fk_goals_account_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_goals ADD CONSTRAINT fk_goals_account_space FOREIGN KEY (account_id, workspace_id) REFERENCES wf_accounts(id, workspace_id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring' AND CONSTRAINT_NAME = 'fk_recurring_loan_space');
SET @sql := IF(@has_fk = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT fk_recurring_loan_space FOREIGN KEY (loan_id, workspace_id) REFERENCES wf_loans(id, workspace_id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
