-- L'indice che regge il riepilogo mensile dei movimenti.
--
-- Il riepilogo per verso, stato, necessità e periodicità si legge a ogni
-- apertura del quadro, dell'elenco e degli scenari. Nessun indice porta le
-- righe in quell'ordine: il motore le raccoglie tutte, torna alla riga di
-- ciascuna e le raggruppa in una tabella temporanea (duemila letture al tetto).
--
-- La chiave: spazio, cestino e campione (uguaglianze), le quattro colonne del
-- raggruppamento nell'ordine in cui la lettura le nomina, e in coda importo e
-- quota mensile, perché le due somme si leggano dall'indice senza tornare alla
-- riga. Costa in scrittura e in spazio.
--
-- Il passo indietro è togliere l'indice: il riepilogo risponde con la temporanea.

SET @has_recurring_monthly_groups := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                        AND INDEX_NAME = 'idx_recurring_monthly_groups');
SET @sql := IF(@has_recurring_monthly_groups = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_monthly_groups (workspace_id, deleted_at, sample, direction, status, essential, frequency, amount_cents, monthly_cents)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
