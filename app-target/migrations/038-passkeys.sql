-- Le chiavi legate al dispositivo con cui una persona entra senza scrivere la
-- password, e l'interruttore con cui può spegnere la password stessa.
--
-- La chiave è una coppia generata dal dispositivo, di cui il server riceve la
-- sola metà pubblica: non c'è niente da rubare, perché con quella non si firma.
-- Si conservano l'identificativo, per riconoscere la chiave che si presenta, e la
-- chiave pubblica con il suo algoritmo, per verificarne la firma. Il contatore
-- delle firme cresce a ogni uso e smaschera una chiave copiata.
--
-- L'identificativo è unico sull'intera tabella e non per persona: chi entra con
-- una chiave non scrive un indirizzo, e dall'identificativo si risale al conto.
--
-- La password si spegne per scelta esplicita e la colonna dice da quando; il
-- valore derivato resta, perché spegnere non è cancellare.
--
-- Il passo è reversibile: DROP TABLE e rimozione della colonna.

CREATE TABLE IF NOT EXISTS wf_passkeys (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  credential_id VARBINARY(1023) NOT NULL COMMENT 'l''identificativo che il dispositivo ha dato alla chiave, come lo presenta',
  public_key    VARBINARY(1024) NOT NULL COMMENT 'la meta pubblica della chiave, in forma DER',
  algorithm     SMALLINT NOT NULL COMMENT 'l''algoritmo di firma, nel numero del registro COSE',
  sign_count    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'quante firme il dispositivo dichiara di avere prodotto',
  aaguid        CHAR(36) NULL COMMENT 'il modello di dispositivo dichiarato alla nascita, se lo dichiara',
  transports    VARCHAR(100) NULL COMMENT 'come il dispositivo raggiunge il browser, separati da virgola',
  backed_up     TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 se il dispositivo dichiara di conservare la chiave anche altrove',
  name          VARCHAR(80) NOT NULL COMMENT 'il nome che la persona ha dato alla chiave per riconoscerla',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at  DATETIME NULL COMMENT 'l''ultimo ingresso con questa chiave',
  PRIMARY KEY (id),
  UNIQUE KEY uq_passkeys_credential (credential_id),
  KEY idx_passkeys_user (user_id),
  CONSTRAINT fk_passkeys_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE,
  CONSTRAINT ck_passkeys_backed_up CHECK (backed_up IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'password_disabled_at');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_users ADD COLUMN password_disabled_at DATETIME NULL COMMENT ''da quando il conto si apre solo con le sue chiavi e non con la password'' AFTER totp_last_step',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
