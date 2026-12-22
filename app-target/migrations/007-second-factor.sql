-- Aggiunge quello che serve al secondo fattore: dove vive il suo stato, dove
-- si annota l'ultimo codice speso e dove stanno i codici di rientro.
--
-- Ritorno: DROP TABLE wf_recovery_codes; su wf_users DROP COLUMN
-- totp_confirmed_at e totp_last_step; su wf_tokens la MODIFY dell'enumerazione
-- ai tre valori di prima, dopo avere tolto le righe di tipo second_factor. I
-- codici di rientro emessi si perdono: il ritorno che li conserva è il
-- ripristino del backup preso prima del rilascio (deploy/backup/backup.sh).
--
-- Il segreto ha già la sua colonna dalla conversione dello schema, VARBINARY
-- perché conserva byte cifrati e non testo. Ogni istruzione che altera una
-- tabella esistente guarda prima information_schema, quindi il file si
-- riesegue senza errori anche fuori dal registro delle migrazioni.

-- Da quando il secondo fattore vale davvero: il segreto proposto si distingue
-- da quello confermato, e solo il secondo si chiede all'accesso. Altrimenti chi
-- sbaglia a trascriverlo nel telefono si troverebbe chiuso fuori dal conto.

SET @has_confirmed := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                         AND COLUMN_NAME = 'totp_confirmed_at');
SET @sql := IF(@has_confirmed = 0,
  'ALTER TABLE wf_users ADD COLUMN totp_confirmed_at DATETIME NULL COMMENT ''da quando il secondo fattore e in vigore''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'ultimo intervallo di trenta secondi già speso: senza, un codice varrebbe
-- per tutta la finestra di novanta. La condizione sta nell'UPDATE e non in un
-- controllo prima, perché fra due invii decide il database. BIGINT: cresce nel tempo.

SET @has_step := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                    AND COLUMN_NAME = 'totp_last_step');
SET @sql := IF(@has_step = 0,
  'ALTER TABLE wf_users ADD COLUMN totp_last_step BIGINT UNSIGNED NULL COMMENT ''ultimo intervallo speso, nessun codice vale due volte''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il passo intermedio dell'accesso entra fra i tipi di collegamento: chi ha
-- superato la password ma non il codice non ha una sessione, ma un
-- collegamento a uso singolo che non viene spedito e resta nel browser.

-- Si cerca il testo del valore nel tipo della colonna: una enumerazione non ha
-- una riga di information_schema per ciascun valore.

SET @has_second_factor := (SELECT COUNT(*) FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                             AND COLUMN_NAME = 'type'
                             AND COLUMN_TYPE LIKE '%second_factor%');
SET @sql := IF(@has_second_factor = 0,
  'ALTER TABLE wf_tokens MODIFY COLUMN type ENUM(''email_verify'',''password_reset'',''email_change'',''second_factor'') NOT NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- I codici di rientro: senza, il telefono perso sarebbe il conto perso, e una
-- difesa che può chiudere fuori chi difende viene aggirata. Si conserva
-- l'impronta e non il codice, come per le password.

-- La riga di un codice usato non si cancella: l'istante d'uso distingue un
-- codice speso da uno mai emesso. La toglie solo l'emissione di un nuovo gruppo.

-- L'unicità è sull'impronta e non sulla coppia con il proprietario: altrimenti
-- il codice di una persona aprirebbe il conto di un'altra. Con ottanta bit la
-- collisione non si incontra; il vincolo copre un sorteggio indebolito.

CREATE TABLE IF NOT EXISTS wf_recovery_codes (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  code_hash  CHAR(64) NOT NULL COMMENT 'SHA-256 del codice, il codice in chiaro non e mai salvato',
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recovery_hash (code_hash),
  KEY idx_recovery_user (user_id, used_at),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
