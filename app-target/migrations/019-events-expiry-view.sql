-- La sola porta da cui una riga del registro delle azioni può uscire, e si
-- apre soltanto per le righe che hanno già passato la conservazione
-- dichiarata.
--
-- Il registro deve poter smentire chi nega un'azione: se chi ha agito potesse
-- riscrivere o togliere la propria riga varrebbe meno di niente. L'utente
-- dell'applicazione inserisce in wf_events ma non aggiorna né cancella, e le righe
-- scadute devono sparire da sole: la vista è dove le due promesse si incontrano.
-- punto in cui le due promesse si incontrano.
--
-- Porta i diritti di chi l'ha creata e la condizione scritta dentro di sé: si
-- cancella attraverso di lei anche senza diritto sul registro, ma esce solo ciò
-- che è già scaduto. La finestra qui è un pavimento: chi cancella ripete la
-- propria condizione, e fra le due vale la più prudente, quella scritta qui.
--
-- L'algoritmo è dichiarato perché la vista resti cancellabile: lasciato al
-- database potrebbe diventare una tabella temporanea, da cui non si cancella.
--
-- Rieseguire il file riscrive la stessa definizione. Il passo indietro è
-- togliere la vista: nessuno toglie più le righe scadute dall'applicazione.
CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_events_expired AS
    SELECT id, user_id, event, outcome, resource_id, origin_hash, correlation, created_at
      FROM wf_events
     WHERE created_at < NOW() - INTERVAL 24 MONTH;
