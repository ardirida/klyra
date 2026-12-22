-- Dà a wf_operations una chiave primaria progressiva e sposta l'identificativo
-- di operazione in un indice unico.
--
-- La chiave primaria di InnoDB è l'indice raggruppato, e ogni indice
-- secondario la ripete in ogni voce. L'identificativo di operazione è un UUID
-- v4, sorteggiato: come chiave ogni scrittura cade in un punto a caso, le pagine
-- si spezzano e restano mezze vuote, e gli indici portano trentasei caratteri
-- per voce invece di otto byte. Con una chiave progressiva le righe si
-- accodano; l'unicità resta garantita dall'indice unico.
--
-- Il comportamento non cambia. La lettura con FOR UPDATE di Operations blocca lo
-- spazio dell'indice unico come oggi blocca quello della chiave primaria, quindi
-- due invii simultanei restano serializzati, e un inserimento doppio fallisce
-- con lo stesso errore di chiave duplicata.
--
-- Aggiungere una colonna AUTO_INCREMENT ricostruisce la tabella e non lascia
-- passare le scritture (LOCK=SHARED): tiene al più un giorno di operazioni per
-- persona, quindi la copia è breve. Un motore che rifiutasse la ricostruzione in
-- linea darebbe l'errore 1846. Il passo indietro è DROP COLUMN id, DROP INDEX
-- uq_operations_key e ADD PRIMARY KEY (bucket_key).

SET @operations_table := (SELECT COUNT(*) FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_operations');
SET @operations_id := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_operations'
                         AND COLUMN_NAME = 'id');
SET @sql := IF(@operations_table = 1 AND @operations_id = 0,
  'ALTER TABLE wf_operations DROP PRIMARY KEY, ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (id), ADD UNIQUE KEY uq_operations_key (bucket_key), ALGORITHM=INPLACE, LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
