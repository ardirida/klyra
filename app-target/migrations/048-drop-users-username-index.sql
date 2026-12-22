-- Toglie dalle persone l'indice unico sul nome utente dello schema vecchio.
--
-- Il vincolo serviva finché l'applicazione vecchia e quella nuova scrivevano
-- sulla stessa tabella: la vecchia riconosceva chi entra per nome utente. Ora
-- nessuna interrogazione nomina la colonna e nessuna registrazione la scrive,
-- quindi l'indice costa soltanto, a ogni persona che si registra.
--
-- La colonna resta con i suoi valori: toglierla è la dismissione dello schema
-- vecchio, una decisione che non spetta a questo file. Togliere un indice
-- secondario non riscrive la tabella e non ferma le scritture.
--
-- Il passo indietro è ricreare l'indice unico sulla colonna username; i valori
-- presenti sono ancora distinti, perché nessuno li ha scritti dopo.

SET @has_username_unique := (SELECT COUNT(*) FROM information_schema.STATISTICS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                               AND INDEX_NAME = 'username');
SET @sql := IF(@has_username_unique > 0,
  'ALTER TABLE wf_users DROP INDEX username',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
