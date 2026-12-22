-- Aggiunge la periodicità di ogni due anni ai movimenti che tornano.
--
-- Una spesa come la revisione dell'auto cade ogni ventiquattro mesi: senza una
-- periodicità sua andava scritta come annuale con metà importo, e il calendario
-- la annunciava ogni anno. Il valore nuovo entra in coda all'enumerazione, così
-- le righe esistenti conservano il proprio valore e la propria posizione.
--
-- La quota mensile cambia forma e non valore: prima era l'importo per le volte
-- dell'anno diviso dodici, ora è l'importo diviso i mesi fra un addebito e
-- l'altro, con il mezzo che sale. Per le cinque periodicità di prima le due
-- forme danno lo stesso centesimo; la seconda sa scrivere anche mezza volta
-- all'anno. Nessuna riga cambia valore.
--
-- L'enumerazione e l'espressione della colonna virtuale cambiano nella stessa
-- istruzione, che il motore applica tutta o per niente: la colonna non sparisce
-- mai, quindi la versione in servizio mentre la migrazione gira continua a
-- leggerla, e la vista confinata che la nomina non resta mai senza. Cambiare
-- l'espressione di una colonna virtuale che due indici portano chiede la copia
-- della tabella, che il motore fa da sé e che rifà anche gli indici; le scritture
-- aspettano la fine della copia e le letture no. Nessun passo toglie qualcosa,
-- quindi il rilascio non chiede di ammettere passi distruttivi.
--
-- La seconda esecuzione trova l'enumerazione e l'espressione già nuove e non
-- tocca niente. La vista confinata si riscrive con gli stessi diritti e la stessa
-- condizione. Il passo indietro è la stessa istruzione con l'enumerazione e
-- l'espressione di prima, possibile solo se nessuna riga usa la periodicità
-- nuova.

SET @frequency_type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                          AND COLUMN_NAME = 'frequency');
SET @monthly_expression := (SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                              AND COLUMN_NAME = 'monthly_cents');
SET @frequency_current := @frequency_type IS NOT NULL AND LOCATE('biennial', @frequency_type) > 0;
SET @monthly_current := @monthly_expression IS NOT NULL AND LOCATE('biennial', @monthly_expression) > 0;

SET @sql := IF(@frequency_type IS NOT NULL AND @monthly_expression IS NOT NULL
                 AND NOT (@frequency_current AND @monthly_current),
  'ALTER TABLE wf_recurring MODIFY COLUMN frequency ENUM(''monthly'',''bimonthly'',''quarterly'',''biannual'',''annual'',''biennial'') NOT NULL DEFAULT ''monthly'', MODIFY COLUMN monthly_cents BIGINT UNSIGNED GENERATED ALWAYS AS ((2 * amount_cents + (CASE frequency WHEN ''monthly'' THEN 1 WHEN ''bimonthly'' THEN 2 WHEN ''quarterly'' THEN 3 WHEN ''biannual'' THEN 6 WHEN ''annual'' THEN 12 WHEN ''biennial'' THEN 24 END)) DIV (2 * (CASE frequency WHEN ''monthly'' THEN 1 WHEN ''bimonthly'' THEN 2 WHEN ''quarterly'' THEN 3 WHEN ''biannual'' THEN 6 WHEN ''annual'' THEN 12 WHEN ''biennial'' THEN 24 END))) VIRTUAL COMMENT ''quanto pesa su un mese, calcolato dal motore dall''''importo e dai mesi fra un addebito e l''''altro con il mezzo che sale'', LOCK=SHARED',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, direction, name, amount_cents, monthly_cents, frequency,
           charge_day, charge_month, category_code, essential, status, starts_on, ends_on, notes,
           created_at, updated_at, version, public_id, deleted_at, sample
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
