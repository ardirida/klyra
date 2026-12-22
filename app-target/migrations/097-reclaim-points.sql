-- Com'era un conto prima che cambiassero le sue difese, per le ore in cui il cambio si può annullare.
--
-- Password, secondo fattore, chiavi del dispositivo e indirizzo si cambiano sapendo la password: chi l'ha rubata può
-- usarli per chiudere fuori il titolare. Ogni cambio lascia qui una riga con lo stato di prima, e alla casella in
-- vigore in quel momento arriva il collegamento che lo ripristina. Chi legge quella casella ritrova il conto com'era,
-- mai con meno difese di quante ne avesse.
--
-- Del collegamento resta l'impronta. Il segreto del secondo fattore è cifrato come nella riga della persona, e i
-- codici di rientro sono impronte già lì. Le chiavi del dispositivo non si copiano: basta ricordare la più recente,
-- perché tornare indietro toglie quelle nate dopo.
--
-- Finché la riga vale, l'indirizzo che nomina resta di quel conto: nessun altro lo può prendere. La toglie la pulizia
-- dei collegamenti scaduti.
--
-- Il passo è reversibile: DROP TABLE.

CREATE TABLE IF NOT EXISTS wf_reclaim_points (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                 INT UNSIGNED NOT NULL COMMENT 'di chi è il conto',
  token_hash              CHAR(64) NOT NULL COMMENT 'SHA-256 del collegamento, il valore in chiaro non è mai salvato',
  email                   VARCHAR(190) NOT NULL COMMENT 'l''indirizzo del conto prima del cambio',
  totp_secret             VARBINARY(255) NULL COMMENT 'il segreto del secondo fattore, cifrato',
  totp_confirmed_at       DATETIME NULL COMMENT 'da quando quel segreto era in vigore',
  second_factor_waived_at DATETIME NULL COMMENT 'da quando il conto era esentato dal secondo fattore',
  recovery_codes          TEXT NULL COMMENT 'le impronte dei codici di rientro ancora validi, separate da virgola',
  latest_passkey          BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'la chiave del dispositivo più recente in quel momento',
  created_at              DATETIME NOT NULL COMMENT 'quando è avvenuto il cambio, fuso assoluto',
  expires_at              DATETIME NOT NULL COMMENT 'oltre questo istante non si torna più indietro',
  PRIMARY KEY (id),
  UNIQUE KEY uq_reclaim_points_hash (token_hash),
  KEY idx_reclaim_points_user (user_id, id),
  KEY idx_reclaim_points_email (email, expires_at),
  KEY idx_reclaim_points_expiry (expires_at),
  CONSTRAINT fk_reclaim_points_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
