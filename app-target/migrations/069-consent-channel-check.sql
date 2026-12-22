-- Vincola la schermata da cui è stato dato un consenso alle due che lo
-- raccolgono: la registrazione e l'accettazione di un invito.
--
-- La riga del consenso è una prova e lo scopo è già vincolato; la provenienza
-- era testo libero. Con il vincolo una prova non può nascere con una
-- provenienza che nessuna schermata ha.
--
-- Una schermata nuova che raccoglie il consenso entra in questo vincolo nello
-- stesso rilascio. L'aggiunta verifica ogni riga esistente; l'istruzione agisce
-- solo se il vincolo manca. Il passo indietro è togliere il vincolo.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_consents'
                     AND CONSTRAINT_NAME = 'ck_consents_channel');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_consents ADD CONSTRAINT ck_consents_channel CHECK (channel IN (''signup_form'', ''invitation_form''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
