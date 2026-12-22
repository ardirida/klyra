-- Dà alle tre tabelle che l'avvio guidato può riempire di esempio, cioè i
-- conti, i movimenti e gli obiettivi, il segno che una riga è nata come
-- esempio e non è stata scritta da una persona.
--
-- Il segno si mette alla nascita e non si ricava dopo: un esempio si riconosce
-- dal nome solo finché nessuno lo rinomina, e il comando che toglie gli esempi
-- deve toccare quelle righe e nessun'altra. Per la stessa ragione i numeri di
-- sintesi e le previsioni lasciano fuori le righe segnate: una previsione da una
-- storia inventata racconterebbe un futuro di nessuno.
--
-- La colonna nasce a zero e zero resta per le righe esistenti, scritte da una
-- persona: nessun riempimento, passo reversibile. Le tre viste confinate si
-- ridefiniscono perché nominano le colonne una per una: una vista che dicesse
-- "tutto" farebbe passare anche la colonna che qualcuno aggiunge senza pensarci.

SET @has_accounts := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                        AND COLUMN_NAME = 'sample');
SET @sql := IF(@has_accounts = 0,
  'ALTER TABLE wf_accounts ADD COLUMN sample TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 se la riga e nata come esempio dell''''avvio guidato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_recurring := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                         AND COLUMN_NAME = 'sample');
SET @sql := IF(@has_recurring = 0,
  'ALTER TABLE wf_recurring ADD COLUMN sample TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 se la riga e nata come esempio dell''''avvio guidato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_goals := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                     AND COLUMN_NAME = 'sample');
SET @sql := IF(@has_goals = 0,
  'ALTER TABLE wf_goals ADD COLUMN sample TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 se la riga e nata come esempio dell''''avvio guidato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_accounts_own AS
    SELECT id, workspace_id, name, account_type, current_balance, sort_order, created_at,
           updated_at, type, liquid, currency, balance_cents, archived_at, version, public_id, sample
      FROM wf_accounts
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, direction, name, amount_cents, monthly_cents, frequency,
           charge_day, charge_month, category_code, essential, status, starts_on, ends_on, notes,
           created_at, updated_at, version, public_id, deleted_at, sample
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_goals_own AS
    SELECT id, workspace_id, name, amount_cents, due_on, account_id, status, created_at, version,
           public_id, deleted_at, sample
      FROM wf_goals
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
