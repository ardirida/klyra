-- Prepara la tabella dei finanziamenti a ricevere righe scritte
-- dall'applicazione nuova: le dà la colonna di revisione e toglie di mezzo
-- l'ostacolo che le colonne vecchie mettono a una INSERT.
--
-- La revisione è la condizione dentro la UPDATE: senza, due schede aperte
-- sullo stesso finanziamento si cancellano a vicenda e vince la più lenta.
--
-- Le tre colonne vecchie sono NOT NULL senza predefinito, perché
-- l'applicazione vecchia le scriveva sempre: una INSERT che nomina le sole
-- colonne nuove verrebbe rifiutata. Ricevono un predefinito e restano NOT NULL,
-- per non cambiare il tipo che l'applicazione vecchia ancora legge. Le
-- scritture nuove non le riempiono, ed è voluto: due copie dello stesso
-- importo divergono al primo ritocco, e queste colonne si dismettono dopo.
--
-- Ogni istruzione guarda prima information_schema (il file si riesegue senza
-- errori) e pretende che la tabella esista: colonna assente e tabella assente
-- hanno entrambe zero righe. La tabella è vuota, quindi nessuna ALTER tocca una riga.
--
-- Il passo indietro è togliere la colonna di revisione e rimettere le tre
-- colonne vecchie senza predefinito, che nessun dato dell'utente attraversa.

SET @loans_table := (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans');

SET @had_version := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                       AND COLUMN_NAME = 'version');
SET @sql := IF(@loans_table = 1 AND @had_version = 0,
  'ALTER TABLE wf_loans ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''concorrenza ottimistica''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @needs_principal := (SELECT COUNT(*) FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                           AND COLUMN_NAME = 'principal' AND COLUMN_DEFAULT IS NULL);
SET @sql := IF(@loans_table = 1 AND @needs_principal = 1,
  'ALTER TABLE wf_loans ALTER COLUMN principal SET DEFAULT 0.00',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @needs_rate := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                      AND COLUMN_NAME = 'annual_rate' AND COLUMN_DEFAULT IS NULL);
SET @sql := IF(@loans_table = 1 AND @needs_rate = 1,
  'ALTER TABLE wf_loans ALTER COLUMN annual_rate SET DEFAULT 0.00',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @needs_duration := (SELECT COUNT(*) FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_loans'
                          AND COLUMN_NAME = 'duration_months' AND COLUMN_DEFAULT IS NULL);
SET @sql := IF(@loans_table = 1 AND @needs_duration = 1,
  'ALTER TABLE wf_loans ALTER COLUMN duration_months SET DEFAULT 0',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
