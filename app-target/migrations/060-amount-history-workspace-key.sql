-- Dà alla colonna che ripete lo spazio nello storico degli importi la chiave
-- esterna che la colonna gemella del legame fra movimenti ed etichette porta già.
--
-- La colonna esiste perché la barriera la legga senza giunzioni, quindi il suo
-- valore conta: una riga con uno spazio inesistente è invisibile a ogni
-- connessione e sopravvive alla cancellazione dello spazio. La cascata è quella
-- delle righe di dettaglio: lo storico non vale senza movimento né spazio.
--
-- Il vincolo si aggiunge con la copia della tabella, perché con il controllo
-- delle chiavi esterne attivo il motore non lo aggiunge sul posto: le scritture
-- restano ferme per la durata della copia, da misurare prima del rilascio. La
-- copia verifica ogni riga, e una che nomina uno spazio inesistente fa fallire
-- la migrazione. Il passo indietro è togliere il vincolo.

SET @has_constraint := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                          AND CONSTRAINT_NAME = 'fk_amount_history_workspace');
SET @sql := IF(@has_constraint = 0,
  'ALTER TABLE wf_amount_history ADD CONSTRAINT fk_amount_history_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE, ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
