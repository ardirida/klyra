-- Toglie le colonne che la 025 ha sostituito e che non hanno più lettori:
-- user_id su conti, movimenti, obiettivi, scenari e finanziamenti, e user_id,
-- theme e max_sessions sui parametri dello spazio.
-- Ritorno: il ripristino del backup preso prima del rilascio
-- (deploy/backup/backup.sh). Le colonne non si ricostruiscono dalle
-- appartenenze appena uno spazio ha più di un membro.
--
-- È il passo che contrae: finché la colonna vecchia resta, la revisione
-- precedente la legge. Si applica solo quando nessun codice in servizio legge
-- più user_id, ed è distruttivo (serve --allow-destructive=1).
--
-- Prima di togliere, conta: ogni riga deve nominare uno spazio che esiste; se
-- non è zero il file si ferma (tabella inesistente provocata, il cui nome è il
-- messaggio). Le ALTER dichiarano ALGORITHM e LOCK e vanno in linea, tranne
-- per wf_recurring: con la colonna virtuale monthly_cents il motore toglie una
-- colonna solo copiando, dichiarato per nome con le scritture ferme, come la 082.

SET @orphans := (SELECT COUNT(*) FROM wf_accounts t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_conti_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_accounts DROP COLUMN user_id, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @orphans := (SELECT COUNT(*) FROM wf_recurring t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_movimenti_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_recurring DROP COLUMN user_id, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @orphans := (SELECT COUNT(*) FROM wf_goals t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_obiettivi_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_goals DROP COLUMN user_id, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @orphans := (SELECT COUNT(*) FROM wf_scenarios t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_scenari_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_scenarios DROP COLUMN user_id, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @orphans := (SELECT COUNT(*) FROM wf_loans t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_finanziamenti_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_loans DROP COLUMN user_id, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @orphans := (SELECT COUNT(*) FROM wf_settings t
                 LEFT JOIN wf_workspaces w ON w.id = t.workspace_id
                 WHERE w.id IS NULL);
SET @sql := IF(@orphans > 0,
  'SELECT 1 FROM wf_errore_contrazione_042_parametri_senza_spazio',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_settings DROP COLUMN user_id, DROP COLUMN theme, DROP COLUMN max_sessions, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
