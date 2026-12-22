-- Sposta la proprietà dei dati dalla persona allo spazio, e dà allo spazio i
-- suoi membri.
--
-- Ritorno: il ripristino del backup preso prima del rilascio
-- (deploy/backup/backup.sh). Le colonne user_id tolte non si ricostruiscono
-- dalle appartenenze appena uno spazio ha più di un membro; con il solo
-- fondatore si riempiono da wf_memberships (workspace_id è l'id della persona).
--
-- Finora ogni riga nominava la persona che l'aveva scritta e ne seguiva la
-- cancellazione: giusto con un utente solo, sbagliato con due. La proprietà
-- passa allo spazio, a cui le persone appartengono. Togliere un membro non
-- toglie niente; cancellare il fondatore cancella lo spazio e il contenuto. Una
-- persona sta in un solo spazio: lo garantisce il vincolo sulla colonna.
--
-- Un solo file: separate, tabelle nuove e alterate darebbero una base su cui
-- l'applicazione non parte se l'aggiornamento si interrompe. Finestra di fermo:
-- nessuna ALTER dichiara ALGORITHM e LOCK; le sei ADD CONSTRAINT FOREIGN KEY
-- copiano la tabella con le scritture ferme, per un tempo proporzionale alle
-- righe. Si applica con l'applicazione che non scrive.

CREATE TABLE IF NOT EXISTS wf_workspaces (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(100) NOT NULL COMMENT 'come lo spazio si chiama per chi ci entra',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  version    INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'concorrenza ottimistica',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Il ruolo è una stringa e non una enumerazione: l'elenco sta già nel modello
-- dei permessi, che rifiuta un ruolo inventato, e un secondo elenco divergerebbe.
-- L'unicità è sulla persona e non sulla coppia: una persona sta in un solo spazio.
CREATE TABLE IF NOT EXISTS wf_memberships (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  role         VARCHAR(20) NOT NULL COMMENT 'uno dei ruoli del modello dei permessi',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  version      INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'concorrenza ottimistica',
  PRIMARY KEY (id),
  UNIQUE KEY uq_memberships_user (user_id),
  KEY idx_memberships_workspace (workspace_id, role),
  CONSTRAINT fk_memberships_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'invito nomina un indirizzo che spesso non ha un conto, quindi non sta con i
-- collegamenti a tempo. L'unicità è sull'impronta e non sull'indirizzo, da
-- reinvitare dopo scadenza o ritiro: il programma ritira il precedente.
CREATE TABLE IF NOT EXISTS wf_invitations (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id INT UNSIGNED NOT NULL,
  email        VARCHAR(190) NOT NULL COMMENT 'minuscolo, a chi il posto e stato promesso',
  role         VARCHAR(20) NOT NULL COMMENT 'il ruolo che l invito porta con se',
  token_hash   CHAR(64) NOT NULL COMMENT 'SHA-256 del collegamento, il valore in chiaro non e mai salvato',
  invited_by   INT UNSIGNED NULL COMMENT 'chi ha invitato, nullo se quella persona non c e piu',
  expires_at   DATETIME NOT NULL,
  accepted_at  DATETIME NULL,
  revoked_at   DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invitations_hash (token_hash),
  KEY idx_invitations_workspace (workspace_id, expires_at),
  CONSTRAINT fk_invitations_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_invitations_inviter FOREIGN KEY (invited_by) REFERENCES wf_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ogni persona esistente fonda e possiede il proprio spazio. Lo spazio nasce con
-- l'identificativo della persona, solo per questo riempimento: nessuna
-- interrogazione presuppone l'uguaglianza, e gli spazi futuri hanno numeri propri.
INSERT INTO wf_workspaces (id, name, created_at, updated_at)
SELECT u.id, u.name, u.created_at, u.updated_at
  FROM wf_users u
 WHERE NOT EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = u.id)
   AND NOT EXISTS (SELECT 1 FROM wf_workspaces w WHERE w.id = u.id);

INSERT INTO wf_memberships (workspace_id, user_id, role, created_at, updated_at)
SELECT u.id, u.id, 'owner', u.created_at, u.updated_at
  FROM wf_users u
 WHERE EXISTS (SELECT 1 FROM wf_workspaces w WHERE w.id = u.id)
   AND NOT EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = u.id);

-- Il contatore riparte oltre l'ultimo spazio nato dal riempimento, così il
-- primo spazio fondato dopo non prova a prendere un numero occupato.
SET @next := (SELECT IFNULL(MAX(id), 0) + 1 FROM wf_workspaces);
SET @sql := CONCAT('ALTER TABLE wf_workspaces AUTO_INCREMENT = ', @next);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Le cinque tabelle seguono sei passi in quest'ordine: colonna nulla, riempimento,
-- indici dalla colonna nuova, non nulla, chiave esterna, colonna vecchia tolta
-- per ultima perché il riempimento ne copia i valori.

-- I sei riempimenti di workspace_id vanno a lotti di mille righe: il testo
-- preparato termina con LIMIT (ammesso solo dalla forma a tabella singola) e
-- l'esecutore ripete EXECUTE finché tocca righe, che la condizione fa cambiare.

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_accounts ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui il conto appartiene'' AFTER id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_accounts a
      SET a.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = a.user_id)
    WHERE a.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = a.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                   AND INDEX_NAME = 'uq_accounts_name_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_accounts ADD UNIQUE KEY uq_accounts_name_space (workspace_id, name)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                   AND INDEX_NAME = 'idx_accounts_space_order');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_accounts ADD KEY idx_accounts_space_order (workspace_id, sort_order, id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_accounts MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui il conto appartiene''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                          AND CONSTRAINT_NAME = 'fk_accounts_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_accounts ADD CONSTRAINT fk_accounts_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                          AND CONSTRAINT_NAME = 'wf_accounts_ibfk_1');
SET @sql := IF(@has_constraint = 1,
  'ALTER TABLE wf_accounts DROP FOREIGN KEY wf_accounts_ibfk_1',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Gli indici che cominciavano dalla persona si tolgono a mano, prima della
-- colonna: il motore non elimina un indice composto, lo tiene, e l'unicità
-- sulla coppia diventerebbe unicità sul solo nome in tutta l'installazione.
SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                   AND INDEX_NAME = 'uq_accounts_name');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_accounts DROP INDEX uq_accounts_name',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                   AND INDEX_NAME = 'idx_accounts_order');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_accounts DROP INDEX idx_accounts_order',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_accounts MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_recurring ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui il movimento appartiene'' AFTER id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_recurring r
      SET r.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = r.user_id)
    WHERE r.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = r.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                   AND INDEX_NAME = 'idx_recurring_space_status');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_space_status (workspace_id, status, category_code)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_recurring MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui il movimento appartiene''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                          AND CONSTRAINT_NAME = 'fk_recurring_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT fk_recurring_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                          AND CONSTRAINT_NAME = 'fk_recurring_user');
SET @sql := IF(@has_constraint = 1,
  'ALTER TABLE wf_recurring DROP FOREIGN KEY fk_recurring_user',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                   AND INDEX_NAME = 'idx_recurring_user_status');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_recurring DROP INDEX idx_recurring_user_status',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_recurring MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_goals ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui l obiettivo appartiene'' AFTER id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_goals g
      SET g.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = g.user_id)
    WHERE g.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = g.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                   AND INDEX_NAME = 'idx_goals_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_goals ADD KEY idx_goals_space (workspace_id, status)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_goals MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui l obiettivo appartiene''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                          AND CONSTRAINT_NAME = 'fk_goals_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_goals ADD CONSTRAINT fk_goals_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                          AND CONSTRAINT_NAME = 'fk_goals_user');
SET @sql := IF(@has_constraint = 1,
  'ALTER TABLE wf_goals DROP FOREIGN KEY fk_goals_user',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                   AND INDEX_NAME = 'idx_goals_user');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_goals DROP INDEX idx_goals_user',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_goals MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_scenarios ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui lo scenario appartiene'' AFTER id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_scenarios s
      SET s.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = s.user_id)
    WHERE s.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = s.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                   AND INDEX_NAME = 'uq_scenarios_name_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_scenarios ADD UNIQUE KEY uq_scenarios_name_space (workspace_id, name)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_scenarios MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui lo scenario appartiene''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                          AND CONSTRAINT_NAME = 'fk_scenarios_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_scenarios ADD CONSTRAINT fk_scenarios_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                          AND CONSTRAINT_NAME = 'fk_scenarios_user');
SET @sql := IF(@has_constraint = 1,
  'ALTER TABLE wf_scenarios DROP FOREIGN KEY fk_scenarios_user',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                   AND INDEX_NAME = 'uq_scenarios_name');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_scenarios DROP INDEX uq_scenarios_name',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_scenarios MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_loans ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui il finanziamento appartiene'' AFTER id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_loans l
      SET l.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = l.user_id)
    WHERE l.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = l.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                   AND INDEX_NAME = 'idx_loans_space');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_loans ADD KEY idx_loans_space (workspace_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_loans MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui il finanziamento appartiene''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND CONSTRAINT_NAME = 'fk_loans_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_loans ADD CONSTRAINT fk_loans_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND CONSTRAINT_NAME = 'wf_loans_ibfk_1');
SET @sql := IF(@has_constraint = 1,
  'ALTER TABLE wf_loans DROP FOREIGN KEY wf_loans_ibfk_1',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                   AND INDEX_NAME = 'idx_user_loans');
SET @sql := IF(@has_key > 0,
  'ALTER TABLE wf_loans DROP INDEX idx_user_loans',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_loans MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- wf_settings si divide: i parametri di calcolo restano allo spazio, tema e
-- sessioni aperte passano alla persona. Insieme, il secondo membro vedrebbe
-- un reddito a zero; tutto nello spazio, i membri si cambierebbero il tema.

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'theme');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_users ADD COLUMN theme ENUM(''light'',''dark'',''system'') NOT NULL DEFAULT ''system'' COMMENT ''il tema che questa persona ha scelto, di sistema se non ne ha scelto uno'' AFTER language',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'max_sessions');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_users ADD COLUMN max_sessions TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT ''quante sessioni questa persona tiene aperte insieme'' AFTER theme',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                     AND CONSTRAINT_NAME = 'ck_users_sessions');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_users ADD CONSTRAINT ck_users_sessions CHECK (max_sessions BETWEEN 1 AND 10)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                      AND COLUMN_NAME = 'theme');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_users u JOIN wf_settings s ON s.user_id = u.id
      SET u.theme = s.theme, u.max_sessions = s.max_sessions',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_column := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                      AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_column = 0,
  'ALTER TABLE wf_settings ADD COLUMN workspace_id INT UNSIGNED NULL COMMENT ''lo spazio a cui i parametri appartengono'' FIRST',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                      AND COLUMN_NAME = 'user_id');
SET @sql := IF(@has_source = 1,
  'UPDATE wf_settings s
      SET s.workspace_id = (SELECT m.workspace_id FROM wf_memberships m WHERE m.user_id = s.user_id)
    WHERE s.workspace_id IS NULL
      AND EXISTS (SELECT 1 FROM wf_memberships m WHERE m.user_id = s.user_id)
    LIMIT 1000',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @is_null := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                   AND COLUMN_NAME = 'workspace_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@is_null = 1,
  'ALTER TABLE wf_settings MODIFY COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio a cui i parametri appartengono''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La chiave primaria cambia colonna: le due istruzioni stanno insieme perché
-- una tabella senza chiave primaria, anche per un istante, ammette due righe
-- dello stesso spazio.
SET @on_user := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                   AND INDEX_NAME = 'PRIMARY' AND COLUMN_NAME = 'user_id');
SET @sql := IF(@on_user = 1,
  'ALTER TABLE wf_settings DROP FOREIGN KEY fk_settings_user, DROP PRIMARY KEY, ADD PRIMARY KEY (workspace_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                          AND CONSTRAINT_NAME = 'fk_settings_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_settings ADD CONSTRAINT fk_settings_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il vincolo sulle sessioni si toglie prima della colonna che nomina, che il
-- motore altrimenti non toglie. Si usa DROP CONSTRAINT e non DROP CHECK, che
-- capisce un solo motore.
SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                     AND CONSTRAINT_NAME = 'ck_settings_sessions');
SET @sql := IF(@has_check = 1,
  'ALTER TABLE wf_settings DROP CONSTRAINT ck_settings_sessions',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La colonna vecchia non sparisce qui: diventa facoltativa, così la revisione
-- precedente la legge ancora e quella nuova scrive senza nominarla. La toglie
-- la migrazione 042, quando nessun codice in servizio la legge più.
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_settings'
                      AND COLUMN_NAME = 'user_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has_source = 1,
  'ALTER TABLE wf_settings MODIFY COLUMN user_id INT UNSIGNED NULL COMMENT ''colonna della forma per persona, senza lettori nel codice nuovo: la toglie la migrazione 042'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
