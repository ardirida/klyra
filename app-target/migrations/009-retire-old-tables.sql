-- Manda in pensione le tre tabelle del vecchio schema che una tabella nuova ha
-- sostituito per intero, dando loro un prefisso invece di eliminarle.
--
-- Sono tre e non sei: le altre tre di partenza hanno cambiato forma restando al
-- loro posto e altre tabelle le nominano nelle chiavi esterne. Queste non hanno
-- più lettori: ricorrenze, impostazioni ed eventi vivono nelle tabelle nuove.
--
-- Il prefisso zz_ le porta in fondo all'elenco e il nome vecchio resta leggibile
-- dentro il nuovo, quindi il passo indietro è la rinomina opposta. Si rinomina
-- e non si elimina finché il confronto fra totali vecchi e nuovi non è stato
-- fatto e rifatto: una rinomina si annulla, una eliminazione no.
--
-- Si applica per ultima, dopo che l'applicazione nuova ha sostituito la vecchia:
-- il codice precedente cerca queste tabelle per nome e dopo la rinomina non le
-- trova. Le migrazioni che le leggono non costruiscono l'istruzione se la
-- tabella manca, quindi si rieseguono senza errori.
--
-- Si rinomina solo se esiste il nome vecchio e non il nuovo, così il file si
-- riesegue. Le chiavi esterne seguono la tabella.

SET @old_expenses := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_expenses');
SET @retired_expenses := (SELECT COUNT(*) FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_wf_expenses');
SET @sql := IF(@old_expenses = 1 AND @retired_expenses = 0,
  'RENAME TABLE wf_expenses TO zz_wf_expenses',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @old_settings := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_user_settings');
SET @retired_settings := (SELECT COUNT(*) FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_wf_user_settings');
SET @sql := IF(@old_settings = 1 AND @retired_settings = 0,
  'RENAME TABLE wf_user_settings TO zz_wf_user_settings',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @old_audit := (SELECT COUNT(*) FROM information_schema.TABLES
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_audit_log');
SET @retired_audit := (SELECT COUNT(*) FROM information_schema.TABLES
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zz_wf_audit_log');
SET @sql := IF(@old_audit = 1 AND @retired_audit = 0,
  'RENAME TABLE wf_audit_log TO zz_wf_audit_log',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
