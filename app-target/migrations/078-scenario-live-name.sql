-- Libera il nome di uno scenario quando lo scenario finisce nel cestino.
--
-- Il vincolo sul nome contava anche gli scenari nel cestino, e uno scenario
-- cancellato teneva occupato il proprio nome per tutta la finestra di
-- conservazione, senza comparire in nessun elenco. Il nome deve essere unico fra
-- gli scenari vivi.
--
-- Il motore non ha indici parziali: l'unicità fra i vivi passa da una colonna
-- generata, valida finché lo scenario non è nel cestino e vuota dopo. La colonna
-- è virtuale e la vista confinata non la vede. Il nuovo indice comincia dallo
-- spazio come quello che sostituisce, quindi la chiave esterna ne ha sempre uno.
--
-- Riportare fuori dal cestino uno scenario il cui nome è stato preso nel
-- frattempo fallisce come conflitto, che il cestino gestisce già. Va applicata
-- insieme alla modifica della lettura che dice al modulo se un nome è occupato.
-- Il passo indietro è rimettere il vincolo su (workspace_id, name), possibile
-- solo se nessun nome è condiviso fra uno scenario vivo e uno nel cestino, e
-- togliere indice e colonna.

SET @has_live := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                    AND COLUMN_NAME = 'live_name');
SET @sql := IF(@has_live = 0,
  'ALTER TABLE wf_scenarios ADD COLUMN live_name VARCHAR(120) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) VIRTUAL COMMENT ''il nome finche lo scenario non e nel cestino, vuoto dopo: porta il vincolo di unicita''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_new := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                   AND INDEX_NAME = 'uq_scenarios_live_name');
SET @sql := IF(@has_new = 0,
  'ALTER TABLE wf_scenarios ADD UNIQUE KEY uq_scenarios_live_name (workspace_id, live_name)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_old := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_scenarios'
                   AND INDEX_NAME = 'uq_scenarios_name_space');
SET @sql := IF(@has_old > 0,
  'ALTER TABLE wf_scenarios DROP INDEX uq_scenarios_name_space',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
