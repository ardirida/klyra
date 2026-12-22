-- La lingua di una persona, e la lingua di un messaggio che le si sta per
-- mandare.
--
-- Oggi il prodotto parla una lingua sola, quindi le due colonne valgono it in
-- ogni riga. Nascono lo stesso: aggiungere quella del profilo quando serve
-- costerebbe la migrazione più lenta e rischiosa, su una tabella con tutti gli
-- utenti, mentre oggi è un ALTER su poche righe.
--
-- Quella della coda porta il requisito vero: il messaggio si consegna minuti
-- dopo da un'attività periodica, e per due destinatari su tre non esiste un
-- profilo da rileggere (registrazione e recupero vanno a indirizzi senza conto).
-- La riga deve portare con sé tutto ciò che serve a consegnarla.
--
-- Due caratteri: il codice della lingua e non della lingua con l'area, che
-- sarebbe una colonna in più e non un valore più lungo.
--
-- Le istruzioni sono condizionate all'assenza della colonna. Il passo indietro
-- è togliere le due colonne: nessun calcolo le legge.

SET @has_users_language := (SELECT COUNT(*) FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                              AND COLUMN_NAME = 'language');
SET @sql := IF(@has_users_language = 0,
  'ALTER TABLE wf_users ADD COLUMN language CHAR(2) NOT NULL DEFAULT ''it'' COMMENT ''codice della lingua in cui questa persona legge''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_queue_language := (SELECT COUNT(*) FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_mail_queue'
                              AND COLUMN_NAME = 'language');
SET @sql := IF(@has_queue_language = 0,
  'ALTER TABLE wf_mail_queue ADD COLUMN language CHAR(2) NOT NULL DEFAULT ''it'' COMMENT ''lingua del destinatario, decisa quando il messaggio entra in coda''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
