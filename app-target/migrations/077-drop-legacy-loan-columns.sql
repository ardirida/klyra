-- Toglie dai finanziamenti le quattro colonne dello schema vecchio: capitale,
-- tasso, durata e spese scritti in valuta con due decimali.
--
-- La 004 le ha convertite in centesimi e punti base nelle colonne che il codice
-- usa, e da allora nessuno le legge né le scrive: le righe nuove ricevono i
-- default della 012. Restano nella tabella e nella vista confinata, con segno e
-- senza vincolo, accanto alle colonne vive che il dominio tiene non negative: la
-- stessa grandezza scritta due volte, e la copia vecchia accetta ciò che il
-- dominio esclude.
--
-- Prima si ridefinisce la vista confinata senza le quattro colonne, con le
-- clausole della 026, perché il motore non ricostruisce da solo una vista che
-- nomina una colonna tolta; poi si tolgono le colonne, solo se ci sono ancora.
-- Dopo questa la 026, rieseguita da sola, non troverebbe le colonne che la sua
-- vista nomina: il registro delle migrazioni non la riesegue. Il passo indietro
-- è rimettere le colonne con tipi e default della 000 e della 012 e la vista
-- della 026; i valori vecchi non tornano, ma nessun codice li legge.

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_loans_own AS
    SELECT id, workspace_id, name,
           created_at, principal_cents, rate_bp, term_months, fees_cents, starts_on, version,
           public_id, deleted_at
      FROM wf_loans
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

SET @legacy := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                  AND COLUMN_NAME IN ('principal', 'annual_rate', 'duration_months', 'opening_fees'));
SET @sql := IF(@legacy = 4,
  'ALTER TABLE wf_loans DROP COLUMN principal, DROP COLUMN annual_rate, DROP COLUMN duration_months, DROP COLUMN opening_fees',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
