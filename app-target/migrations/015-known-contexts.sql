-- Tiene memoria dei dispositivi da cui una persona è già entrata, perché un
-- accesso da un dispositivo mai visto possa essere annunciato a chi possiede
-- il conto.
--
-- La memoria non può stare nella tabella delle sessioni: una sessione si
-- cancella, e tornare dallo stesso dispositivo il giorno dopo sembrerebbe un
-- accesso nuovo. Un avviso a ogni rientro non è un avviso e si smette di leggerlo.
--
-- Entra l'impronta con chiave della stringa del browser, la stessa delle
-- sessioni. L'indirizzo di rete no: dietro un operatore mobile cambia a ogni
-- connessione e ogni accesso dal telefono risulterebbe nuovo.
--
-- La chiave primaria è la coppia, non un progressivo: è la sola condizione che
-- l'inserimento deve riconoscere da solo. Con una chiave diversa servirebbe una
-- lettura prima della scrittura, e due accessi simultanei si annuncerebbero
-- due volte.
--
-- Il passo indietro è togliere la tabella e riportare l'enumerazione dei
-- collegamenti ai valori di prima: le righe rinascono al primo accesso,
-- annunciando una volta di più dispositivi già noti.

CREATE TABLE IF NOT EXISTS wf_known_contexts (
  user_id       INT UNSIGNED NOT NULL,
  agent_hash    CHAR(64) NOT NULL COMMENT 'impronta con chiave della stringa del browser',
  first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, agent_hash),
  CONSTRAINT fk_contexts_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insieme alla tabella nasce il tipo di collegamento dell'avviso, a uso singolo,
-- che permette di chiudere la sessione dal messaggio senza dover entrare. Si
-- cerca il valore nel testo del tipo: una enumerazione non ha righe per valore.
SET @has_revoke := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                      AND COLUMN_NAME = 'type'
                      AND COLUMN_TYPE LIKE '%session_revoke%');
SET @tokens_table := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens');
SET @sql := IF(@tokens_table = 1 AND @has_revoke = 0,
  'ALTER TABLE wf_tokens MODIFY COLUMN type ENUM(''email_verify'',''password_reset'',''email_change'',''second_factor'',''account_restore'',''session_revoke'') NOT NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
