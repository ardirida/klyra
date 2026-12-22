-- Porta nel motore la regola che i collegamenti a uso singolo già dichiarano:
-- per ogni persona e per ogni tipo vale l'ultimo, e non ne resta vivo più di
--
-- Il codice cancella i collegamenti non usati dello stesso tipo prima di
-- emetterne uno nuovo, ma due richieste concorrenti non si vedono e ne
-- lascerebbero vivi due. Con il vincolo la seconda emissione fallisce.
--
-- La regola vale per cinque tipi: verifica dell'indirizzo, reimpostazione della
-- password, conferma e annullamento del cambio di indirizzo, biglietto del
-- secondo passo dell'accesso. Non vale per la chiusura delle altre sessioni (ogni
-- avviso porta il proprio collegamento) né per la riapertura del conto.
--
-- Il motore non ha indici parziali: l'unicità «finché non è usato» passa da una
-- colonna generata, vuota dopo l'uso e per i tipi esclusi; l'indice unico ignora
-- i vuoti. La colonna è virtuale e il codice non la nomina. L'indice si ferma se
-- trova due collegamenti vivi dello stesso tipo per la stessa persona: vanno
-- cancellati prima. Il passo indietro è togliere l'indice e poi la colonna.

SET @has_live := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                    AND COLUMN_NAME = 'live_type');
SET @sql := IF(@has_live = 0,
  'ALTER TABLE wf_tokens ADD COLUMN live_type VARCHAR(32) GENERATED ALWAYS AS (IF(used_at IS NULL AND type IN (''email_verify'', ''password_reset'', ''email_change'', ''email_change_cancel'', ''second_factor''), type, NULL)) VIRTUAL COMMENT ''il tipo finche il collegamento non e usato, per i tipi di cui vale l ultimo: porta il vincolo di unicita''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_key := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_tokens'
                   AND INDEX_NAME = 'uq_tokens_live');
SET @sql := IF(@has_key = 0,
  'ALTER TABLE wf_tokens ADD UNIQUE KEY uq_tokens_live (user_id, live_type)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
