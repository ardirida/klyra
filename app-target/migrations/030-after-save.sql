-- Dove una persona vuole andare dopo avere salvato un movimento.
--
-- Il modulo offre tre uscite: restare sul movimento salvato, cominciarne un
-- altro, tornare all'elenco. L'ultima scelta diventa la prima del modulo (quella
-- che esegue Invio) e per essere ricordata deve stare da qualche parte.
--
-- Sta nella riga della persona e non nelle impostazioni dello spazio, come il
-- tema: è un'abitudine di chi scrive, non una proprietà dei dati, e la stessa
-- persona la ritrova da un altro dispositivo, dove un cookie non arriverebbe.
-- Il valore di partenza è restare, come faceva il modulo prima delle altre due
-- uscite.
--
-- Il passo indietro è togliere la colonna: il modulo torna a offrire le tre
-- uscite nell'ordine dichiarato.

SET @has_users_after_save := (SELECT COUNT(*) FROM information_schema.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                                AND COLUMN_NAME = 'after_save');
SET @sql := IF(@has_users_after_save = 0,
  'ALTER TABLE wf_users ADD COLUMN after_save ENUM(''stay'',''another'',''close'') NOT NULL DEFAULT ''stay'' COMMENT ''dove questa persona va dopo avere salvato un movimento, cioè la sua ultima scelta''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
