-- Aggiunge alla fotografia del patrimonio le necessità del mese, con la stessa
-- definizione del quadro.
--
-- I mesi di autonomia del quadro dividono la parte che si usa subito per le
-- necessità, cioè le uscite a cui non si rinuncia fuori dalla fascia dei
-- risparmi: un piano di accumulo si ferma prima dell'affitto. La fotografia
-- conservava invece tutte le uscite a cui non si rinuncia, comprese quelle di
-- risparmio, e la variazione dei mesi confrontava due definizioni diverse: con
-- un versamento segnato come irrinunciabile mostrava ogni giorno mesi guadagnati
-- senza che niente fosse cambiato.
--
-- La colonna nuova nasce vuota su ogni fotografia già presa, e non si riempie a
-- posteriori: le necessità di un giorno passato non si ricavano dai movimenti di
-- oggi. Una fotografia senza necessità non dà la variazione dei mesi, che
-- comincia dalla prima presa con la definizione nuova; la colonna di prima
-- resta, e la versione precedente continua a scriverla e a leggerla.
--
-- Il file è rieseguibile: la colonna nasce solo se manca, la vista si riscrive
-- uguale. Il passo indietro è riscrivere la vista senza la colonna e togliere la
-- colonna.

SET @has_needs := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_wealth_history'
                     AND COLUMN_NAME = 'needs_cents');
SET @sql := IF(@has_needs = 0,
  'ALTER TABLE wf_wealth_history ADD COLUMN needs_cents BIGINT NULL DEFAULT NULL COMMENT ''le necessità del mese quel giorno, come le conta il quadro; vuota sulle fotografie prese prima'' AFTER essential_cents, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_wealth_history_own AS
    SELECT workspace_id, recorded_on, currency, total_cents, available_cents, net_cents, essential_cents, needs_cents, recorded_at
      FROM wf_wealth_history
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
