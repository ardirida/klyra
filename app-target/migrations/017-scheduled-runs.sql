-- Tiene memoria di ogni attività periodica: quando è cominciata l'ultima
-- esecuzione, quando è finita, quanto è durata, quante righe ha toccato e come
-- è andata.
--
-- L'innesco può non arrivare mai (pianificatore assente o fermo senza dirlo):
-- il guasto normale è il silenzio. Conservare l'ultima esecuzione riuscita
-- permette di chiedere da quanto un'attività non gira.
--
-- La chiave è il nome dell'attività: interessa l'ultimo esito, e una riga per
-- esecuzione farebbe crescere la tabella nel meccanismo che impedisce alle
-- tabelle di crescere. La fine è nulla finché l'esecuzione non è tornata, per
-- distinguere un processo interrotto da uno mai partito. Gli istanti li scrive
-- l'applicazione, per confrontarli con l'orologio del processo PHP; la durata
-- ha una colonna propria perché nella differenza mancano i millisecondi.
--
-- L'esito ha tre valori: il terzo dice che l'attività ha contato le righe
-- scadute senza cancellarle, e non è un successo perché sono ancora lì.
--
-- Il passo indietro è togliere la tabella: senza righe ogni attività risulta
-- mai eseguita e la prima esecuzione successiva le esegue tutte.

CREATE TABLE IF NOT EXISTS wf_scheduled_runs (
  task         VARCHAR(40) NOT NULL COMMENT 'nome dell attività, nella forma risorsa.action',
  started_at   DATETIME NOT NULL COMMENT 'inizio dell ultimo tentativo, fuso assoluto',
  finished_at  DATETIME NULL COMMENT 'fine dell ultimo tentativo, nulla se non è tornato',
  duration_ms  INT UNSIGNED NULL,
  volume       INT UNSIGNED NULL COMMENT 'righe o file toccati dall ultimo tentativo',
  outcome      ENUM('success','failure','counted') NULL,
  succeeded_at DATETIME NULL COMMENT 'ultima esecuzione riuscita, fuso assoluto',
  PRIMARY KEY (task)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
