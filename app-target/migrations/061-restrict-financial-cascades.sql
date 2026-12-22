-- Porta a RESTRICT le sei chiavi esterne con cui le tabelle che portano denaro
-- si legano allo spazio: conti, movimenti, obiettivi, scenari, finanziamenti
-- e parametri di calcolo.
--
-- Fino a qui la cancellazione di uno spazio portava via tutto per cascata: comoda,
-- ma toglie l'ultima difesa davanti a una cancellazione sbagliata. Con il
-- rifiuto lo spazio si cancella solo dopo aver tolto per nome ogni tabella di
-- valore, e una dimenticata ferma la cancellazione. Restano in cascata i figli
-- senza valore proprio: appartenenze, inviti, richieste di consenso, chiavi
-- dell'API, etichette, legami e storico degli importi.
--
-- Ogni chiave si toglie e si rimette con lo stesso nome, perché la 025 la
-- riconosce per nome; ogni istruzione guarda prima lo stato, quindi il file si
-- riesegue. La seconda copia la tabella con le scritture ferme, per una durata
-- da misurare prima del rilascio.
--
-- Va applicata insieme alla modifica di Memberships::purgeOwnedBy, che toglie
-- per nome le tabelle di valore: senza, la cancellazione di uno spazio chiuso si
-- ferma sul rifiuto. Il passo indietro è la stessa coppia con ON DELETE CASCADE.

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                AND CONSTRAINT_NAME = 'fk_accounts_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_accounts DROP FOREIGN KEY fk_accounts_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                          AND CONSTRAINT_NAME = 'fk_accounts_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_accounts ADD CONSTRAINT fk_accounts_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                AND CONSTRAINT_NAME = 'fk_recurring_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_recurring DROP FOREIGN KEY fk_recurring_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                          AND CONSTRAINT_NAME = 'fk_recurring_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT fk_recurring_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                AND CONSTRAINT_NAME = 'fk_goals_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_goals DROP FOREIGN KEY fk_goals_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                          AND CONSTRAINT_NAME = 'fk_goals_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_goals ADD CONSTRAINT fk_goals_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                AND CONSTRAINT_NAME = 'fk_scenarios_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_scenarios DROP FOREIGN KEY fk_scenarios_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                          AND CONSTRAINT_NAME = 'fk_scenarios_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_scenarios ADD CONSTRAINT fk_scenarios_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                AND CONSTRAINT_NAME = 'fk_loans_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_loans DROP FOREIGN KEY fk_loans_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND CONSTRAINT_NAME = 'fk_loans_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_loans ADD CONSTRAINT fk_loans_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @rule := (SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                AND CONSTRAINT_NAME = 'fk_settings_workspace');
SET @sql := IF(@rule = 'CASCADE',
  'ALTER TABLE wf_settings DROP FOREIGN KEY fk_settings_workspace, ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                          AND CONSTRAINT_NAME = 'fk_settings_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_settings ADD CONSTRAINT fk_settings_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE RESTRICT, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
