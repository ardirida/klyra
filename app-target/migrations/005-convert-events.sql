-- Travasa il vecchio registro di audit nel registro degli eventi.
--
-- Ritorno: DELETE FROM wf_events WHERE correlation = 'mig-005' finché la
-- tabella di partenza esiste ancora (wf_audit_log, o zz_wf_audit_log dopo la
-- 009); una volta tolta, il ritorno è il ripristino del backup preso prima
-- del rilascio (deploy/backup/backup.sh).
--
-- Le righe conservano il proprio identificativo: un registro rinumerato non si
-- confronta più con ciò che è stato annotato altrove.
--
-- Due colonne non attraversano il confine. Il dettaglio non passa: conteneva
-- importi, nomi di conto e stipendi in chiaro, in una tabella che si conserva
-- per anni; il rincaro delle ricorrenze si ricostruisce dallo storico degli
-- importi. L'indirizzo di origine non passa: la forma nuova è un'impronta con
-- chiave, un segreto di configurazione che una migrazione versionata non può
-- contenere, e senza chiave l'impronta si inverte provando tutti gli
-- indirizzi. Inoltre quelli registrati sono del proxy e non di chi ha agito.
-- La colonna resta nulla.

SET @legacy_audit := (SELECT COUNT(*) FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_audit_log');

SET @source_zone := 'Europe/Rome';
SET @zone_ready := (CONVERT_TZ('2026-01-01 12:00:00', @source_zone, '+00:00') IS NOT NULL);

-- L'esito è sempre riuscito perché il vecchio registro scriveva solo dopo
-- l'azione andata a buon fine, e la risorsa resta nulla perché annotava
-- l'azione e non l'oggetto: marcarli diversamente inventerebbe dati.
SET @sql := IF(@legacy_audit = 1,
  'INSERT INTO wf_events (id, user_id, event, outcome, resource_id, origin_hash, correlation, created_at)
   SELECT l.id, l.user_id,
          CASE l.action
            WHEN ''login'' THEN ''session.login''
            WHEN ''password_change'' THEN ''user.password_change''
            WHEN ''account_save'' THEN ''account.save''
            WHEN ''account_delete'' THEN ''account.delete''
            WHEN ''expense_save'' THEN ''recurring.save''
            WHEN ''expense_delete'' THEN ''recurring.delete''
            WHEN ''settings_update'' THEN ''settings.save''
            ELSE ''unknown''
          END,
          ''success'', NULL, NULL, ''mig-005'',
          IF(@zone_ready, CONVERT_TZ(l.created_at, @source_zone, ''+00:00''), l.created_at)
   FROM wf_audit_log l
   ON DUPLICATE KEY UPDATE wf_events.id = wf_events.id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ogni riga del vecchio registro deve ritrovarsi negli eventi con lo stesso
-- identificativo e la correlazione di questa migrazione, altrimenti il file si
-- ferma. Il conteggio di partenza passa da una istruzione preparata.
SET @audit_source := 0;
SET @sql := IF(@legacy_audit = 1,
  'SET @audit_source := (SELECT COUNT(*) FROM wf_audit_log)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @events_target := (SELECT COUNT(*) FROM wf_events
                       WHERE correlation = 'mig-005' AND event <> 'event.action_unmapped');
SET @sql := IF(@legacy_audit = 1 AND @events_target < @audit_source,
  'SELECT 1 FROM wf_errore_conversione_005_eventi_persi',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Un nome di azione ignoto diventa una voce ignota invece di far fallire il
-- travaso: l'identificativo dice quale riga di partenza guardare.
SET @sql := IF(@legacy_audit = 1,
  'INSERT INTO wf_events (user_id, event, outcome, resource_id, correlation)
   SELECT l.user_id, ''event.action_unmapped'', ''failure'', l.id, ''mig-005''
   FROM wf_audit_log l
   WHERE l.action NOT IN (''login'', ''password_change'', ''account_save'', ''account_delete'',
                          ''expense_save'', ''expense_delete'', ''settings_update'')
     AND NOT EXISTS (SELECT 1 FROM wf_events e
                     WHERE e.event = ''event.action_unmapped'' AND e.resource_id = l.id)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
