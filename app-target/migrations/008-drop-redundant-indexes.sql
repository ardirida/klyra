-- Toglie tre indici che ripetono, colonna per colonna, quello che un altro
-- indice della stessa tabella dice già.
--
-- Un indice ridondante non cambia nessun risultato ma costa: ogni scrittura lo
-- aggiorna insieme a quello che lo contiene e il suo spazio sottrae memoria
-- alle pagine davvero lette. Su una tabella che cresce conviene toglierlo
-- adesso, quando è gratis.
--
-- Un indice è ridondante quando le sue colonne sono il prefisso sinistro di un
-- altro, nello stesso ordine: non basta che coincidano come insieme, ed è la
-- ragione per cui qui se ne nominano tre e non tutti quelli che condividono
-- una colonna.
--
-- Non cambia il risultato di nessuna interrogazione, quindi la revisione
-- precedente del codice continua a servire traffico mentre viene applicata.
-- Ogni istruzione guarda prima information_schema: il file si riesegue senza
-- errori, anche se la tabella manca (l'istruzione non viene costruita).
--
-- Il passo indietro è ricreare i tre indici con le colonne scritte qui sotto.

-- Spese ricorrenti: (user_id, category) comincia da user_id, quindi l'indice
-- lungo serve la lettura per solo proprietario, e la chiave esterna resta
-- coperta perché a InnoDB basta che la colonna sia la prima di un indice.

SET @has_user_expenses := (SELECT COUNT(*) FROM information_schema.STATISTICS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_expenses'
                             AND INDEX_NAME = 'idx_user_expenses');
SET @sql := IF(@has_user_expenses > 0,
  'ALTER TABLE wf_expenses DROP INDEX idx_user_expenses',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Il nome utente è indicizzato due volte: il vincolo di unicità è già un
-- indice. Si tiene quello che porta il vincolo, altrimenti due righe potrebbero
-- avere lo stesso nome.

SET @has_username_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                              AND INDEX_NAME = 'idx_username');
SET @sql := IF(@has_username_index > 0,
  'ALTER TABLE wf_users DROP INDEX idx_username',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Conti: l'indice sul proprietario è nato utile e non lo è più da quando la
-- conversione ha aggiunto (user_id, name) univoca e (user_id, sort_order, id).
-- Per questo la pulizia viene dopo la conversione e non prima.

SET @has_user_accounts := (SELECT COUNT(*) FROM information_schema.STATISTICS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_accounts'
                             AND INDEX_NAME = 'idx_user_accounts');
SET @sql := IF(@has_user_accounts > 0,
  'ALTER TABLE wf_accounts DROP INDEX idx_user_accounts',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
