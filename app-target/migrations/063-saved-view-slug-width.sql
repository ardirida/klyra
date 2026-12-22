-- Allarga la colonna che conserva la forma su cui due nomi di vista si
-- confrontano, perché possa contenere tutto quello che il codice ci scrive.
--
-- La forma è quella delle etichette: il nome abbassato di caso, e l'Unicode può
-- allungare una parola (la I maiuscola con il punto diventa due caratteri). Un
-- nome di sessanta lettere può dare una forma fino a centoventi, e con la
-- modalità stretta il salvataggio della vista fallirebbe. Centoventi è il
-- massimo, perché nessun'altra lettera si allunga.
--
-- Cambia solo la larghezza: commento, collation e obbligo di valore restano
-- quelli della 036. Oltre i 255 byte il motore allarga la colonna copiando la
-- tabella, con i salvataggi delle viste fermi. Il passo indietro è la stessa
-- istruzione con VARCHAR(60), possibile solo finché nessuna forma supera i
-- sessanta caratteri.

SET @slug_width := (SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_saved_views'
                      AND COLUMN_NAME = 'slug');
SET @sql := IF(@slug_width < 120,
  'ALTER TABLE wf_saved_views MODIFY COLUMN slug VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT ''lo stesso nome nella forma su cui si confronta'', ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
