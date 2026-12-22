-- Ricorda a chi ha chiuso il conto che i dati stanno per essere cancellati.
--
-- Un conto chiuso resta per trenta giorni, poi l'attività pianificata lo toglie
-- con tutto quello che porta. Sette giorni prima della cancellazione parte un
-- promemoria per posta, una volta sola: la colonna dice quando è partito, ed è
-- vuota finché non parte. Se il conto si riapre la colonna torna vuota, così una
-- chiusura successiva ha il proprio promemoria.
--
-- Il passo indietro è togliere la colonna: il prodotto senza la colonna non
-- manderebbe più il promemoria, e la sua attività fallirebbe a ogni giro
-- nominando la colonna che manca.

SET @has_reminded := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                        AND COLUMN_NAME = 'closure_reminded_at');
SET @sql := IF(@has_reminded = 0,
  'ALTER TABLE wf_users ADD COLUMN closure_reminded_at DATETIME NULL DEFAULT NULL COMMENT ''quando e partito il promemoria della cancellazione di un conto chiuso, vuoto finche non parte'' AFTER closed_at',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
