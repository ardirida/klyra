-- La coda dei messaggi di posta: che cosa va consegnato, a chi, quante volte
-- ci si è provato e perché l'ultimo tentativo non è riuscito.
--
-- Consegnare significa parlare con un servizio di inoltro esterno, che può
-- essere lento: con la coda la richiesta scrive una riga e finisce, e la
-- consegna spetta a un'attività periodica che nessuno aspetta.
--
-- Lo stato ha due valori. Un messaggio è in attesa finché non è consegnato, poi
-- la riga sparisce: conservarli terrebbe in chiaro ogni corpo, collegamenti di
-- recupero compresi (la consegna resta nel registro degli eventi). Il secondo
-- stato accoglie i messaggi non consegnabili, con la causa dell'ultimo errore:
-- senza, un indirizzo rifiutato per sempre verrebbe ritentato per sempre.
--
-- Il momento del prossimo tentativo è una colonna perché la distanza cresce a
-- ogni tentativo. La correlazione lega il lavoro asincrono alla richiesta che
-- lo ha generato; l'indice serve alla lettura frequente, nell'ordine di consumo.
--
-- Il passo indietro è togliere la tabella: costa i messaggi non ancora
-- consegnati, che il flusso di origine sa ripetere.

CREATE TABLE IF NOT EXISTS wf_mail_queue (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipient       VARCHAR(190) NOT NULL COMMENT 'indirizzo di destinazione, già convalidato',
  subject         VARCHAR(255) NOT NULL COMMENT 'titolo del messaggio, dal catalogo dei testi',
  body            MEDIUMTEXT NOT NULL COMMENT 'corpo di solo testo, con i valori già sostituiti',
  state           ENUM('pending','suspended') NOT NULL DEFAULT 'pending',
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'quanti tentativi di consegna sono falliti',
  cause           VARCHAR(255) NULL COMMENT 'perché l ultimo tentativo non è riuscito',
  correlation     CHAR(8) NOT NULL COMMENT 'la richiesta che ha messo in coda questo messaggio',
  queued_at       DATETIME NOT NULL COMMENT 'quando la riga è entrata in coda, fuso assoluto',
  attempted_at    DATETIME NULL COMMENT 'ultimo tentativo di consegna, fuso assoluto',
  next_attempt_at DATETIME NOT NULL COMMENT 'da quando la riga torna consegnabile, fuso assoluto',
  PRIMARY KEY (id),
  KEY idx_mail_queue_due (state, next_attempt_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
