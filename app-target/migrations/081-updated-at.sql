-- Dà a obiettivi, finanziamenti e scenari l'istante dell'ultima modifica, che
-- conti, movimenti, etichette, spazi, appartenenze, inviti, richieste di
-- consenso e impostazioni portano già.
--
-- La revisione conta le modifiche e non dice quando avvengono, e il registro
-- delle azioni parla per persona e non per riga, dura ventiquattro mesi e tace
-- se la sua scrittura fallisce. La colonna la tiene il motore, anche per le
-- UPDATE dalle viste confinate, che non cambiano: elencano le colonne per nome.
-- Le righe esistenti ricevono l'istante della migrazione.
--
-- Ogni ALTER dichiara ALGORITHM e LOCK; fa eccezione wf_scenarios, che ha una
-- colonna virtuale: il motore aggiunge una colonna solo copiando, con le
-- scritture ferme in una tabella piccola. Ogni istruzione guarda prima
-- information_schema e pretende che la tabella esista.
--
-- Il passo indietro è togliere le tre colonne (DROP COLUMN updated_at).

SET @goals_table := (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals');
SET @goals_updated := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                         AND COLUMN_NAME = 'updated_at');
SET @sql := IF(@goals_table = 1 AND @goals_updated = 0,
  'ALTER TABLE wf_goals ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT ''ultima modifica della riga, tenuta dal motore'' AFTER created_at, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @loans_table := (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans');
SET @loans_updated := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                         AND COLUMN_NAME = 'updated_at');
SET @sql := IF(@loans_table = 1 AND @loans_updated = 0,
  'ALTER TABLE wf_loans ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT ''ultima modifica della riga, tenuta dal motore'' AFTER created_at, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @scenarios_table := (SELECT COUNT(*) FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios');
SET @scenarios_updated := (SELECT COUNT(*) FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                             AND COLUMN_NAME = 'updated_at');
SET @sql := IF(@scenarios_table = 1 AND @scenarios_updated = 0,
  'ALTER TABLE wf_scenarios ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT ''ultima modifica della riga, tenuta dal motore'' AFTER created_at, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
