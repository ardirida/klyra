-- Dà al conto la data in cui la chiusura è stata chiesta, e ai collegamenti a
-- uso singolo il tipo che permette di annullarla.
--
-- La chiusura non è una cancellazione immediata, ed è voluto: chi chiude lo fa
-- a volte per stanchezza, a volte perché qualcun altro è entrato al posto suo,
-- e la finestra di ripensamento è la sola cosa fra un accesso rubato e la
-- perdita di tutto. Da subito il conto smette di funzionare, le sessioni si
-- chiudono e la cache si svuota; le righe spariscono alla fine della finestra.
--
-- La colonna nuova distingue un conto chiuso da uno disattivato per altra
-- ragione: la colonna che dice se è utilizzabile non dice né quando né perché.
--
-- Il tipo di collegamento porta l'annullamento nella posta, perché un conto
-- chiuso non entra più. La condizione confronta il tipo della colonna con il
-- testo del valore nuovo: una enumerazione non ha una riga di
-- information_schema per valore. Ogni guardia pretende anche che la tabella
-- esista, perché colonna e tabella assenti hanno entrambe zero righe.
--
-- Il passo indietro è togliere la colonna e riportare l'enumerazione ai
-- quattro valori di prima, dopo aver tolto le righe che portano il nuovo.

SET @users_table := (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users');

SET @had_closed := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'closed_at');
SET @sql := IF(@users_table = 1 AND @had_closed = 0,
  'ALTER TABLE wf_users ADD COLUMN closed_at DATETIME NULL COMMENT ''quando la chiusura e stata chiesta''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'indice serve alla ripulitura che cerca conti chiusi a finestra scaduta,
-- senza sapere chi siano: altrimenti leggerebbe l'intera tabella a ogni passaggio.
SET @had_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                     AND INDEX_NAME = 'idx_users_closed');
SET @has_closed := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'closed_at');
SET @sql := IF(@has_closed = 1 AND @had_index = 0,
  'ALTER TABLE wf_users ADD KEY idx_users_closed (closed_at)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_restore := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                       AND COLUMN_NAME = 'type'
                       AND COLUMN_TYPE LIKE '%account_restore%');
SET @tokens_table := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens');
SET @sql := IF(@tokens_table = 1 AND @has_restore = 0,
  'ALTER TABLE wf_tokens MODIFY COLUMN type ENUM(''email_verify'',''password_reset'',''email_change'',''second_factor'',''account_restore'') NOT NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
