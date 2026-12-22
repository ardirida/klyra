-- Di che colore una persona vuole l'azione.
--
-- L'azione (pulsante che salva, collegamento, anello di fuoco) porta il colore
-- del marchio finché nessuno sceglie. La colonna conserva un nome breve fra gli
-- accenti dichiarati dal prodotto, non un colore: il colore lo decide il foglio
-- di stile e il nome resta leggibile se la tinta cambia.
--
-- Sta nella riga della persona e non nello spazio, come il tema: è un gusto, e
-- la persona lo ritrova da un altro dispositivo, dove un cookie non arriverebbe.
-- Il valore di partenza è l'accento del marchio. Un valore fuori dall'insieme,
-- che una revisione più vecchia può trovare dopo che una nuova l'ha allargato,
-- vale come non scelto in lettura.
--
-- Il passo indietro è togliere la colonna: l'azione torna del colore del marchio.

SET @has_users_accent := (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                            AND COLUMN_NAME = 'accent');
SET @sql := IF(@has_users_accent = 0,
  'ALTER TABLE wf_users ADD COLUMN accent VARCHAR(16) NOT NULL DEFAULT ''brand'' COMMENT ''il nome dell''''accento scelto per l''''azione, quello del marchio se non ne ha scelto uno'' AFTER theme',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
