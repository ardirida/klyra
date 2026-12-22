-- Riduce la vista delle righe scadute del registro alle sole colonne che la
-- cancellazione usa.
--
-- La vista esiste per lasciar cancellare le righe scadute a chi sul registro
-- non può cancellare, e per questo le basta sapere quando la riga è nata.
-- Mostrava invece ogni colonna, compresa l'impronta dell'indirizzo di origine, a
-- chiunque ricevesse il diritto di leggerla. Con le sole colonne della
-- cancellazione la porta resta la stessa e non lascia vedere di più.
--
-- Algoritmo, diritti e condizione restano quelli della 019: la vista deve
-- restare cancellabile e la finestra resta un pavimento. Il passo indietro è la
-- definizione della 019.

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_events_expired AS
    SELECT id, created_at
      FROM wf_events
     WHERE created_at < NOW() - INTERVAL 24 MONTH;
