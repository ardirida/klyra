-- L'elenco dei rimbalzi definitivi e dei reclami: gli indirizzi a cui questa
-- installazione non deve più scrivere.
--
-- Esiste perché la posta che continua a raggiungere caselle che rifiutano
-- definitivamente è ciò che i grandi provider contano contro il dominio
-- mittente: la posta legittima di tutti finirebbe nello spam. La coda non sa che
-- un messaggio è rimbalzato, perché il rimbalzo torna dopo e per un'altra via;
-- questa tabella è la memoria che quella via alimenta e che la coda consulta
-- prima di accodare.
--
-- L'indirizzo è la chiave, senza normalizzare gli alias: due indirizzi diversi
-- sono di due persone diverse. Causa e momento restano per sapere perché è
-- stato tolto e poterlo rimettere a mano.
--
-- Il passo indietro è togliere la tabella: i rimbalzi si ricostruiscono dai prossimi.

CREATE TABLE IF NOT EXISTS wf_mail_suppression (
  recipient     VARCHAR(190) NOT NULL COMMENT 'indirizzo a cui non scrivere più',
  cause         VARCHAR(255) NULL COMMENT 'perché è stato soppresso (rimbalzo definitivo, reclamo)',
  suppressed_at DATETIME NOT NULL COMMENT 'quando è entrato nell elenco, fuso assoluto',
  PRIMARY KEY (recipient)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
