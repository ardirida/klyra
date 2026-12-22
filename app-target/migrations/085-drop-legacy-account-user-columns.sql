-- Toglie dai conti e dalle persone le colonne dello schema vecchio che nessun
-- codice legge né scrive più: il tipo e il saldo dei conti in chiaro
-- (account_type, current_balance) e il nome e lo stato delle persone
-- (full_name, is_active).
--
-- La 003 e la 004 ne hanno copiato i valori nelle colonne che il codice usa
-- (name, active, type, balance_cents), e da allora nessuna istruzione le
-- nomina: le righe nuove ricevono i default della 000. Restano nelle tabelle e,
-- per i conti, nelle due viste, con la copia vecchia ferma al giorno della
-- conversione: un saldo che non è il saldo, un tipo che non è il tipo.
--
-- Prima si ridefiniscono le due viste dei conti senza le colonne vecchie, con
-- le clausole della 037 (wf_accounts_own) e della 026 (wf_accounts_all), perché
-- il motore non ricostruisce da solo una vista che nomina una colonna tolta;
-- poi si tolgono le colonne, solo se ci sono ancora. Il passo indietro è
-- rimettere le colonne con tipi e default della 000 e le viste della 026 e
-- della 037; i valori vecchi non tornano, ma nessun codice li legge.

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_accounts_own AS
    SELECT id, workspace_id, name, sort_order, created_at,
           updated_at, type, liquid, currency, balance_cents, archived_at, version, public_id, sample
      FROM wf_accounts
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_accounts_all AS
    SELECT id, workspace_id, name, sort_order, created_at,
           updated_at, type, liquid, currency, balance_cents, archived_at, version, public_id
      FROM wf_accounts;

SET @legacy := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                  AND COLUMN_NAME IN ('account_type', 'current_balance'));
SET @sql := IF(@legacy = 2,
  'ALTER TABLE wf_accounts DROP COLUMN account_type, DROP COLUMN current_balance',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @legacy := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                  AND COLUMN_NAME IN ('full_name', 'is_active'));
SET @sql := IF(@legacy = 2,
  'ALTER TABLE wf_users DROP COLUMN full_name, DROP COLUMN is_active',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
