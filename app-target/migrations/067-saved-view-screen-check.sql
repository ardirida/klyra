-- Vincola l'elenco a cui appartiene una vista salvata ai due che il prodotto
-- dichiara: conti e movimenti.
--
-- Il codice scrive sempre uno dei due nomi, ma lo schema accettava qualunque
-- parola: una vista con un elenco sconosciuto non sarebbe stata mostrata da
-- nessuna pagina. Con il vincolo la scrittura sbagliata fallisce subito.
--
-- Un elenco nuovo con le viste salvate entra in questo vincolo nello stesso
-- rilascio. L'aggiunta verifica ogni riga esistente; l'istruzione agisce solo
-- se il vincolo manca. Il passo indietro è togliere il vincolo.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_saved_views'
                     AND CONSTRAINT_NAME = 'ck_saved_views_screen');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_saved_views ADD CONSTRAINT ck_saved_views_screen CHECK (screen IN (''accounts'', ''movements''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
