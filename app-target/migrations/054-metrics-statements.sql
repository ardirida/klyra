-- Quante istruzioni al database ha chiesto ciascuna richiesta, sommate.
--
-- La tabella conserva già la somma esatta delle durate e, per la stessa
-- ragione, conserva da qui la somma esatta delle istruzioni: un elenco che
-- chiede un'interrogazione per ogni riga letta non si vede dalla durata finché
-- le righe sono poche, ma dal rapporto fra istruzioni e richieste, costante per
-- una rotta scritta bene e crescente con i dati per una scritta male.
--
-- Una somma e non una fascia, perché un rapporto fra due somme è esatto e fra
-- due fasce no. Costa otto byte per riga. Il valore di partenza è zero: il
-- rapporto sulle righe già scritte vale zero, distinguibile da ogni rotta vera,
-- perché nessuna richiesta servita chiede zero istruzioni.
--
-- Il passo indietro è togliere la colonna: si perde la sola somma delle istruzioni.

SET @has_metrics_statements := (SELECT COUNT(*) FROM information_schema.COLUMNS
                                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_metrics'
                                  AND COLUMN_NAME = 'total_statements');
SET @sql := IF(@has_metrics_statements = 0,
  'ALTER TABLE wf_metrics ADD COLUMN total_statements BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''la somma esatta delle istruzioni al database chieste dalle richieste misurate'' AFTER total_millis',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
