-- L'indice che regge l'elenco dei movimenti che l'API consegna.
--
-- L'API elenca i movimenti di uno spazio dal più recente, fino a un tetto. Senza
-- la data di creazione dopo lo spazio nella chiave, il motore leggerebbe e
-- ordinerebbe tutti i movimenti a ogni chiamata per consegnarne i primi.
--
-- La chiave è lo spazio e poi la data di creazione: InnoDB aggiunge
-- l'identificativo, e l'ordine della risposta è la chiave letta all'indietro. La
-- data non cambia dopo l'inserimento, quindi le modifiche non toccano l'indice.
--
-- Il passo indietro è togliere la chiave: l'API risponde, leggendo tutto lo spazio.

SET @has_recurring_space_created := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                       AND INDEX_NAME = 'idx_recurring_space_created');
SET @sql := IF(@has_recurring_space_created = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_space_created (workspace_id, created_at)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
