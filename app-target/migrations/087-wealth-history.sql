-- La fotografia del patrimonio di uno spazio, una al giorno: il totale, la parte
-- che si usa subito, quello che resta in un mese e le uscite a cui non si può
-- rinunciare, nella valuta in cui lo spazio legge i totali.
--
-- Serve alle variazioni del quadro: quanto è cambiato il patrimonio dall'inizio
-- del mese o dell'anno, e la linea del suo andamento. I saldi si scrivono a mano
-- e non lasciano storia da soli, quindi la storia si prende ogni giorno da
-- un'attività periodica che attraversa gli spazi. È un dato derivato: nasce dai
-- conti, dai movimenti e dalle impostazioni, e se ne va con lo spazio.
--
-- Due viste. La prima è la porta dello spazio, con i quattro verbi e le sole
-- righe dello spazio dichiarato, come ogni altra tabella di dominio. La seconda
-- dice soltanto quali giorni ogni spazio ha già fotografato, senza nessun
-- importo: è quello che l'attività periodica legge per sapere chi manca.
--
-- Il file è rieseguibile: la tabella nasce solo se manca, le viste si riscrivono
-- uguali. Il passo indietro è togliere le due viste e la tabella.

CREATE TABLE IF NOT EXISTS wf_wealth_history (
  workspace_id    INT UNSIGNED NOT NULL COMMENT 'lo spazio di cui è la fotografia',
  recorded_on     DATE NOT NULL COMMENT 'il giorno della fotografia',
  currency        CHAR(3) NOT NULL COMMENT 'la valuta in cui lo spazio legge i totali quel giorno',
  total_cents     BIGINT NOT NULL COMMENT 'il patrimonio in quella valuta, senza conti archiviati né righe di esempio',
  available_cents BIGINT NOT NULL COMMENT 'la parte del patrimonio che si usa subito',
  net_cents       BIGINT NOT NULL COMMENT 'quello che resta in un mese, entrate meno uscite a quota mensile',
  essential_cents BIGINT NOT NULL COMMENT 'le uscite a cui non si può rinunciare, a quota mensile',
  recorded_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'quando la fotografia è stata scritta, fuso assoluto',
  PRIMARY KEY (workspace_id, recorded_on),
  CONSTRAINT fk_wealth_history_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_wealth_history_own AS
    SELECT workspace_id, recorded_on, currency, total_cents, available_cents, net_cents, essential_cents, recorded_at
      FROM wf_wealth_history
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_wealth_history_days AS
    SELECT workspace_id, recorded_on
      FROM wf_wealth_history;
