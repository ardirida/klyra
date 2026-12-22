-- Vincola la direttiva e la natura della risorsa dei rilievi della politica
-- dei contenuti agli insiemi che il codice dichiara.
--
-- Il codice riduce la direttiva alla famiglia fra quelle della politica in
-- vigore, oppure ad «altro», e la risorsa a una di sette nature; lo schema
-- accettava qualunque parola. Con i vincoli la scrittura sbagliata fallisce
-- invece di aprire un contatore che nessuna lettura raggruppa.
--
-- L'elenco delle direttive è quello della politica di oggi: una direttiva
-- nuova entra nella politica e in questo vincolo nello stesso rilascio,
-- altrimenti i suoi rilievi falliscono. L'aggiunta verifica ogni riga
-- esistente; ogni istruzione agisce solo se il suo vincolo manca. Il passo
-- indietro è togliere i due vincoli.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_violations'
                     AND CONSTRAINT_NAME = 'ck_violations_directive');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_violations ADD CONSTRAINT ck_violations_directive CHECK (directive IN (''default-src'', ''script-src'', ''style-src'', ''img-src'', ''font-src'', ''connect-src'', ''frame-ancestors'', ''base-uri'', ''form-action'', ''object-src'', ''require-trusted-types-for'', ''trusted-types'', ''upgrade-insecure-requests'', ''other''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_violations'
                     AND CONSTRAINT_NAME = 'ck_violations_source');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_violations ADD CONSTRAINT ck_violations_source CHECK (source IN (''own'', ''inline'', ''evaluation'', ''embedded'', ''extension'', ''external'', ''unknown''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
