-- Vincola le tre dimensioni delle misure di prestazione agli insiemi chiusi
-- che il codice dichiara: chi ha misurato, com'è andata la richiesta e la
-- fascia di larghezza dello schermo.
--
-- Il codice riduce ogni valore all'insieme prima di scrivere, ma lo schema
-- accettava qualunque parola, e un valore fuori insieme avrebbe aperto un
-- contatore che nessuna vista legge. Con i vincoli la scrittura sbagliata
-- fallisce invece di contare in silenzio.
--
-- Un valore nuovo entra nel codice e in questi vincoli nello stesso rilascio.
-- L'aggiunta verifica ogni riga esistente; ogni istruzione agisce solo se il
-- suo vincolo manca. Il passo indietro è togliere i tre vincoli.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_metrics'
                     AND CONSTRAINT_NAME = 'ck_metrics_measure');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_metrics ADD CONSTRAINT ck_metrics_measure CHECK (measure IN (''request'', ''paint'', ''degrade''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_metrics'
                     AND CONSTRAINT_NAME = 'ck_metrics_outcome');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_metrics ADD CONSTRAINT ck_metrics_outcome CHECK (outcome IN (''served'', ''refused'', ''failed''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_metrics'
                     AND CONSTRAINT_NAME = 'ck_metrics_device');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_metrics ADD CONSTRAINT ck_metrics_device CHECK (device IN (''unknown'', ''narrow'', ''medium'', ''wide''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
