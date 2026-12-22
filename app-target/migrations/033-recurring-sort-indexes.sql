-- Gli indici che reggono gli ordinamenti dell'elenco dei movimenti, e la
-- colonna calcolata che uno dei due porta.
--
-- Un elenco ordinabile su una colonna qualunque si legge per intero: ogni
-- ordinamento dichiarato ha il proprio indice, qui per importo e quota mensile.
--
-- La quota mensile è l'importo diviso per i mesi fra una volta e l'altra,
-- arrotondato al centesimo con il mezzo che sale, come la calcola il dominio. È
-- una colonna virtuale che il motore ricava da importo e periodicità: non occupa
-- spazio nella riga, lo occupa l'indice; aggiungerla non riscrive la tabella né
-- ferma le scritture.
--
-- La chiave: spazio, cestino, stato, verso (l'elenco mostra una sola metà di
-- ciascuna divisione), colonne di ordinamento e identificativo, che rompe la
-- parità e permette la pagina successiva. Il secondo indice porta quota e
-- importo, e regge anche la sola quota.
--
-- La vista confinata elenca le colonne per nome, quindi si riscrive qui con la
-- colonna calcolata in più, con gli stessi diritti e la stessa condizione. Il
-- passo indietro è togliere indici e colonna e riscrivere la vista senza.

SET @has_recurring_monthly := (SELECT COUNT(*) FROM information_schema.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                 AND COLUMN_NAME = 'monthly_cents');
SET @sql := IF(@has_recurring_monthly = 0,
  'ALTER TABLE wf_recurring ADD COLUMN monthly_cents BIGINT UNSIGNED GENERATED ALWAYS AS ((2 * amount_cents * (CASE frequency WHEN ''monthly'' THEN 12 WHEN ''bimonthly'' THEN 6 WHEN ''quarterly'' THEN 4 WHEN ''biannual'' THEN 2 WHEN ''annual'' THEN 1 END) + 12) DIV 24) VIRTUAL COMMENT ''quanto pesa su un mese, calcolato dal motore dall''''importo e dalla periodicità con il mezzo che sale'' AFTER amount_cents, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_recurring_sort_amount := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                     AND INDEX_NAME = 'idx_recurring_sort_amount');
SET @sql := IF(@has_recurring_sort_amount = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_sort_amount (workspace_id, deleted_at, status, direction, amount_cents, id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_recurring_sort_share := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                    AND INDEX_NAME = 'idx_recurring_sort_share');
SET @sql := IF(@has_recurring_sort_share = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_sort_share (workspace_id, deleted_at, status, direction, monthly_cents, amount_cents, id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, direction, name, amount_cents, monthly_cents, frequency,
           charge_day, charge_month, category_code, essential, status, starts_on, ends_on, notes,
           created_at, updated_at, version, public_id, deleted_at
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
