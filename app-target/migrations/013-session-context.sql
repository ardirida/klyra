-- Dà alle sessioni le tre parole con cui una persona riconosce un proprio
-- dispositivo, e alle impostazioni il tetto di sessioni aperte insieme.
--
-- La tabella conserva già l'impronta della stringa del browser, che non si può
-- mostrare. Le tre colonne nuove portano browser, sistema e tipo di dispositivo,
-- da insiemi chiusi e piccoli: la stringa intera resta fuori perché distingue
-- una persona meglio di quasi ogni altro campo, tre parole no.
--
-- Le colonne nascono annullabili e restano tali: inventare un valore per le
-- righe esistenti le farebbe passare per dispositivi noti.
--
-- Il tetto sta nelle impostazioni perché è una scelta di chi entra. Il
-- predefinito è alto di proposito: su un'installazione personale un tetto basso
-- non ferma un attaccante e produce solo disconnessioni inattese.
--
-- Ogni istruzione guarda prima information_schema e pretende che la tabella
-- esista, perché colonna e tabella assenti hanno entrambe zero righe.
--
-- Il passo indietro è togliere le quattro colonne: le tre delle sessioni si
-- ricostruiscono al prossimo accesso, e il tetto torna al valore del codice.

SET @sessions_table := (SELECT COUNT(*) FROM information_schema.TABLES
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions');

SET @had_browser := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                       AND COLUMN_NAME = 'agent_browser');
SET @sql := IF(@sessions_table = 1 AND @had_browser = 0,
  'ALTER TABLE wf_sessions ADD COLUMN agent_browser VARCHAR(16) NULL COMMENT ''insieme chiuso, mai un frammento della stringa arrivata''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_platform := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                        AND COLUMN_NAME = 'agent_platform');
SET @sql := IF(@sessions_table = 1 AND @had_platform = 0,
  'ALTER TABLE wf_sessions ADD COLUMN agent_platform VARCHAR(16) NULL COMMENT ''insieme chiuso''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_kind := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_sessions'
                    AND COLUMN_NAME = 'agent_device');
SET @sql := IF(@sessions_table = 1 AND @had_kind = 0,
  'ALTER TABLE wf_sessions ADD COLUMN agent_device VARCHAR(16) NULL COMMENT ''telefono, tablet o computer''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @settings_table := (SELECT COUNT(*) FROM information_schema.TABLES
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings');

-- La colonna appartiene alla forma per utente dei parametri (con user_id): la
-- migrazione 025 la sposta su wf_users, e rieseguito dopo il file non deve
-- farla rinascere.
SET @per_user := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                    AND COLUMN_NAME = 'user_id');

SET @had_limit := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                     AND COLUMN_NAME = 'max_sessions');
SET @sql := IF(@settings_table = 1 AND @per_user = 1 AND @had_limit = 0,
  'ALTER TABLE wf_settings ADD COLUMN max_sessions TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT ''quante sessioni aperte insieme''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La presenza della colonna si rilegge perché la lettura di prima precede la
-- sua creazione: altrimenti un database con la colonna ma senza il vincolo non
-- lo riceverebbe mai.
SET @has_limit := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                     AND COLUMN_NAME = 'max_sessions');
SET @had_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                     AND CONSTRAINT_NAME = 'ck_settings_sessions');
SET @sql := IF(@has_limit = 1 AND @had_check = 0,
  'ALTER TABLE wf_settings ADD CONSTRAINT ck_settings_sessions CHECK (max_sessions BETWEEN 1 AND 10)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
