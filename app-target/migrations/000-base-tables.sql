-- Le tre tabelle da cui la serie parte, create solo dove non ci sono già.
--
-- Ritorno: DROP TABLE wf_loans, wf_accounts, wf_users in quest'ordine (le
-- chiavi esterne vietano l'inverso), e solo finché sono vuote; su una base
-- convertita non c'è niente da disfare. Se contengono dati il ritorno è il
-- ripristino del backup preso prima del rilascio (deploy/backup/backup.sh).
--
-- La serie è scritta contro una base che contiene già wf_users, wf_accounts e
-- wf_loans, cioè il database dell'applicazione precedente. Su un'installazione
-- nuova mancano, e la prima chiave esterna verso wf_users fallirebbe: qui
-- nascono nella forma di partenza, così le conversioni successive trovano
-- quello che si aspettano e non esistono due strade da tenere allineate.
--
-- Nascono nella forma vecchia, non in quella di arrivo, per non tenere qui un
-- secondo elenco delle colonne che divergerebbe dalle migrazioni: un'installazione
-- nuova percorre le stesse conversioni della produzione, su tabelle vuote.
--
-- La forma di partenza va riprodotta con ogni dettaglio, difetti compresi: un
-- indice ridondante sul nome utente e i nomi di chiave esterna assegnati dal
-- server vengono tolti per nome dalle migrazioni successive.

CREATE TABLE IF NOT EXISTS wf_users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50) NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active     TINYINT(1) DEFAULT '1',
  created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY username (username),
  KEY idx_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_accounts (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  name            VARCHAR(100) NOT NULL,
  account_type    VARCHAR(50) DEFAULT 'Principale',
  current_balance DECIMAL(14,2) DEFAULT '0.00',
  sort_order      INT DEFAULT '0',
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_accounts (user_id),
  CONSTRAINT wf_accounts_ibfk_1 FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_loans (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  name            VARCHAR(150) NOT NULL,
  principal       DECIMAL(14,2) NOT NULL,
  annual_rate     DECIMAL(5,2) NOT NULL,
  duration_months INT NOT NULL,
  opening_fees    DECIMAL(10,2) DEFAULT '0.00',
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_loans (user_id),
  CONSTRAINT wf_loans_ibfk_1 FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
