-- Dà alla tabella dei tentativi una chiave primaria progressiva e sposta il nome
-- del contatore in un indice unico.
--
-- Il nome del contatore è un'impronta con chiave, casuale per costruzione: come
-- chiave primaria fa entrare ogni contatore in un punto a caso, e l'indice per
-- istante dell'ultimo tentativo la ripete intera in ogni voce. Con una chiave
-- progressiva i contatori entrano in coda e l'indice si accorcia; il nome resta
-- la stessa colonna, con l'indice unico a garantire un contatore per nome.
--
-- Il codice non cambia: la scrittura usa ON DUPLICATE KEY UPDATE, che scatta
-- con qualunque indice unico, e le letture cercano per nome. Ogni scrittura che
-- trova il contatore consuma un numero progressivo, quindi la sequenza ha dei
-- buchi: con un intero a 64 bit non si esaurisce. Agisce solo se la chiave
-- primaria è ancora il nome. Il passo indietro è rimettere la chiave primaria
-- sul nome e togliere la colonna nuova.

SET @primary_key := (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION)
                     FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_attempts'
                       AND CONSTRAINT_NAME = 'PRIMARY');
SET @sql := IF(@primary_key = 'bucket_key',
  'ALTER TABLE wf_attempts DROP PRIMARY KEY, ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (id), ADD UNIQUE KEY uq_attempts_bucket (bucket_key)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
