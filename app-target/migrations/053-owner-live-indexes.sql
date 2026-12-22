-- Porta la data del cestino dentro gli indici per spazio degli obiettivi,
-- degli scenari e dei finanziamenti.
--
-- MySQL non ha indici parziali. Con un indice fermo allo spazio il motore legge
-- anche le righe cancellate e le scarta dopo; con la data del cestino subito
-- dopo lo spazio le righe vive sono un tratto contiguo, già in ordine di
-- identificativo. Gli obiettivi si filtrano anche per stato, dopo il cestino.
--
-- I due indici per spazio di obiettivi e finanziamenti sono coperti dai nuovi e
-- si tolgono dopo che questi esistono, così la chiave esterna verso lo spazio
-- trova sempre un indice che comincia dallo spazio. Gli scenari tengono la
-- coppia unica di spazio e nome, che è il vincolo sui nomi.
--
-- Costo in scrittura: un indice in più sugli scenari; la voce si sposta quando
-- una riga va nel cestino o ne torna. Ogni istruzione guarda prima
-- information_schema, quindi il file si riesegue.
--
-- Il passo indietro è ricreare idx_goals_space (workspace_id, status) e
-- idx_loans_space (workspace_id), poi togliere idx_goals_live,
-- idx_scenarios_live e idx_loans_live.

SET @has_goals_live := (SELECT COUNT(*) FROM information_schema.STATISTICS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                          AND INDEX_NAME = 'idx_goals_live');
SET @sql := IF(@has_goals_live = 0,
  'ALTER TABLE wf_goals ADD KEY idx_goals_live (workspace_id, deleted_at, status)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_goals_space := (SELECT COUNT(*) FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                           AND INDEX_NAME = 'idx_goals_space');
SET @sql := IF(@has_goals_space > 0,
  'ALTER TABLE wf_goals DROP INDEX idx_goals_space',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_scenarios_live := (SELECT COUNT(*) FROM information_schema.STATISTICS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                              AND INDEX_NAME = 'idx_scenarios_live');
SET @sql := IF(@has_scenarios_live = 0,
  'ALTER TABLE wf_scenarios ADD KEY idx_scenarios_live (workspace_id, deleted_at)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loans_live := (SELECT COUNT(*) FROM information_schema.STATISTICS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND INDEX_NAME = 'idx_loans_live');
SET @sql := IF(@has_loans_live = 0,
  'ALTER TABLE wf_loans ADD KEY idx_loans_live (workspace_id, deleted_at)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_loans_space := (SELECT COUNT(*) FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                           AND INDEX_NAME = 'idx_loans_space');
SET @sql := IF(@has_loans_space > 0,
  'ALTER TABLE wf_loans DROP INDEX idx_loans_space',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
