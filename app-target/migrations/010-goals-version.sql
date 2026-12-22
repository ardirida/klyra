-- Dà alla tabella degli obiettivi la colonna di revisione che ogni altra
-- tabella scrivibile porta già.
--
-- La revisione è la condizione dentro la UPDATE: senza, due schede aperte
-- sullo stesso obiettivo si cancellano a vicenda e vince la più lenta.
--
-- La tabella nasce vuota, quindi la ALTER non tocca nessuna riga. L'istruzione
-- guarda prima information_schema: il file si riesegue senza errori. La
-- guardia copre la colonna e non la tabella, che assente ha zero righe come
-- una colonna assente: senza la tabella l'istruzione verrebbe costruita lo stesso.
--
-- Il passo indietro è togliere la colonna, che nessun dato dell'utente attraversa.

SET @had_version := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_goals'
                       AND COLUMN_NAME = 'version');
SET @sql := IF(@had_version = 0,
  'ALTER TABLE wf_goals ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''concorrenza ottimistica''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
