-- Porta conti e finanziamenti alla forma nuova e travasa le spese ricorrenti.
--
-- Ritorno: il ripristino del backup preso prima del rilascio
-- (deploy/backup/backup.sh). Le colonne aggiunte a wf_accounts e wf_loans si
-- tolgono con DROP COLUMN e wf_recurring e wf_amount_history si svuotano, ma i
-- nomi deduplicati (account.name_deduplicated) e gli importi riportati
-- nell'intervallo (mig-004) non si ricostruiscono dalle colonne nuove: li ha
-- soltanto la copia.
--
-- Conti e finanziamenti conservano nome della tabella e identificativi, perché
-- altre tabelle li nominano, e ricevono le colonne che mancano già riempite. Le
-- spese cambiano tabella: la forma nuova descrive una ricorrenza (periodicità,
-- direzione, stato, storico degli importi) e non un importo mensile.
--
-- Valgono le due guardie della migrazione precedente: si riempie solo la
-- colonna che nasce in questo passaggio e non si costruisce l'istruzione che
-- nomina una tabella vecchia assente.

SET @legacy_expenses := (SELECT COUNT(*) FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_expenses');
SET @legacy_type := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                       AND COLUMN_NAME = 'account_type');
SET @legacy_balance := (SELECT COUNT(*) FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                          AND COLUMN_NAME = 'current_balance');
SET @legacy_principal := (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                            AND COLUMN_NAME = 'principal');

SET @source_zone := 'Europe/Rome';
SET @zone_ready := (CONVERT_TZ('2026-01-01 12:00:00', @source_zone, '+00:00') IS NOT NULL);

-- Il tipo di conto resta testo libero, perché i valori scritti finora non
-- formano un elenco chiuso. Ciò che conta è se il denaro è disponibile subito
-- (autonomia e fondo di emergenza): un fondo pensione non è spendibile domani.
SET @had_type := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                    AND COLUMN_NAME = 'type');
SET @sql := IF(@had_type = 0,
  'ALTER TABLE wf_accounts ADD COLUMN type VARCHAR(60) NOT NULL DEFAULT ''checking''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_type = 0 AND @legacy_type = 1,
  'UPDATE wf_accounts SET type = account_type WHERE account_type IS NOT NULL AND account_type <> ''''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_liquid := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                      AND COLUMN_NAME = 'liquid');
SET @sql := IF(@had_liquid = 0,
  'ALTER TABLE wf_accounts ADD COLUMN liquid TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''entra nel calcolo di autonomia e fondo di emergenza''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_liquid = 0 AND @legacy_type = 1,
  'UPDATE wf_accounts SET liquid = 0
   WHERE account_type LIKE ''%Broker%''
      OR account_type LIKE ''%Fondo Pensione%''
      OR account_type LIKE ''%Crypto%''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check_liquid := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                          WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                            AND CONSTRAINT_NAME = 'ck_accounts_liquid');
SET @sql := IF(@has_check_liquid = 0,
  'ALTER TABLE wf_accounts ADD CONSTRAINT ck_accounts_liquid CHECK (liquid IN (0,1))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La forma per utente dei conti: le istruzioni seguenti nominano user_id di
-- wf_accounts, che la migrazione 025 toglie. Rieseguito dopo, il file non deve
-- nemmeno costruirle: la colonna non c'è più e il registro è già stato scritto.
SET @per_user := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                    AND COLUMN_NAME = 'user_id');

-- Un tipo fuori dall'elenco della vecchia applicazione riceve comunque il
-- conto liquido, l'ipotesi più prudente per un saldo, e lascia una riga nel
-- registro: anche il valore predefinito della vecchia colonna era fuori elenco.
SET @sql := IF(@legacy_type = 1 AND @per_user = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT a.user_id, ''account.type_unmapped'', ''failure'', a.id, ''mig-004''
   FROM wf_accounts a
   WHERE COALESCE(a.account_type, '''') NOT IN (
           ''Conto Principale / Entrate'',
           ''Spese fisse mensili (Bollette/Affitto)'',
           ''Spese quotidiane (Spesa/Uscite)'',
           ''Spese annuali (Assicurazioni/Tasse)'',
           ''Fondo di Emergenza'',
           ''Fondo Viaggi / Sfizi'',
           ''Conto Deposito (Vincolato/Libero)'',
           ''Broker ETF / Azioni (es. Trade Republic, Scalable)'',
           ''Fondo Pensione Integrativo'',
           ''Wallet Crypto'',
           ''Carta di Credito (Da saldare a fine mese)'',
           ''Conto Partita IVA / Business'',
           ''Accantonamento Tasse'')
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''account.type_unmapped'' AND e.resource_id = a.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_currency := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                        AND COLUMN_NAME = 'currency');
SET @sql := IF(@had_currency = 0,
  'ALTER TABLE wf_accounts ADD COLUMN currency CHAR(3) NOT NULL DEFAULT ''EUR''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il saldo passa a centesimi interi, con segno: un conto può essere in rosso,
-- una carta di credito da saldare lo è per costruzione.
SET @had_balance := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                       AND COLUMN_NAME = 'balance_cents');
SET @sql := IF(@had_balance = 0,
  'ALTER TABLE wf_accounts ADD COLUMN balance_cents BIGINT NOT NULL DEFAULT 0 COMMENT ''intero con segno, in centesimi''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_balance = 0 AND @legacy_balance = 1,
  'UPDATE wf_accounts SET balance_cents = ROUND(COALESCE(current_balance, 0) * 100)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_archived := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                        AND COLUMN_NAME = 'archived_at');
SET @sql := IF(@had_archived = 0,
  'ALTER TABLE wf_accounts ADD COLUMN archived_at DATETIME NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_version := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                       AND COLUMN_NAME = 'version');
SET @sql := IF(@had_version = 0,
  'ALTER TABLE wf_accounts ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''concorrenza ottimistica''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'ordinamento accettava valori negativi, che nessuna schermata sa mostrare.
UPDATE wf_accounts SET sort_order = 0 WHERE sort_order < 0;

-- Due conti omonimi dello stesso utente erano ammessi e ora no. Il primo tiene
-- il nome, gli altri lo allungano con il proprio identificativo, e il registro
-- dice quali sono stati toccati perché la persona li rinomini.
SET @sql := IF(@per_user = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT a.user_id, ''account.name_deduplicated'', ''failure'', a.id, ''mig-004''
   FROM wf_accounts a
   JOIN (SELECT user_id, name, MIN(id) AS keeper
         FROM wf_accounts GROUP BY user_id, name HAVING COUNT(*) > 1) g
     ON g.user_id = a.user_id AND g.name = a.name
   WHERE a.id <> g.keeper
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''account.name_deduplicated'' AND e.resource_id = a.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@per_user = 1,
  'UPDATE wf_accounts a
   JOIN (SELECT user_id, name, MIN(id) AS keeper
         FROM wf_accounts GROUP BY user_id, name HAVING COUNT(*) > 1) g
     ON g.user_id = a.user_id AND g.name = a.name
   SET a.name = CONCAT(LEFT(a.name, 86), '' ('', a.id, '')'')
   WHERE a.id <> g.keeper',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_name_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                        AND INDEX_NAME = 'uq_accounts_name');
SET @sql := IF(@has_name_key = 0 AND @per_user = 1,
  'ALTER TABLE wf_accounts ADD UNIQUE KEY uq_accounts_name (user_id, name)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- L'elenco dei conti si legge per utente e in ordine. L'indice sul solo utente
-- diventa prefisso di questo e si elimina nella migrazione degli indici.
SET @has_order_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                         AND INDEX_NAME = 'idx_accounts_order');
SET @sql := IF(@has_order_key = 0 AND @per_user = 1,
  'ALTER TABLE wf_accounts ADD KEY idx_accounts_order (user_id, sort_order, id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- I finanziamenti non hanno mai contenuto una riga: le colonne nuove nascono
-- vuote e obbligatorie.
SET @had_principal := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                         AND COLUMN_NAME = 'principal_cents');
SET @sql := IF(@had_principal = 0,
  'ALTER TABLE wf_loans ADD COLUMN principal_cents BIGINT UNSIGNED NOT NULL DEFAULT 0',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_principal = 0 AND @legacy_principal = 1,
  'UPDATE wf_loans SET principal_cents = ROUND(COALESCE(principal, 0) * 100)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_principal = 0,
  'ALTER TABLE wf_loans ALTER COLUMN principal_cents DROP DEFAULT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_rate := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                    AND COLUMN_NAME = 'rate_bp');
SET @sql := IF(@had_rate = 0,
  'ALTER TABLE wf_loans ADD COLUMN rate_bp SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''punti base''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_rate = 0 AND @legacy_principal = 1,
  'UPDATE wf_loans SET rate_bp = LEAST(GREATEST(ROUND(COALESCE(annual_rate, 0) * 100), 0), 32767)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_rate = 0,
  'ALTER TABLE wf_loans ALTER COLUMN rate_bp DROP DEFAULT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_term := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                    AND COLUMN_NAME = 'term_months');
SET @sql := IF(@had_term = 0,
  'ALTER TABLE wf_loans ADD COLUMN term_months SMALLINT UNSIGNED NOT NULL DEFAULT 1',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_term = 0 AND @legacy_principal = 1,
  'UPDATE wf_loans SET term_months = LEAST(GREATEST(COALESCE(duration_months, 1), 1), 600)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_term = 0,
  'ALTER TABLE wf_loans ALTER COLUMN term_months DROP DEFAULT',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @had_fees := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                    AND COLUMN_NAME = 'fees_cents');
SET @sql := IF(@had_fees = 0,
  'ALTER TABLE wf_loans ADD COLUMN fees_cents BIGINT UNSIGNED NOT NULL DEFAULT 0',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@had_fees = 0 AND @legacy_principal = 1,
  'UPDATE wf_loans SET fees_cents = ROUND(COALESCE(opening_fees, 0) * 100)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La data di inizio è una data civile e non un istante: la rata di gennaio
-- cade a gennaio in qualunque fuso la si guardi.
SET @had_starts := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'starts_on');
SET @sql := IF(@had_starts = 0,
  'ALTER TABLE wf_loans ADD COLUMN starts_on DATE NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_check_term := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND CONSTRAINT_NAME = 'ck_loans_term');
SET @sql := IF(@has_check_term = 0,
  'ALTER TABLE wf_loans ADD CONSTRAINT ck_loans_term CHECK (term_months BETWEEN 1 AND 600)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Le spese diventano ricorrenze mensili in uscita, l'unica forma che la vecchia
-- sapeva rappresentare; la categoria passa da etichetta a codice stabile. Il
-- giorno di addebito resta nullo: uno inventato darebbe una previsione falsa.
SET @sql := IF(@legacy_expenses = 1,
  'INSERT INTO wf_recurring (id, user_id, account_id, direction, name, amount_cents, frequency,
                             category_code, essential, status, created_at, updated_at)
   SELECT e.id, e.user_id, a.id, ''out'', e.name,
          GREATEST(ROUND(COALESCE(e.monthly_amount, 0) * 100), 0),
          ''monthly'',
          CASE e.category
            WHEN ''Casa'' THEN ''home''
            WHEN ''Spesa Alimentare'' THEN ''groceries''
            WHEN ''Salute'' THEN ''health''
            WHEN ''Auto/Trasporti'' THEN ''transport''
            WHEN ''Assicurazioni'' THEN ''insurance''
            WHEN ''Tasse/Tributi'' THEN ''taxes''
            WHEN ''Debiti/Rate'' THEN ''debt''
            WHEN ''Famiglia/Figli'' THEN ''family''
            WHEN ''Pet Care'' THEN ''pets''
            WHEN ''Personale'' THEN ''personal''
            WHEN ''Svago'' THEN ''leisure''
            WHEN ''Shopping'' THEN ''shopping''
            WHEN ''Viaggi'' THEN ''travel''
            WHEN ''Tecnologia'' THEN ''technology''
            WHEN ''Formazione'' THEN ''education''
            WHEN ''Investimento'' THEN ''investments''
            WHEN ''Risparmi'' THEN ''savings''
            WHEN ''Fondo Emergenza'' THEN ''emergency_fund''
            WHEN ''Crypto'' THEN ''crypto''
            ELSE ''other''
          END,
          IF(e.is_essential = 1, 1, 0),
          ''active'',
          IF(@zone_ready, CONVERT_TZ(e.created_at, @source_zone, ''+00:00''), e.created_at),
          IF(@zone_ready, CONVERT_TZ(e.updated_at, @source_zone, ''+00:00''), e.updated_at)
   FROM wf_expenses e
   JOIN wf_users u ON u.id = e.user_id
   LEFT JOIN wf_accounts a ON a.id = e.account_id AND a.user_id = e.user_id
   ON DUPLICATE KEY UPDATE wf_recurring.id = wf_recurring.id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ogni spesa con un proprietario esistente deve avere la sua ricorrenza,
-- altrimenti il file si ferma, con lo stesso meccanismo della migrazione
-- precedente. Il conteggio di partenza passa da una istruzione preparata.
SET @expenses_source := 0;
SET @sql := IF(@legacy_expenses = 1,
  'SET @expenses_source := (SELECT COUNT(*) FROM wf_expenses e JOIN wf_users u ON u.id = e.user_id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @recurring_target := (SELECT COUNT(*) FROM wf_recurring);
SET @sql := IF(@legacy_expenses = 1 AND @recurring_target < @expenses_source,
  'SELECT 1 FROM wf_errore_conversione_004_spese_perse',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Una categoria che nessuna riga della corrispondenza nomina finisce fra le
-- altre e lascia traccia: il registro dice quale riga della tabella di partenza
-- guardare per il testo originale.
SET @sql := IF(@legacy_expenses = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT e.user_id, ''recurring.category_unmapped'', ''failure'', e.id, ''mig-004''
   FROM wf_expenses e
   WHERE e.category NOT IN (''Casa'', ''Spesa Alimentare'', ''Salute'', ''Auto/Trasporti'',
                            ''Assicurazioni'', ''Tasse/Tributi'', ''Debiti/Rate'',
                            ''Famiglia/Figli'', ''Pet Care'', ''Personale'', ''Svago'',
                            ''Shopping'', ''Viaggi'', ''Tecnologia'', ''Formazione'',
                            ''Investimento'', ''Risparmi'', ''Fondo Emergenza'', ''Crypto'',
                            ''Altro'')
     AND NOT EXISTS (SELECT 1 FROM wf_events v
                     WHERE v.event = ''recurring.category_unmapped'' AND v.resource_id = e.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Una spesa agganciata al conto di un altro utente violava l'isolamento. Perde
-- il conto invece di perdere la spesa: il legame si rifà, l'importo no.
SET @sql := IF(@legacy_expenses = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT e.user_id, ''recurring.account_detached'', ''denied'', e.id, ''mig-004''
   FROM wf_expenses e
   LEFT JOIN wf_accounts a ON a.id = e.account_id AND a.user_id = e.user_id
   WHERE e.account_id IS NOT NULL AND a.id IS NULL
     AND NOT EXISTS (SELECT 1 FROM wf_events v
                     WHERE v.event = ''recurring.account_detached'' AND v.resource_id = e.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@legacy_expenses = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT e.user_id, ''recurring.amount_clamped'', ''failure'', e.id, ''mig-004''
   FROM wf_expenses e
   WHERE e.monthly_amount < 0
     AND NOT EXISTS (SELECT 1 FROM wf_events v
                     WHERE v.event = ''recurring.amount_clamped'' AND v.resource_id = e.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ogni ricorrenza parte con una riga di storico, senza la quale il primo rincaro
-- non avrebbe con che confrontarsi. La data di validità viene dal valore vecchio,
-- ora locale: è una data civile e da un istante in altro fuso slitterebbe.
SET @sql := IF(@legacy_expenses = 1,
  'INSERT INTO wf_amount_history (recurring_id, amount_cents, valid_from, recorded_at)
   SELECT r.id, r.amount_cents, DATE(e.created_at),
          IF(@zone_ready, CONVERT_TZ(e.created_at, @source_zone, ''+00:00''), e.created_at)
   FROM wf_recurring r
   JOIN wf_expenses e ON e.id = r.id
   WHERE NOT EXISTS (SELECT 1 FROM wf_amount_history h WHERE h.recurring_id = r.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
