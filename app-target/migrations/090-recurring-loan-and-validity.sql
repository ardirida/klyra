-- Lega la rata di un finanziamento all'uscita che la fa pesare sul mese, e
-- porta la vigenza dei movimenti nell'indice del riepilogo mensile.
--
-- Il simulatore dei finanziamenti non scala niente da nessun conto: la rata
-- pesa sul mese solo se è anche un'uscita ricorrente. Dal finanziamento salvato
-- si può creare quell'uscita già compilata, e la colonna dice da quale
-- finanziamento è nata, una volta sola: l'indice unico rifiuta la seconda, così
-- un doppio invio non fa pesare la stessa rata due volte. La chiave esterna
-- svuota il legame quando il finanziamento sparisce dal cestino, e l'uscita
-- resta, perché la rata la paga ancora la persona e non il simulatore.
--
-- Il riepilogo mensile somma ora solo i movimenti in vigore nel giorno in cui
-- si guarda, cioè cominciati e non ancora finiti: inizio e fine entrano in coda
-- all'indice che lo regge, perché la lettura resti tutta dall'indice. L'indice
-- si toglie e si rifà con le due colonne in più.
--
-- La colonna nasce vuota su tutte le righe, quindi nessuna riga viola la
-- chiave nel momento in cui nasce. La chiave si aggiunge copiando la tabella con
-- le scritture ferme, come le altre chiavi esterne dei movimenti. Ogni passo
-- guarda lo stato prima di agire, e la vista confinata si riscrive con la
-- colonna nuova. Il passo indietro è togliere chiave, indice e colonna, e
-- rifare l'indice del riepilogo senza le due date.

SET @has_loan := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                    AND COLUMN_NAME = 'loan_id');
SET @sql := IF(@has_loan = 0,
  'ALTER TABLE wf_recurring ADD COLUMN loan_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''il finanziamento da cui la rata e nata, vuoto per le altre voci'' AFTER account_id, ALGORITHM=INSTANT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loan_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                        AND INDEX_NAME = 'uq_recurring_loan');
SET @sql := IF(@has_loan_key = 0,
  'ALTER TABLE wf_recurring ADD UNIQUE KEY uq_recurring_loan (loan_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loan_reference := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                              AND CONSTRAINT_NAME = 'fk_recurring_loan' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@has_loan_reference = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT fk_recurring_loan FOREIGN KEY (loan_id) REFERENCES wf_loans(id) ON DELETE SET NULL, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @groups_dated := (SELECT COUNT(*) FROM information_schema.STATISTICS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                        AND INDEX_NAME = 'idx_recurring_monthly_groups' AND COLUMN_NAME = 'ends_on');
SET @has_groups := (SELECT COUNT(*) FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND INDEX_NAME = 'idx_recurring_monthly_groups');
SET @sql := IF(@has_groups > 0 AND @groups_dated = 0,
  'ALTER TABLE wf_recurring DROP INDEX idx_recurring_monthly_groups, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_groups := (SELECT COUNT(*) FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND INDEX_NAME = 'idx_recurring_monthly_groups');
SET @sql := IF(@has_groups = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_monthly_groups (workspace_id, deleted_at, sample, direction, status, essential, frequency, amount_cents, monthly_cents, starts_on, ends_on), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, loan_id, direction, name, amount_cents, monthly_cents, frequency,
           charge_day, charge_month, category_code, essential, status, starts_on, ends_on, notes,
           created_at, updated_at, version, public_id, deleted_at, sample
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
