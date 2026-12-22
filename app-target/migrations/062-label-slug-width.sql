-- Allarga la colonna che conserva la forma su cui due etichette si
-- confrontano, perché possa contenere tutto quello che il codice ci scrive.
--
-- La forma nasce dal nome abbassato di caso, e l'abbassamento completo di
-- Unicode può allungare una parola: la I maiuscola con il punto diventa due
-- caratteri. Un nome di quaranta lettere può dare una forma fino a ottanta, e
-- con la modalità stretta il salvataggio dell'etichetta fallirebbe. Ottanta è
-- il massimo, perché nessun'altra lettera si allunga.
--
-- Cambia solo la larghezza: commento, collation e obbligo di valore restano
-- quelli della 029. Oltre i 255 byte il motore allarga la colonna copiando la
-- tabella, con le scritture sulle etichette ferme per la durata. Il passo
-- indietro è la stessa istruzione con VARCHAR(40), possibile solo finché
-- nessuna forma supera i quaranta caratteri.

SET @slug_width := (SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_labels'
                      AND COLUMN_NAME = 'slug');
SET @sql := IF(@slug_width < 80,
  'ALTER TABLE wf_labels MODIFY COLUMN slug VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT ''la stessa parola nella forma su cui si confronta'', ALGORITHM = COPY, LOCK = SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
