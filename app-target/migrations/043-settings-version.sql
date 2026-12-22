-- Dà alla tabella dei parametri dello spazio la colonna di revisione che ogni
-- altra tabella scrivibile porta già.
--
-- La revisione è la condizione dentro la UPDATE: senza, due schede aperte sulle
-- impostazioni, o due membri dello stesso spazio, si cancellano a vicenda i
-- numeri del piano. Qui pesa più che altrove: reddito, mensilità, mesi di fondo,
-- rendimento e valuta sono il denominatore di ogni misura, e una modifica
-- perduta sposta ogni proiezione senza che nessuno se ne accorga.
--
-- Le righe esistenti ricevono la prima revisione dal valore predefinito. La
-- vista confinata si ridefinisce perché elenca le colonne una per una.
--
-- Il passo indietro è togliere la colonna e ridefinire la vista come la 026.

SET @had_version := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                       AND COLUMN_NAME = 'version');
SET @sql := IF(@had_version = 0,
  'ALTER TABLE wf_settings ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''concorrenza ottimistica'', ALGORITHM = INSTANT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_settings_own AS
    SELECT workspace_id, net_income_cents, payments_per_year, inflation_bp, return_bp,
           emergency_fund_months, currency, created_at, updated_at, version
      FROM wf_settings
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
