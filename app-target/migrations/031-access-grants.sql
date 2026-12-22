-- Un accesso concesso per un tempo, e la richiesta che lo precede.
--
-- Il ruolo di un membro può portare una scadenza: oltre quell'istante torna a
-- sola lettura senza che nessuno debba ricordarsi di toglierlo. Un permesso che
-- decade da solo non resta aperto per dimenticanza. Vuota, la colonna dice che
-- il ruolo vale finché qualcuno lo cambia.
--
-- La seconda colonna ricorda quando la persona ha chiesto di poter scrivere. Sta
-- sulla stessa riga perché la domanda riguarda la stessa appartenenza, e una
-- tabella a parte lascerebbe righe orfane. Si svuota quando il ruolo cambia.
--
-- Il passo indietro è togliere le due colonne: ogni ruolo vale finché qualcuno lo
-- cambia, e le domande in attesa si perdono.

SET @has_memberships_until := (SELECT COUNT(*) FROM information_schema.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_memberships'
                                 AND COLUMN_NAME = 'role_expires_at');
SET @sql := IF(@has_memberships_until = 0,
  'ALTER TABLE wf_memberships ADD COLUMN role_expires_at DATETIME NULL COMMENT ''oltre questo istante il ruolo torna a quello di sola lettura, vuoto se vale finché qualcuno lo cambia''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_memberships_request := (SELECT COUNT(*) FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_memberships'
                                   AND COLUMN_NAME = 'access_requested_at');
SET @sql := IF(@has_memberships_request = 0,
  'ALTER TABLE wf_memberships ADD COLUMN access_requested_at DATETIME NULL COMMENT ''quando questa persona ha chiesto di poter scrivere, vuoto se non lo ha chiesto o se ha già avuto risposta''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
