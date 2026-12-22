-- Dà al conto il posto dove tenere un indirizzo chiesto ma non ancora
-- confermato, e ai collegamenti a uso singolo il tipo che annulla il cambio.
--
-- Il cambio è a due passi: il primo scrive qui l'indirizzo nuovo e non tocca
-- quello in uso, finché la conferma non arriva dalla casella nuova. È la sola
-- forma che non chiude fuori chi sbaglia a digitare, errore facile e senza
-- rimedio, perché passerebbe da una casella che non esiste.
--
-- La colonna non è unica, ed è deliberato: due persone possono chiedere lo
-- stesso indirizzo, e a stabilire chi lo ottiene è la conferma, dove il vincolo
-- della colonna in uso rifiuta il secondo. Un vincolo qui direbbe al primo che
-- l'indirizzo è già stato chiesto da qualcuno.
--
-- Il tipo di collegamento va al vecchio indirizzo: chi non ha chiesto il
-- cambio deve poterlo fermare dalla casella che sta già leggendo. La condizione
-- confronta il tipo della colonna con il testo del valore nuovo: una
-- enumerazione non ha una riga di information_schema per valore.
--
-- Il passo indietro è togliere la colonna e riportare l'enumerazione ai valori
-- di prima: l'indirizzo che vale resta sempre nella colonna di sempre.

SET @users_table := (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users');

SET @had_pending := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                       AND COLUMN_NAME = 'pending_email');
SET @sql := IF(@users_table = 1 AND @had_pending = 0,
  'ALTER TABLE wf_users ADD COLUMN pending_email VARCHAR(190) NULL COMMENT ''chiesto e non ancora confermato, non unico'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_cancel := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                      AND COLUMN_NAME = 'type'
                      AND COLUMN_TYPE LIKE '%email_change_cancel%');
SET @tokens_table := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens');
-- Il valore entra a metà lista e non in coda: il motore rinumera i valori e
-- ricostruisce la tabella con la copia, fermando le scritture su wf_tokens per
-- un tempo proporzionale alle righe. Lo si dichiara invece di lasciarlo al motore.
SET @sql := IF(@tokens_table = 1 AND @has_cancel = 0,
  'ALTER TABLE wf_tokens MODIFY COLUMN type ENUM(''email_verify'',''password_reset'',''email_change'',''email_change_cancel'',''second_factor'',''account_restore'',''session_revoke'') NOT NULL, ALGORITHM=COPY, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
