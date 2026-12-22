-- Ricorda sull'entrata la risposta di chi ha detto che non è lo stipendio.
--
-- Lo stipendio sta nelle impostazioni e conta da lì. Un'entrata che gli somiglia,
-- per nome o per importo, fa nascere una domanda quando si scrive e un avviso nel
-- quadro, perché scritta due volte lo farebbe contare due volte. Ma un'entrata
-- può somigliare allo stipendio senza esserlo, come lo stipendio di un'altra
-- persona di casa: senza un posto dove ricordare la risposta, la domanda si
-- ripeteva e l'avviso restava acceso per sempre.
--
-- La colonna nasce a zero su tutte le righe, cioè nessuna risposta data, e la
-- versione precedente la ignora: scrive le sue righe senza nominarla, e prendono
-- lo zero. La vista confinata si riscrive con la colonna nuova.
--
-- Il file è rieseguibile: la colonna nasce solo se manca, la vista si riscrive
-- uguale. Il passo indietro è riscrivere la vista senza la colonna e togliere la
-- colonna.

SET @has_answer := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'distinct_from_salary');
SET @sql := IF(@has_answer = 0,
  'ALTER TABLE wf_recurring ADD COLUMN distinct_from_salary TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 se chi la possiede ha detto che questa entrata non è lo stipendio delle impostazioni'' AFTER essential, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, loan_id, direction, name, amount_cents, monthly_cents, frequency,
           charge_day, charge_month, category_code, essential, distinct_from_salary, status, starts_on, ends_on, notes,
           created_at, updated_at, version, public_id, deleted_at, sample
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
