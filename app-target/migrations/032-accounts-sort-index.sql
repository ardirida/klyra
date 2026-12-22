-- L'indice che regge il secondo ordinamento dell'elenco dei conti.
--
-- Un elenco ordinabile su una colonna qualunque si legge per intero: senza un
-- indice che porti già le righe nell'ordine chiesto il motore le raccoglie
-- tutte e le ordina in memoria. Per questo l'elenco offre due ordinamenti
-- dichiarati, ciascuno con il proprio indice: la posizione ce l'aveva già, il
-- saldo lo prende qui.
--
-- La chiave: lo spazio, la data di archiviazione (l'elenco mostra aperti o
-- archiviati, mai insieme), le due colonne di ordinamento e l'identificativo,
-- che rompe la parità e permette di chiedere la pagina successiva a partire
-- dall'ultima riga vista. Lo stesso indice regge il solo saldo, che è l'inizio
-- della fila. Costa in scrittura e in spazio, ed è il prezzo dichiarato di un
-- ordinamento veloce quando le righe crescono.
--
-- Il passo indietro è togliere la chiave: l'elenco risponde, ordinando per
-- saldo su tutte le righe.

SET @has_accounts_sort_balance := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                                     AND INDEX_NAME = 'idx_accounts_sort_balance');
SET @sql := IF(@has_accounts_sort_balance = 0,
  'ALTER TABLE wf_accounts ADD KEY idx_accounts_sort_balance (workspace_id, archived_at, balance_cents, sort_order, id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
