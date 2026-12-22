-- Vincola il ruolo delle appartenenze e degli inviti ai due ruoli che il
-- modello dei permessi dichiara: proprietario e ospite.
--
-- Il ruolo decide tutti i permessi di una persona nello spazio ed era testo
-- libero: una scrittura che non passa dai moduli poteva lasciarci qualunque
-- parola, e un ruolo sconosciuto al modello dà errore a ogni richiesta. Con il
-- vincolo la scrittura sbagliata fallisce subito.
--
-- Un ruolo nuovo entra nel modello e in questo vincolo nello stesso rilascio:
-- una migrazione toglie il vincolo e lo rimette allargato. L'aggiunta verifica
-- ogni riga esistente. Ogni istruzione agisce solo se il vincolo manca; il
-- passo indietro è togliere i due vincoli.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_memberships'
                     AND CONSTRAINT_NAME = 'ck_memberships_role');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_memberships ADD CONSTRAINT ck_memberships_role CHECK (role IN (''owner'', ''guest''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_invitations'
                     AND CONSTRAINT_NAME = 'ck_invitations_role');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_invitations ADD CONSTRAINT ck_invitations_role CHECK (role IN (''owner'', ''guest''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
