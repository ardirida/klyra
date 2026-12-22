-- L'indice che regge l'ordine del registro delle azioni di una persona.
--
-- Il registro si legge dalla voce più recente, una pagina per volta, e l'avviso
-- di accesso insolito cerca la penultima entrata: entrambe ordinano per
-- identificativo le righe di una persona. L'indice esistente porta la data dopo
-- la persona e non regge quell'ordine: il motore leggerebbe e ordinerebbe tutte
-- le righe della persona a ogni pagina e a ogni accesso.
--
-- La chiave è la persona e poi l'identificativo: è l'ordine chiesto, e la pagina
-- successiva diventa un intervallo sulla stessa chiave. Costa in scrittura e in
-- spazio, una voce per ogni azione registrata.
--
-- Il passo indietro è togliere la chiave: il registro risponde, ordinando
-- leggendo tutte le righe della persona.

SET @has_events_user_order := (SELECT COUNT(*) FROM information_schema.STATISTICS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_events'
                                 AND INDEX_NAME = 'idx_events_user_order');
SET @sql := IF(@has_events_user_order = 0,
  'ALTER TABLE wf_events ADD KEY idx_events_user_order (user_id, id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
