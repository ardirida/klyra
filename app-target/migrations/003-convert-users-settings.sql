-- Porta la tabella degli utenti alla forma nuova e travasa le impostazioni.
--
-- Ritorno: il ripristino del backup preso prima del rilascio
-- (deploy/backup/backup.sh). Le colonne aggiunte a wf_users si tolgono con
-- DROP COLUMN (email, email_verified_at, name, password_changed_at,
-- totp_secret, active) e wf_settings si svuota, ma i valori riportati dentro
-- l'intervallo (righe del registro con correlazione mig-003) non si
-- ricostruiscono dalle colonne nuove: li ha soltanto la copia.
--
-- wf_users conserva nome, chiave primaria e identificativi: cambiarli
-- spezzerebbe ogni riferimento. Ogni colonna obbligatoria nasce e viene
-- riempita nello stesso passo, perché una colonna vuota fra due rilasci non è
-- leggibile da nessuna delle due versioni del codice.
--
-- Due guardie governano ogni istruzione. La prima è l'esistenza della colonna:
-- il riempimento avviene solo nel passaggio in cui nasce, così una modifica
-- fatta dopo non viene riportata al valore convertito. La seconda è
-- l'esistenza delle tabelle di partenza, che spariscono quando vengono messe
-- in pensione: da lì in poi il file non deve fallire, ma non fare nulla.

SET @legacy_settings := (SELECT COUNT(*) FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_user_settings');
SET @legacy_username := (SELECT COUNT(*) FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                           AND COLUMN_NAME = 'username');
SET @legacy_full_name := (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                            AND COLUMN_NAME = 'full_name');
SET @legacy_is_active := (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                            AND COLUMN_NAME = 'is_active');

-- Fuso di partenza dei valori temporali del vecchio schema (ora locale del
-- server), convertiti qui una volta sola in istanti assoluti. Senza le tabelle
-- dei fusi CONVERT_TZ dà NULL: il file si ferma (vedi sotto).
SET @source_zone := 'Europe/Rome';
SET @zone_ready := (CONVERT_TZ('2026-01-01 12:00:00', @source_zone, '+00:00') IS NOT NULL);

-- Il registro degli eventi eredita gli identificativi del vecchio registro,
-- copiati tali e quali: le righe di anomalia scritte da qui in poi nascono sopra
-- quel campo, o la copia troverebbe il posto già occupato.
SET @reserved_events := (SELECT IFNULL(AUTO_INCREMENT, 1) FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_audit_log');
SET @sql := CONCAT('ALTER TABLE wf_events AUTO_INCREMENT = ', IFNULL(@reserved_events, 1));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Senza le tabelle dei fusi la conversione non è deterministica: il file si
-- ferma qui finché non si caricano (mysql_tzinfo_to_sql /usr/share/zoneinfo |
-- mysql mysql). L'errore è una tabella inesistente il cui nome è il messaggio.
SET @sql := IF(@zone_ready = 0,
  'SELECT 1 FROM wf_errore_migrazione_003_tabelle_dei_fusi_non_caricate',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'indirizzo di posta sostituisce il nome utente come credenziale. Chi arriva
-- dal vecchio schema ne riceve uno provvisorio, su un dominio inesistente e non
-- verificato: identifica la riga ma non permette di entrare.
SET @had_email := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                     AND COLUMN_NAME = 'email');
SET @sql := IF(@had_email = 0,
  'ALTER TABLE wf_users ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT '''' COMMENT ''minuscolo, unico, usato per il login''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_email = 0 AND @legacy_username = 1,
  'UPDATE wf_users SET email = LOWER(CONCAT(username, ''@non-verificata.invalid'')) WHERE email = ''''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il valore predefinito serviva solo a far nascere la colonna sulle righe
-- esistenti: toglierlo impedisce a una scrittura futura di lasciare vuoto
-- l'indirizzo.
SET @sql := IF(@had_email = 0,
  'ALTER TABLE wf_users ALTER COLUMN email DROP DEFAULT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_verified := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                        AND COLUMN_NAME = 'email_verified_at');
SET @sql := IF(@had_verified = 0,
  'ALTER TABLE wf_users ADD COLUMN email_verified_at DATETIME NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_name := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                    AND COLUMN_NAME = 'name');
SET @sql := IF(@had_name = 0,
  'ALTER TABLE wf_users ADD COLUMN name VARCHAR(100) NOT NULL DEFAULT ''''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_name = 0 AND @legacy_full_name = 1,
  'UPDATE wf_users SET name = full_name WHERE name = ''''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_name = 0,
  'ALTER TABLE wf_users ALTER COLUMN name DROP DEFAULT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_changed := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                       AND COLUMN_NAME = 'password_changed_at');
-- Resta nullo e non prende la data di aggiornamento della riga: quella dice
-- quando è cambiata la riga, non la password, e farebbe scadere le password
-- all'ora sbagliata.
SET @sql := IF(@had_changed = 0,
  'ALTER TABLE wf_users ADD COLUMN password_changed_at DATETIME NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_totp := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                    AND COLUMN_NAME = 'totp_secret');
SET @sql := IF(@had_totp = 0,
  'ALTER TABLE wf_users ADD COLUMN totp_secret VARBINARY(255) NULL COMMENT ''cifrato''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il flag esisteva già ma era nullabile e senza vincolo di dominio. Ogni valore
-- diverso da zero, nullo compreso, vale attivo: si disattiva solo con uno zero
-- scritto apposta.
SET @had_active := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'active');
SET @sql := IF(@had_active = 0,
  'ALTER TABLE wf_users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_active = 0 AND @legacy_is_active = 1,
  'UPDATE wf_users SET active = IF(is_active = 0, 0, 1)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check_active := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                          WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                            AND CONSTRAINT_NAME = 'ck_users_active');
SET @sql := IF(@has_check_active = 0,
  'ALTER TABLE wf_users ADD CONSTRAINT ck_users_active CHECK (active IN (0,1))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'unicità arriva dopo il riempimento: prima, gli indirizzi sarebbero tutti
-- vuoti e colliderebbero fra loro.
SET @has_email_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                         AND INDEX_NAME = 'uq_users_email');
SET @sql := IF(@has_email_key = 0,
  'ALTER TABLE wf_users ADD UNIQUE KEY uq_users_email (email)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Importi in centesimi interi e tassi in punti base, perché un tasso in virgola
-- mobile sommato dodici volte non torna allo stesso numero. I valori fuori
-- intervallo vengono riportati dentro e lasciano una riga nel registro.
SET @sql := IF(@legacy_settings = 1,
  'INSERT INTO wf_settings (user_id, net_income_cents, payments_per_year, inflation_bp, return_bp, created_at, updated_at)
   SELECT s.user_id,
          GREATEST(ROUND(COALESCE(s.net_salary, 0) * 100), 0),
          IF(s.annual_months BETWEEN 1 AND 14, s.annual_months, 12),
          LEAST(GREATEST(ROUND(COALESCE(s.inflation_rate, 0) * 100), 0), 32767),
          LEAST(GREATEST(ROUND(COALESCE(s.pac_return_rate, 0) * 100), 0), 32767),
          IF(@zone_ready, CONVERT_TZ(s.created_at, @source_zone, ''+00:00''), s.created_at),
          IF(@zone_ready, CONVERT_TZ(s.updated_at, @source_zone, ''+00:00''), s.updated_at)
   FROM wf_user_settings s
   JOIN wf_users u ON u.id = s.user_id
   ON DUPLICATE KEY UPDATE wf_settings.user_id = wf_settings.user_id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ogni riga di impostazioni con un proprietario esistente deve avere la sua
-- riga nella tabella nuova, altrimenti il file si ferma. Il conteggio di
-- partenza passa da una istruzione preparata: la tabella vecchia può non esserci.
SET @settings_source := 0;
SET @sql := IF(@legacy_settings = 1,
  'SET @settings_source := (SELECT COUNT(*) FROM wf_user_settings s JOIN wf_users u ON u.id = s.user_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @settings_target := (SELECT COUNT(*) FROM wf_settings);
SET @sql := IF(@legacy_settings = 1 AND @settings_target < @settings_source,
  'SELECT 1 FROM wf_errore_conversione_003_impostazioni_perse',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@legacy_settings = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT s.user_id, ''settings.income_clamped'', ''failure'', s.user_id, ''mig-003''
   FROM wf_user_settings s
   WHERE (s.net_salary < 0)
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''settings.income_clamped'' AND e.user_id = s.user_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@legacy_settings = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT s.user_id, ''settings.payments_reset'', ''failure'', s.user_id, ''mig-003''
   FROM wf_user_settings s
   WHERE (s.annual_months IS NULL OR s.annual_months NOT BETWEEN 1 AND 14)
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''settings.payments_reset'' AND e.user_id = s.user_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@legacy_settings = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT s.user_id, ''settings.rate_capped'', ''failure'', s.user_id, ''mig-003''
   FROM wf_user_settings s
   WHERE (COALESCE(s.inflation_rate, 0) NOT BETWEEN 0 AND 327.67
       OR COALESCE(s.pac_return_rate, 0) NOT BETWEEN 0 AND 327.67)
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''settings.rate_capped'' AND e.user_id = s.user_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
