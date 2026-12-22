-- Porta nel motore la regola che gli inviti già dichiarano: in uno spazio, per
-- ogni indirizzo, al più un invito vivo.
--
-- Il codice applica la regola ritirando l'invito precedente e scrivendo il
-- nuovo nella stessa transazione, ma due transazioni concorrenti per lo stesso
-- indirizzo non si vedono e ne lascerebbero vivi due. Con il vincolo la seconda
-- scrittura fallisce come conflitto.
--
-- Il motore non ha indici parziali: l'unicità «finché l'invito è vivo» passa da
-- una colonna generata, valida finché l'invito non è accettato né ritirato e
-- vuota dopo; l'indice unico ignora i vuoti. La colonna è virtuale e il codice
-- non la nomina. L'indice si ferma se trova due inviti vivi per lo stesso
-- indirizzo: vanno ritirati prima. Ogni istruzione agisce solo se il suo oggetto
-- manca. Il passo indietro è togliere l'indice e poi la colonna.

SET @has_live := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_invitations'
                    AND COLUMN_NAME = 'live_email');
SET @sql := IF(@has_live = 0,
  'ALTER TABLE wf_invitations ADD COLUMN live_email VARCHAR(190) GENERATED ALWAYS AS (IF(accepted_at IS NULL AND revoked_at IS NULL, email, NULL)) VIRTUAL COMMENT ''l indirizzo finche l invito e vivo, vuota dopo: porta il vincolo di unicita''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_invitations'
                   AND INDEX_NAME = 'uq_invitations_live_email');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_invitations ADD UNIQUE KEY uq_invitations_live_email (workspace_id, live_email)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
