-- Dà alla tabella delle sessioni una chiave primaria progressiva e sposta
-- l'impronta dell'identificativo di sessione in un indice unico.
--
-- La chiave primaria decide l'ordine delle righe e ogni altro indice la ripete
-- in ogni voce. Con l'impronta, casuale per costruzione, ogni sessione nuova
-- entra in un punto a caso e i due indici portano sessantaquattro caratteri per
-- voce invece di otto byte. Con una chiave progressiva le sessioni entrano in
-- coda e gli indici si accorciano; l'impronta resta la stessa colonna, con
-- l'indice unico che garantisce che due sessioni non la condividano.
--
-- Il codice non cambia: inserisce nominando le colonne e cerca per impronta.
-- Ogni lettura per impronta attraversa l'indice unico e poi la chiave
-- raggruppata: il prezzo della forma, da misurare insieme al guadagno sulle
-- scritture prima del rilascio. Agisce solo se la chiave primaria è ancora
-- l'impronta; il motore ricostruisce la tabella e numera le righe. Il passo
-- indietro è rimettere la chiave primaria sull'impronta e togliere la colonna.

SET @primary_key := (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION)
                     FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                       AND CONSTRAINT_NAME = 'PRIMARY');
SET @sql := IF(@primary_key = 'id',
  'ALTER TABLE wf_sessions DROP PRIMARY KEY, ADD COLUMN seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (seq), ADD UNIQUE KEY uq_sessions_id (id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
