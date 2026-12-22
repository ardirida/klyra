-- L'indice che regge la ricerca dei movimenti per nome.
--
-- La ricerca chiede i movimenti di uno spazio il cui nome comincia come il testo
-- scritto, in ordine di nome. Senza il nome dopo lo spazio nella chiave, il
-- motore leggerebbe tutti i movimenti dello spazio a ogni ricerca.
--
-- La chiave è lo spazio e poi il nome: l'inizio del nome è un intervallo, e
-- l'ordine della risposta è quello della chiave, con l'identificativo aggiunto
-- da InnoDB a rompere la parità. Costa in scrittura e in spazio.
--
-- Il passo indietro è togliere la chiave: la ricerca risponde, leggendo tutti i
-- movimenti dello spazio.

SET @has_recurring_space_name := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                    AND INDEX_NAME = 'idx_recurring_space_name');
SET @sql := IF(@has_recurring_space_name = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_space_name (workspace_id, name)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
