-- Vincola l'accento scelto dalla persona ai tre che il prodotto dichiara:
-- quello del marchio, prugna e rosa.
--
-- Le altre preferenze della tabella (tema, scelta dopo il salvataggio) sono già
-- vincolate; l'accento era testo libero, e un valore sconosciuto non avrebbe
-- corrisposto a nessun accento dichiarato. Con il vincolo la scrittura
-- sbagliata fallisce subito.
--
-- Un accento nuovo entra nel prodotto e in questo vincolo nello stesso
-- rilascio. L'aggiunta verifica ogni riga esistente; l'istruzione agisce solo
-- se il vincolo manca. Il passo indietro è togliere il vincolo.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                     AND CONSTRAINT_NAME = 'ck_users_accent');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_users ADD CONSTRAINT ck_users_accent CHECK (accent IN (''brand'', ''plum'', ''rose''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
