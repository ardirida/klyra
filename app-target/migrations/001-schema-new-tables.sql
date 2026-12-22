-- Crea le tabelle che nella base dati non esistono ancora, senza toccare le
-- esistenti né spostare dati: l'applicazione in produzione continua a servire
-- traffico mentre la migrazione viene applicata.
-- Ritorno: DROP TABLE delle undici tabelle in ordine inverso di creazione
-- (wf_events, wf_scenarios, wf_goals, wf_settings, wf_amount_history,
-- wf_recurring, wf_categories, wf_operations, wf_attempts, wf_tokens,
-- wf_sessions) finché sono vuote; una volta riempite, il ritorno è il
-- ripristino del backup preso prima del rilascio (deploy/backup/backup.sh).
--
-- wf_users, wf_accounts e wf_loans esistono già e non compaiono qui: una
-- CREATE TABLE IF NOT EXISTS su un nome occupato non fa nulla e lascia credere
-- che la tabella abbia la forma scritta nel file. Le colonne che mancano le
-- aggiunge la migrazione che le riempie. Le chiavi esterne verso wf_users e
-- wf_accounts si legano a quelle tabelle: la chiave primaria non cambia né
-- tipo né valori.
--
-- Rieseguire il file non produce errori. L'ordine è di dipendenza: una tabella
-- compare dopo quelle che le sue chiavi esterne nominano.

CREATE TABLE IF NOT EXISTS wf_sessions (
  id               CHAR(64) NOT NULL COMMENT 'hash SHA-256 dell identificativo di sessione',
  user_id          INT UNSIGNED NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at       DATETIME NOT NULL COMMENT 'scadenza assoluta',
  user_agent_hash  CHAR(64) NULL,
  data             BLOB NULL,
  PRIMARY KEY (id),
  KEY idx_sessions_user (user_id, last_activity_at),
  KEY idx_sessions_expiry (expires_at),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_tokens (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  type       ENUM('email_verify','password_reset','email_change') NOT NULL,
  token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 del token, il token in chiaro non e mai salvato',
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tokens_hash (token_hash),
  KEY idx_tokens_user (user_id, type, expires_at),
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_attempts (
  bucket_key     VARCHAR(190) NOT NULL COMMENT 'ip:xxx oppure user:xxx oppure action:ip:xxx',
  attempts_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  blocked_until  DATETIME NULL,
  first_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (bucket_key),
  KEY idx_attempts_last (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_operations (
  bucket_key  CHAR(36) NOT NULL COMMENT 'identificativo di operazione generato dal client',
  user_id     INT UNSIGNED NOT NULL,
  action      VARCHAR(60) NOT NULL,
  result_json JSON NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (bucket_key),
  KEY idx_operations_created (created_at),
  CONSTRAINT fk_operations_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_categories (
  code       VARCHAR(40) NOT NULL COMMENT 'bucket_key stabile, non cambia mai',
  label      VARCHAR(80) NOT NULL COMMENT 'testo mostrato, modificabile',
  bucket     ENUM('needs','wants','savings') NOT NULL,
  color      CHAR(7) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (code),
  KEY idx_categories_order (bucket, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_recurring (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  account_id    INT UNSIGNED NULL,
  direction     ENUM('out','in') NOT NULL DEFAULT 'out',
  name          VARCHAR(150) NOT NULL,
  amount_cents  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  frequency     ENUM('monthly','bimonthly','quarterly','biannual','annual') NOT NULL DEFAULT 'monthly',
  charge_day    TINYINT UNSIGNED NULL COMMENT 'da 1 a 31, NULL se non noto',
  charge_month  TINYINT UNSIGNED NULL COMMENT 'da 1 a 12, solo per frequency annuale',
  category_code VARCHAR(40) NOT NULL DEFAULT 'other',
  essential     TINYINT(1) NOT NULL DEFAULT 0,
  status        ENUM('active','paused') NOT NULL DEFAULT 'active',
  starts_on     DATE NULL,
  ends_on       DATE NULL,
  notes         VARBINARY(2000) NULL COMMENT 'cifrata con libsodium',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  version       INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_recurring_user_status (user_id, status, category_code),
  KEY idx_recurring_account (account_id),
  CONSTRAINT fk_recurring_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_recurring_account FOREIGN KEY (account_id) REFERENCES wf_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_recurring_category FOREIGN KEY (category_code) REFERENCES wf_categories(code) ON DELETE RESTRICT,
  CONSTRAINT ck_recurring_day CHECK (charge_day IS NULL OR charge_day BETWEEN 1 AND 31)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_amount_history (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  recurring_id INT UNSIGNED NOT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  valid_from   DATE NOT NULL,
  recorded_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_amount_history_recurring (recurring_id, valid_from),
  CONSTRAINT fk_amount_history_recurring FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_settings (
  user_id               INT UNSIGNED NOT NULL,
  net_income_cents      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  payments_per_year     TINYINT UNSIGNED NOT NULL DEFAULT 12,
  inflation_bp          SMALLINT UNSIGNED NOT NULL DEFAULT 250 COMMENT 'punti base, 250 = 2,50 per cento',
  return_bp             SMALLINT UNSIGNED NOT NULL DEFAULT 700,
  emergency_fund_months TINYINT UNSIGNED NOT NULL DEFAULT 12,
  theme                 ENUM('light','dark','system') NOT NULL DEFAULT 'system',
  currency              CHAR(3) NOT NULL DEFAULT 'EUR',
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_settings_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE,
  CONSTRAINT ck_settings_payments CHECK (payments_per_year BETWEEN 1 AND 14)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_goals (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  due_on       DATE NULL,
  account_id   INT UNSIGNED NULL,
  status       ENUM('active','reached','abandoned') NOT NULL DEFAULT 'active',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_goals_user (user_id, status),
  CONSTRAINT fk_goals_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_goals_account FOREIGN KEY (account_id) REFERENCES wf_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_scenarios (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  name        VARCHAR(120) NOT NULL,
  params_json JSON NOT NULL COMMENT 'scostamenti rispetto ai parametri di base',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scenarios_name (user_id, name),
  CONSTRAINT fk_scenarios_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nessuna chiave esterna verso wf_users: la traccia di audit deve sopravvivere
-- alla cancellazione dell'utente, altrimenti chi cancella il proprio account
-- cancella con esso la prova di ciò che ha fatto.
CREATE TABLE IF NOT EXISTS wf_events (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL COMMENT 'nessuna cascata: sopravvive alla cancellazione dell utente',
  event       VARCHAR(60) NOT NULL COMMENT 'forma risorsa.action',
  outcome     ENUM('success','failure','denied') NOT NULL,
  resource_id BIGINT UNSIGNED NULL,
  origin_hash CHAR(64) NULL COMMENT 'hash dell indirizzo, non l indirizzo',
  correlation CHAR(8) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_user (user_id, created_at),
  KEY idx_events_date (created_at),
  KEY idx_events_event (event, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
