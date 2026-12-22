-- Vincola le tre colonne che descrivono il dispositivo di una sessione agli
-- insiemi chiusi che il codice dichiara: browser, sistema e tipo.
--
-- Il codice scrive solo nomi dei suoi elenchi, oppure «sconosciuto», ma nelle
-- righe esistenti ci sono valori che nessun elenco contiene: la lettura li
-- riportava a «sconosciuto». Qui si fa la stessa correzione sulle righe e poi
-- si mettono i vincoli, così la lettura non ripara più niente. Il vuoto resta
-- ammesso: una sessione nata prima di queste colonne non descrive il suo
-- dispositivo.
--
-- Un nome nuovo entra nell'elenco e in questi vincoli nello stesso rilascio. La
-- tabella delle sessioni è scritta a ogni richiesta: l'aggiunta verifica ogni
-- riga e la sua durata va misurata prima del rilascio. Il passo indietro è
-- togliere i tre vincoli; le righe corrette restano «sconosciuto».

UPDATE wf_sessions SET agent_browser = 'unknown'
 WHERE agent_browser IS NOT NULL AND agent_browser NOT IN ('edge', 'opera', 'samsung', 'firefox', 'chrome', 'safari', 'unknown');

UPDATE wf_sessions SET agent_platform = 'unknown'
 WHERE agent_platform IS NOT NULL AND agent_platform NOT IN ('android', 'ios', 'windows', 'macos', 'linux', 'unknown');

UPDATE wf_sessions SET agent_device = 'unknown'
 WHERE agent_device IS NOT NULL AND agent_device NOT IN ('phone', 'tablet', 'desktop', 'unknown');

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                     AND CONSTRAINT_NAME = 'ck_sessions_browser');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_sessions ADD CONSTRAINT ck_sessions_browser CHECK (agent_browser IS NULL OR agent_browser IN (''edge'', ''opera'', ''samsung'', ''firefox'', ''chrome'', ''safari'', ''unknown''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                     AND CONSTRAINT_NAME = 'ck_sessions_platform');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_sessions ADD CONSTRAINT ck_sessions_platform CHECK (agent_platform IS NULL OR agent_platform IN (''android'', ''ios'', ''windows'', ''macos'', ''linux'', ''unknown''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                     AND CONSTRAINT_NAME = 'ck_sessions_device');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_sessions ADD CONSTRAINT ck_sessions_device CHECK (agent_device IS NULL OR agent_device IN (''phone'', ''tablet'', ''desktop'', ''unknown''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
