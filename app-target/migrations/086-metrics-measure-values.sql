-- Allarga il vincolo sulla misura dei contatori di prestazione a tutte le
-- misure che il codice scrive: oltre alla richiesta servita, al primo
-- contenuto e agli effetti spenti, anche l'esito della cache e i compiti
-- lunghi del browser.
--
-- Il vincolo nato insieme agli altri due sulle dimensioni dei contatori
-- nominava tre misure su cinque, e ogni scrittura delle altre due falliva:
-- il contatore andava perso e il registro portava una riga di errore a ogni
-- richiesta che le misurava. L'insieme giusto è quello dell'enumerazione
-- delle misure, e un valore nuovo entra nel codice e qui nello stesso rilascio.
--
-- Il vincolo si toglie e si rimette solo se la sua clausola non nomina già
-- l'ultima misura: la seconda esecuzione trova la clausola giusta e non fa
-- niente. Le righe esistenti passano tutte, perché il vincolo vecchio ne
-- ammetteva meno. Il passo indietro è rimettere la clausola di tre misure.

SET @clause := (SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_metrics_measure');
SET @complete := @clause IS NOT NULL AND LOCATE('longtask', @clause) > 0;

SET @sql := IF(@clause IS NOT NULL AND NOT @complete,
  'ALTER TABLE wf_metrics DROP CHECK ck_metrics_measure',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(NOT @complete,
  'ALTER TABLE wf_metrics ADD CONSTRAINT ck_metrics_measure CHECK (measure IN (''request'', ''paint'', ''degrade'', ''cache'', ''longtask''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
