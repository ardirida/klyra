-- Toglie dalle richieste di secondo consenso l'indice sulla sola scadenza,
-- che nessuna interrogazione usa.
--
-- Ogni lettura e scrittura parte dallo spazio: la terna di spazio, operazione e
-- appartenenza per trovare la richiesta viva, lo spazio e l'identificativo per
-- concederla o ritirarla. La scadenza è sempre una condizione in più su righe
-- già trovate, e nessuna pulizia periodica cerca le scadute: una richiesta
-- scaduta si toglie quando se ne apre un'altra sulla stessa terna.
--
-- Togliere un indice secondario non riscrive la tabella, non ferma le scritture
-- e non cambia nessun risultato. Il passo indietro è ricreare l'indice sulla
-- colonna expires_at.

SET @has_approvals_expiry := (SELECT COUNT(*) FROM information_schema.STATISTICS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_approvals'
                                AND INDEX_NAME = 'idx_approvals_expiry');
SET @sql := IF(@has_approvals_expiry > 0,
  'ALTER TABLE wf_approvals DROP INDEX idx_approvals_expiry',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
