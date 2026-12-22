-- Due regole dei movimenti che tornano, portate nello schema accanto a quella
-- del giorno: il mese di addebito sta fra 1 e 12, e la fine non viene prima
-- dell'inizio.
--
-- Il dominio le controlla già, nel modulo e nel caricamento, ma una scrittura
-- da un'altra porta (uno strumento, una correzione a mano) entrava senza
-- rifiuto: un tredicesimo mese non ha scadenza, e un periodo rovesciato fa
-- entrare la voce nella proiezione senza farla più uscire.
--
-- Se una riga esistente viola una regola il file si ferma con il rifiuto del
-- motore e niente cambia. Prima del rilascio si contano con
--   SELECT COUNT(*) FROM wf_recurring WHERE charge_month NOT BETWEEN 1 AND 12;
--   SELECT COUNT(*) FROM wf_recurring WHERE starts_on > ends_on;
-- e si correggono a mano. L'aggiunta di un vincolo copia la tabella: la durata
-- va misurata prima. Ogni istruzione agisce solo se il vincolo manca, quindi il
-- file si riesegue. Il passo indietro è togliere i due vincoli.

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                     AND CONSTRAINT_NAME = 'ck_recurring_month');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT ck_recurring_month CHECK (charge_month IS NULL OR charge_month BETWEEN 1 AND 12)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_recurring'
                     AND CONSTRAINT_NAME = 'ck_recurring_period');
SET @sql := IF(@has_check = 0,
  'ALTER TABLE wf_recurring ADD CONSTRAINT ck_recurring_period CHECK (starts_on IS NULL OR ends_on IS NULL OR starts_on <= ends_on)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
