-- La seconda barriera dell'appartenenza, quella che sta dentro il motore.
--
-- La prima vive nello strato dati e manca se una query nasce altrove o con le
-- credenziali dell'applicazione: questa sta sulla strada di tutti, non è codice.
--
-- Tre pezzi. Una funzione dice quale spazio ha dichiarato la connessione (la
-- variabile di sessione non può stare in una vista): senza dichiarazione vale
-- zero righe, mai tutte. Le viste confinate portano i diritti di chi le ha
-- create e la condizione dentro di sé, nei due versi. Le concessioni, in un file
-- a parte, tolgono all'applicazione i diritti sulle tabelle.
--
-- I casi che attraversano gli spazi (fondare, ruotare i movimenti, contare i
-- disaccordi, cancellare uno spazio) passano dalle viste larghe in fondo, con un
-- nome che dice quanto vedono e un verbo per concessione: una riga che si conta.
--
-- Lo storico degli importi ripete lo spazio del proprio movimento, o la sua
-- barriera sarebbe una giunzione, da cui non si inserisce. Restano fuori le
-- tabelle di una persona e le due che stabiliscono l'appartenenza.
--
-- Il passo indietro è togliere viste e funzione e restituire le concessioni.

SET @has_history_space := (SELECT COUNT(*) FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                             AND COLUMN_NAME = 'workspace_id');
SET @sql := IF(@has_history_space = 0,
  'ALTER TABLE wf_amount_history ADD COLUMN workspace_id INT UNSIGNED NOT NULL COMMENT ''lo spazio del movimento, ripetuto qui perché la barriera lo legga senza giunzioni'', ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- A lotti di mille righe: l'istruzione termina con LIMIT (ammesso solo dalla
-- forma a tabella singola, quindi la giunzione è una sottoquery) e l'esecutore
-- la ripete finché tocca righe. La condizione esclude le righe già allineate.
UPDATE wf_amount_history h
   SET h.workspace_id = (SELECT r.workspace_id FROM wf_recurring r WHERE r.id = h.recurring_id)
 WHERE h.workspace_id <> (SELECT r.workspace_id FROM wf_recurring r WHERE r.id = h.recurring_id)
 LIMIT 1000;

SET @has_history_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_amount_history'
                           AND INDEX_NAME = 'idx_amount_history_workspace');
SET @sql := IF(@has_history_key = 0,
  'ALTER TABLE wf_amount_history ADD KEY idx_amount_history_workspace (workspace_id), ALGORITHM=INPLACE, LOCK=NONE',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Non tocca il disco ed è non deterministica di proposito: due connessioni
-- danno valori diversi. Senza dichiarazione risponde niente, che non è uguale a
-- nessuno spazio, quindi la connessione non vede righe.

DROP FUNCTION IF EXISTS wf_current_workspace;

CREATE FUNCTION wf_current_workspace() RETURNS INT UNSIGNED
  NOT DETERMINISTIC
  NO SQL
  SQL SECURITY INVOKER
  COMMENT 'lo spazio dichiarato dalla connessione corrente, niente se non ne ha dichiarato nessuno'
  RETURN @wf_workspace;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_accounts_own AS
    SELECT id, workspace_id, name, account_type, current_balance, sort_order, created_at,
           updated_at, type, liquid, currency, balance_cents, archived_at, version, public_id
      FROM wf_accounts
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_own AS
    SELECT id, workspace_id, account_id, direction, name, amount_cents, frequency, charge_day,
           charge_month, category_code, essential, status, starts_on, ends_on, notes, created_at,
           updated_at, version, public_id, deleted_at
      FROM wf_recurring
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_amount_history_own AS
    SELECT id, recurring_id, amount_cents, valid_from, recorded_at, workspace_id
      FROM wf_amount_history
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_goals_own AS
    SELECT id, workspace_id, name, amount_cents, due_on, account_id, status, created_at,
           version, public_id, deleted_at
      FROM wf_goals
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_scenarios_own AS
    SELECT id, workspace_id, name, params_json, created_at, version, public_id, deleted_at
      FROM wf_scenarios
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_loans_own AS
    SELECT id, workspace_id, name, principal, annual_rate, duration_months, opening_fees,
           created_at, principal_cents, rate_bp, term_months, fees_cents, starts_on, version,
           public_id, deleted_at
      FROM wf_loans
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_settings_own AS
    SELECT workspace_id, net_income_cents, payments_per_year, inflation_bp, return_bp,
           emergency_fund_months, currency, created_at, updated_at
      FROM wf_settings
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

-- Viste larghe: i quattro percorsi che attraversano gli spazi per mestiere. Il
-- nome dice quanto vedono e ognuna riceve i soli verbi che usa (chi legge non
-- cancella, chi cancella non aggiorna): il conto sta nel file delle concessioni.

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_accounts_all AS
    SELECT id, workspace_id, name, account_type, current_balance, sort_order, created_at,
           updated_at, type, liquid, currency, balance_cents, archived_at, version, public_id
      FROM wf_accounts;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_all AS
    SELECT id, workspace_id, account_id, direction, name, amount_cents, frequency, charge_day,
           charge_month, category_code, essential, status, starts_on, ends_on, notes, created_at,
           updated_at, version, public_id, deleted_at
      FROM wf_recurring;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_amount_history_all AS
    SELECT id, recurring_id, amount_cents, valid_from, recorded_at, workspace_id
      FROM wf_amount_history;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_settings_all AS
    SELECT workspace_id, net_income_cents, payments_per_year, inflation_bp, return_bp,
           emergency_fund_months, currency, created_at, updated_at
      FROM wf_settings;
