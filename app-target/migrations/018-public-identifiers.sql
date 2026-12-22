-- Dà alle cinque tabelle che l'utente nomina dal proprio browser un secondo
-- identificativo, sorteggiato, distinto dalla chiave primaria.
--
-- Un progressivo rivela quante righe c'erano prima e qual è l'indirizzo della
-- prossima: con più proprietari non può più essere l'indirizzo di una risorsa.
-- Dentro il database continua a legare le tabelle; fuori si nomina questa colonna.
--
-- Sedici caratteri di un alfabeto di trentadue (ottanta bit), senza zero, uno,
-- I e O che si confondono. L'alfabeto sta scritto una volta sola: una copia
-- diversa produrrebbe righe che l'applicazione non riconosce. Il sorteggio è
-- quello del server e non RAND(), prevedibile; ogni carattere nasce da un byte
-- modulo trentadue, che divide 256 senza resto, quindi senza distorsione.
--
-- I quattro passi per tabella non sono scambiabili: la colonna nasce nulla, il
-- riempimento dà un valore alle righe esistenti, l'indice unico arriva quando i
-- valori ci sono tutti, il divieto di nullo per ultimo. Il riempimento tocca
-- solo le righe senza valore, quindi rieseguire non cambia indirizzi pubblicati.
SET @alphabet := '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

SET @had_public := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'public_id');
SET @sql := IF(@had_public = 0,
  'ALTER TABLE wf_accounts ADD COLUMN public_id CHAR(16) NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il riempimento va a lotti di mille righe, qui e per le altre quattro tabelle:
-- l'UPDATE termina con LIMIT e l'esecutore la ripete finché tocca righe, e la
-- condizione sulle righe ancora vuote è ciò che fa finire il ciclo.
UPDATE wf_accounts SET public_id = CONCAT(
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1)
  )
  WHERE public_id IS NULL LIMIT 1000;

SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                     AND INDEX_NAME = 'uq_accounts_public');
SET @sql := IF(@had_index = 0,
  'ALTER TABLE wf_accounts ADD UNIQUE KEY uq_accounts_public (public_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                       AND COLUMN_NAME = 'public_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_nullable = 1,
  'ALTER TABLE wf_accounts MODIFY COLUMN public_id CHAR(16) NOT NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_public := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'public_id');
SET @sql := IF(@had_public = 0,
  'ALTER TABLE wf_recurring ADD COLUMN public_id CHAR(16) NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE wf_recurring SET public_id = CONCAT(
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1)
  )
  WHERE public_id IS NULL LIMIT 1000;

SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                     AND INDEX_NAME = 'uq_recurring_public');
SET @sql := IF(@had_index = 0,
  'ALTER TABLE wf_recurring ADD UNIQUE KEY uq_recurring_public (public_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                       AND COLUMN_NAME = 'public_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_nullable = 1,
  'ALTER TABLE wf_recurring MODIFY COLUMN public_id CHAR(16) NOT NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_public := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                      AND COLUMN_NAME = 'public_id');
SET @sql := IF(@had_public = 0,
  'ALTER TABLE wf_goals ADD COLUMN public_id CHAR(16) NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE wf_goals SET public_id = CONCAT(
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1)
  )
  WHERE public_id IS NULL LIMIT 1000;

SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                     AND INDEX_NAME = 'uq_goals_public');
SET @sql := IF(@had_index = 0,
  'ALTER TABLE wf_goals ADD UNIQUE KEY uq_goals_public (public_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                       AND COLUMN_NAME = 'public_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_nullable = 1,
  'ALTER TABLE wf_goals MODIFY COLUMN public_id CHAR(16) NOT NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_public := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                      AND COLUMN_NAME = 'public_id');
SET @sql := IF(@had_public = 0,
  'ALTER TABLE wf_scenarios ADD COLUMN public_id CHAR(16) NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE wf_scenarios SET public_id = CONCAT(
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1)
  )
  WHERE public_id IS NULL LIMIT 1000;

SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                     AND INDEX_NAME = 'uq_scenarios_public');
SET @sql := IF(@had_index = 0,
  'ALTER TABLE wf_scenarios ADD UNIQUE KEY uq_scenarios_public (public_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                       AND COLUMN_NAME = 'public_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_nullable = 1,
  'ALTER TABLE wf_scenarios MODIFY COLUMN public_id CHAR(16) NOT NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_public := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'public_id');
SET @sql := IF(@had_public = 0,
  'ALTER TABLE wf_loans ADD COLUMN public_id CHAR(16) NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE wf_loans SET public_id = CONCAT(
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1),
    SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1), SUBSTRING(@alphabet, 1 + (ASCII(RANDOM_BYTES(1)) % 32), 1)
  )
  WHERE public_id IS NULL LIMIT 1000;

SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                     AND INDEX_NAME = 'uq_loans_public');
SET @sql := IF(@had_index = 0,
  'ALTER TABLE wf_loans ADD UNIQUE KEY uq_loans_public (public_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                       AND COLUMN_NAME = 'public_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_nullable = 1,
  'ALTER TABLE wf_loans MODIFY COLUMN public_id CHAR(16) NOT NULL COMMENT ''identificativo esterno sorteggiato'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
