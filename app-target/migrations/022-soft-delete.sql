-- Dà alle quattro tabelle che una persona può cancellare dalla propria
-- interfaccia il momento in cui è stata cancellata, e l'indice con cui la
-- pulizia periodica ritrova le righe che hanno finito il tempo.
--
-- La cancellazione diventa una data scritta sulla riga: non esiste un supporto
-- a cui chiedere di rimettere a posto ciò che si è tolto per sbaglio, e una riga
-- che sparisce al primo invio sparisce per sempre. Con la data resta invisibile
-- dove era visibile e ricompare in un elenco, da cui si riporta indietro
-- finché la finestra dura.
--
-- La colonna nasce nulla e nulla resta per le righe esistenti (non cancellate):
-- nessun riempimento, e togliere la colonna riporta le tabelle a dove erano.
--
-- L'indice guarda la sola data e non il proprietario: serve alla pulizia
-- periodica, che non sa di chi cerca le righe e deve evitare la scansione
-- della tabella intera.
--
-- I conti non compaiono per scelta: non si cancellano perché i movimenti li
-- nominano, si archiviano, gesto già reversibile.

SET @has_recurring := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                         AND COLUMN_NAME = 'deleted_at');
SET @sql := IF(@has_recurring = 0,
  'ALTER TABLE wf_recurring ADD COLUMN deleted_at DATETIME NULL COMMENT ''quando e finita nel cestino, nullo se non ci sta'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_recurring_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                             AND INDEX_NAME = 'idx_recurring_deleted');
SET @sql := IF(@has_recurring_key = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_deleted (deleted_at), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_goals := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                     AND COLUMN_NAME = 'deleted_at');
SET @sql := IF(@has_goals = 0,
  'ALTER TABLE wf_goals ADD COLUMN deleted_at DATETIME NULL COMMENT ''quando e finito nel cestino, nullo se non ci sta'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_goals_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                         AND INDEX_NAME = 'idx_goals_deleted');
SET @sql := IF(@has_goals_key = 0,
  'ALTER TABLE wf_goals ADD KEY idx_goals_deleted (deleted_at), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_scenarios := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                         AND COLUMN_NAME = 'deleted_at');
SET @sql := IF(@has_scenarios = 0,
  'ALTER TABLE wf_scenarios ADD COLUMN deleted_at DATETIME NULL COMMENT ''quando e finito nel cestino, nullo se non ci sta'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_scenarios_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                             AND INDEX_NAME = 'idx_scenarios_deleted');
SET @sql := IF(@has_scenarios_key = 0,
  'ALTER TABLE wf_scenarios ADD KEY idx_scenarios_deleted (deleted_at), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loans := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                     AND COLUMN_NAME = 'deleted_at');
SET @sql := IF(@has_loans = 0,
  'ALTER TABLE wf_loans ADD COLUMN deleted_at DATETIME NULL COMMENT ''quando e finito nel cestino, nullo se non ci sta'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loans_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                         AND INDEX_NAME = 'idx_loans_deleted');
SET @sql := IF(@has_loans_key = 0,
  'ALTER TABLE wf_loans ADD KEY idx_loans_deleted (deleted_at), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
