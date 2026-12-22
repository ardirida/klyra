-- Esenta un conto dal secondo fattore, per decisione di chi amministra la macchina.
--
-- Il secondo fattore resta obbligatorio per tutti: la colonna vuota vuol dire
-- obbligo. La riempie soltanto il comando di bin/waive.php, che si lancia sul
-- server, e la svuota l'accensione del secondo fattore da parte della persona.
--
-- Il passo indietro è togliere la colonna: il prodotto senza la colonna non
-- saprebbe più chi è esente, e la lettura della sessione fallirebbe nominando
-- la colonna che manca.

SET @has_waiver := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                      AND COLUMN_NAME = 'second_factor_waived_at');
SET @sql := IF(@has_waiver = 0,
  'ALTER TABLE wf_users ADD COLUMN second_factor_waived_at DATETIME NULL DEFAULT NULL COMMENT ''quando il conto e stato esentato dal secondo fattore, vuoto per gli altri conti'' AFTER totp_last_step',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
