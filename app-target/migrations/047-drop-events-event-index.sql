-- Toglie dal registro delle azioni l'indice per tipo di azione, che nessuna
-- interrogazione usa.
--
-- Il registro si legge sempre a partire da una persona (pagina, esportazione,
-- finestra delle esportazioni, ultima importazione, accesso precedente), e la
-- pulizia periodica cerca per data. L'indice (event, created_at) raccoglie le
-- righe di tutte le persone: nessuna lettura lo trova più stretto di quello
-- sulla persona, e il motore non lo sceglie. Costa a ogni scrittura, sulla
-- tabella che cresce di più.
--
-- Togliere un indice secondario non riscrive la tabella, non ferma le scritture
-- e non cambia nessun risultato. Il passo indietro è ricreare l'indice con le
-- colonne (event, created_at).

SET @has_events_event := (SELECT COUNT(*) FROM information_schema.STATISTICS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_events'
                            AND INDEX_NAME = 'idx_events_event');
SET @sql := IF(@has_events_event > 0,
  'ALTER TABLE wf_events DROP INDEX idx_events_event',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
