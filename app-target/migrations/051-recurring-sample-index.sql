-- L'indice che regge la domanda su quanti movimenti di esempio ci sono in uno
-- spazio, che il quadro fa a ogni apertura per decidere se mostrare la riga
-- che li spiega (src/Data/Onboarding.php, counts).
--
-- Il segno di esempio non sta in nessun indice: per contare le righe segnate il
-- motore legge tutte le righe dello spazio, cestino compreso, per restituire un
-- numero che quasi sempre è zero. Con la chiave (spazio, segno di esempio) il
-- conteggio legge solo le voci delle righe segnate, nessuna se non ce ne sono.
--
-- Il costo in scrittura è minimo: il segno si scrive alla nascita e non cambia,
-- quindi l'indice si aggiorna solo quando un movimento nasce o se ne va. Conti e
-- obiettivi restano senza indice: il codice ne ammette al più duecento aperti e
-- cento per spazio (src/Domain/Quota.php), contro i duemila movimenti.
--
-- Il passo indietro è togliere l'indice: il conteggio risponde lo stesso,
-- leggendo tutte le righe dello spazio.

SET @has_recurring_space_sample := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                      AND INDEX_NAME = 'idx_recurring_space_sample');
SET @sql := IF(@has_recurring_space_sample = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_space_sample (workspace_id, sample), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
