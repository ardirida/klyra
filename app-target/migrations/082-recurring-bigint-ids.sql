-- Porta a BIGINT UNSIGNED l'identificativo dei movimenti e le due colonne che
-- lo nominano, come l'identificativo dello storico degli importi e quello del
-- registro delle azioni già sono.
--
-- wf_recurring.id è INT UNSIGNED: poco più di quattro miliardi di valori, e il
-- contatore non torna indietro. Ogni movimento ne consuma uno, compresi esempi
-- e righe svuotate dal cestino, e in fondo al tipo ogni INSERT fallisce per
-- tutti gli spazi. Il margine oggi è enorme, ma la copia costa di più ogni anno.
--
-- Le due colonne che nominano il movimento (wf_amount_history.recurring_id e
-- wf_recurring_labels.recurring_id) cambiano insieme, perché il motore rifiuta
-- un legame fra interi di ampiezza diversa: si tolgono i due legami, si allarga
-- la chiave, poi ogni figlia allarga la colonna e rimette il legame.
--
-- Il cambio di tipo è una copia (ALGORITHM=COPY, LOCK=SHARED): le scritture
-- aspettano, quindi va applicata con poco traffico. La copia conserva il
-- contatore AUTO_INCREMENT. Ogni istruzione salta il passo già fatto, e il file
-- si riesegue dopo un'interruzione a metà. Il passo indietro è la stessa
-- sequenza verso INT UNSIGNED, possibile solo finché nessun identificativo
-- supera 4294967295.

SET @recurring_int := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                         AND COLUMN_NAME = 'id' AND DATA_TYPE = 'int');
SET @history_int := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                       AND COLUMN_NAME = 'recurring_id' AND DATA_TYPE = 'int');
SET @labels_int := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels'
                      AND COLUMN_NAME = 'recurring_id' AND DATA_TYPE = 'int');

SET @history_link := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                      WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                        AND CONSTRAINT_NAME = 'fk_amount_history_recurring'
                        AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@history_link = 1 AND @history_int = 1,
  'ALTER TABLE wf_amount_history DROP FOREIGN KEY fk_amount_history_recurring, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @labels_link := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels'
                       AND CONSTRAINT_NAME = 'fk_recurring_labels_movement'
                       AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@labels_link = 1 AND @labels_int = 1,
  'ALTER TABLE wf_recurring_labels DROP FOREIGN KEY fk_recurring_labels_movement, ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@recurring_int = 1,
  'ALTER TABLE wf_recurring MODIFY COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@history_int = 1,
  'ALTER TABLE wf_amount_history MODIFY COLUMN recurring_id BIGINT UNSIGNED NOT NULL, ADD CONSTRAINT fk_amount_history_recurring FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@labels_int = 1,
  'ALTER TABLE wf_recurring_labels MODIFY COLUMN recurring_id BIGINT UNSIGNED NOT NULL, ADD CONSTRAINT fk_recurring_labels_movement FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @history_link := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                      WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                        AND CONSTRAINT_NAME = 'fk_amount_history_recurring'
                        AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@history_link = 0,
  'ALTER TABLE wf_amount_history ADD CONSTRAINT fk_amount_history_recurring FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @labels_link := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring_labels'
                       AND CONSTRAINT_NAME = 'fk_recurring_labels_movement'
                       AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@labels_link = 0,
  'ALTER TABLE wf_recurring_labels ADD CONSTRAINT fk_recurring_labels_movement FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
