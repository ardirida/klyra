-- In quale ordine una persona vuole i riquadri del quadro.
--
-- L'ordine di partenza è quello di importanza, uguale per tutti: chi guarda
-- ogni giorno la stessa cosa la trova al terzo posto per sempre. Questa colonna
-- conserva l'ordine scelto, come lista di nomi separati da virgola.
--
-- Sta nella riga della persona e non nelle impostazioni dello spazio, come il
-- tema e l'uscita del modulo: è il modo in cui una persona guarda, e lo ritrova
-- da un altro dispositivo, dove un cookie non arriverebbe.
--
-- Nomi e non posizioni: un quadro che guadagna o perde un riquadro riscriverebbe
-- il significato di ogni numero, mentre una lista di nomi si ripara da sola,
-- aggiungendo in coda ciò che non nomina e ignorando ciò che non esiste più.
--
-- Il valore di partenza è la stringa vuota, cioè nessuna scelta: vale l'ordine
-- del prodotto. La lunghezza tiene i sei nomi più il margine di qualche nome
-- nuovo, perché il prodotto compone il valore da un elenco chiuso.
--
-- Il passo indietro è togliere la colonna.

SET @has_users_board_order := (SELECT COUNT(*) FROM information_schema.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                                 AND COLUMN_NAME = 'board_order');
SET @sql := IF(@has_users_board_order = 0,
  'ALTER TABLE wf_users ADD COLUMN board_order VARCHAR(255) NOT NULL DEFAULT '''' COMMENT ''i nomi dei riquadri del quadro nell''''ordine scelto da questa persona, vuoto se non ha scelto''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
