-- Vincola l'operazione delle richieste di secondo consenso alle tre che il
-- modello dichiara: cancellare lo spazio, esportare i dati, togliere un membro.
--
-- Il commento della colonna lo diceva già e il codice sceglie dall'elenco, ma
-- lo schema accettava qualunque parola: una richiesta per un gesto sconosciuto
-- non avrebbe concesso niente e sarebbe rimasta in tabella. Con il vincolo la
-- scrittura sbagliata fallisce subito.
--
-- Un'operazione nuova entra nel modello e in questo vincolo nello stesso
-- rilascio. L'aggiunta verifica ogni riga esistente; l'istruzione agisce solo
-- se il vincolo manca. Il passo indietro è togliere il vincolo.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_approvals'
                     AND CONSTRAINT_NAME = 'ck_approvals_operation');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_approvals ADD CONSTRAINT ck_approvals_operation CHECK (operation IN (''workspace.delete'', ''data.export'', ''member.remove''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
