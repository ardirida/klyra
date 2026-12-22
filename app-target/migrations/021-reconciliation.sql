-- Il verbale della riconciliazione: quanti disaccordi interni ha contato
-- l'ultimo giro, per ciascuno degli accordi che nessun vincolo sa imporre.
--
-- I vincoli tengono ferme le regole su una riga o su una coppia di righe. Un
-- giro periodico guarda quelle su due tabelle, sullo stato da ripulire o sui
-- file che nessuna riga nomina più, e lascia qui il conteggio.
--
-- Una riga per accordo, riscritta a ogni giro: la storia vive nel diario delle
-- attività periodiche e nel registro delle azioni, e tenerla qui farebbe
-- crescere la tabella nel meccanismo che serve ad accorgersi di ciò che cresce.
--
-- La data del conteggio distingue un disaccordo presente da un giro fermo. I
-- proprietari coinvolti distinguono un difetto del programma (molti) da uno dei
-- dati di una persona; il nullo dice che l'accordo non parla di righe di
-- qualcuno. Nessuna colonna dice che fare: una correzione automatica sbagliata
-- su dati patrimoniali costa più del disaccordo.
--
-- Il passo indietro è togliere la tabella: il giro successivo rifà il conteggio.

CREATE TABLE IF NOT EXISTS wf_reconciliation (
  check_name  VARCHAR(40) NOT NULL COMMENT 'accordo controllato, nella forma risorsa.aspetto',
  divergences INT UNSIGNED NOT NULL COMMENT 'quanti disaccordi ha contato l ultimo giro',
  owners      INT UNSIGNED NULL COMMENT 'quanti proprietari coinvolti, nullo se l accordo non parla di righe di qualcuno',
  checked_at  DATETIME NOT NULL COMMENT 'quando il conteggio e avvenuto, fuso assoluto',
  PRIMARY KEY (check_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
