-- L'indice che porta la misura davanti al giorno nelle letture della pagina
-- delle misure.
--
-- La chiave della tabella comincia dal giorno, giusta per la pulizia e per le
-- revisioni, che guardano una finestra di giorni. La pagina delle misure guarda
-- una finestra di una sola misura: con il giorno davanti il motore percorre
-- tutta la finestra e scarta le altre misure, e per quelle del browser, poche
-- accanto a quelle del server, legge molte più righe di quante ne usi.
--
-- La chiave è la misura (uguaglianza) e poi il giorno (intervallo); le colonne
-- della chiave primaria seguono, quindi il conteggio dei giorni si legge dal
-- solo indice. Il costo in scrittura è piccolo: la voce nasce con il contatore e
-- non cambia quando cresce, perché l'indice non porta hits né total_millis.
--
-- Il passo indietro è togliere la chiave: la pagina risponde, leggendo tutte le
-- misure dei giorni chiesti.

SET @has_metrics_measure_day := (SELECT COUNT(*) FROM information_schema.STATISTICS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_metrics'
                                   AND INDEX_NAME = 'idx_metrics_measure_day');
SET @sql := IF(@has_metrics_measure_day = 0,
  'ALTER TABLE wf_metrics ADD KEY idx_metrics_measure_day (measure, observed_on)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
