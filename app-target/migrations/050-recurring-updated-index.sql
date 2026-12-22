-- L'indice che regge la domanda su quando sono cambiati per l'ultima volta i
-- movimenti di uno spazio, che il quadro e le pagine degli scenari fanno a
-- ogni apertura per comporre la chiave della proiezione messa da parte
-- (src/Data/Freshness.php).
--
-- Senza un indice che porti l'istante di modifica dentro lo spazio, il motore
-- legge tutte le righe dello spazio, cestino compreso, per restituirne una. Con
-- la chiave (spazio, istante di modifica) la risposta è la prima voce
-- dell'indice letta all'indietro, purché la domanda sia posta in quella forma:
-- attraverso la vista confinata il massimo non si risolve dall'indice, perché
-- la condizione sullo spazio si verifica riga per riga, mentre un ordinamento
-- discendente con una riga sola si ferma alla prima voce che la soddisfa.
--
-- Costa in scrittura e in spazio: un indice in più su una tabella che cambia a
-- ogni scrittura, perché l'istante di modifica si aggiorna a ogni UPDATE. La
-- voce è corta. L'aggiunta avviene sul posto e non ferma le scritture.
--
-- Il passo indietro è togliere l'indice: Freshness risponde lo stesso, leggendo
-- tutte le righe dello spazio.

SET @has_recurring_space_updated := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                                       AND INDEX_NAME = 'idx_recurring_space_updated');
SET @sql := IF(@has_recurring_space_updated = 0,
  'ALTER TABLE wf_recurring ADD KEY idx_recurring_space_updated (workspace_id, updated_at), ALGORITHM = INPLACE, LOCK = NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
