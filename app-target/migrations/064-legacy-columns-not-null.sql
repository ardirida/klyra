-- Rende obbligatori gli istanti di nascita e di modifica e la posizione dei
-- conti sulle tre tabelle che vengono dallo schema vecchio: conti,
-- finanziamenti e persone.
--
-- Lo schema vecchio li aveva con il loro default e senza obbligo, e le
-- migrazioni successive non sono tornate su quelle colonne. Il codice le tratta
-- come sempre presenti: un conto con la posizione vuota salirebbe in testa a
-- ogni elenco, perché il motore mette il vuoto prima di ogni numero.
--
-- Cambia solo l'obbligo. Il motore ricostruisce la tabella sul posto, senza
-- fermare le scritture, e rifiuta l'operazione se trova una riga vuota: la
-- migrazione si ferma e le righe vanno riempite prima. Ogni istruzione agisce
-- solo se una colonna è ancora facoltativa. Il passo indietro è la stessa
-- coppia di istruzioni senza NOT NULL.

SET @nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                    AND COLUMN_NAME IN ('created_at', 'updated_at', 'sort_order')
                    AND IS_NULLABLE = 'YES');
SET @sql := IF(@nullable > 0,
  'ALTER TABLE wf_accounts MODIFY COLUMN sort_order INT NOT NULL DEFAULT 0, MODIFY COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, MODIFY COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                    AND COLUMN_NAME = 'created_at' AND IS_NULLABLE = 'YES');
SET @sql := IF(@nullable > 0,
  'ALTER TABLE wf_loans MODIFY COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                    AND COLUMN_NAME IN ('created_at', 'updated_at')
                    AND IS_NULLABLE = 'YES');
SET @sql := IF(@nullable > 0,
  'ALTER TABLE wf_users MODIFY COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, MODIFY COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
