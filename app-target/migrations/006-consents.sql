-- Crea il registro dei consensi.
--
-- Ritorno: DROP TABLE wf_consents e, su wf_users, MODIFY COLUMN username
-- VARCHAR(50) NOT NULL con ALTER COLUMN full_name DROP DEFAULT. I consensi
-- raccolti si perdono con la tabella: il ritorno che li conserva è il
-- ripristino del backup preso prima del rilascio (deploy/backup/backup.sh).
--
-- Una riga per ogni consenso: chi lo ha dato, per quale finalità, quando, da
-- quale schermata e con quale testo. Il testo non si copia: si conserva
-- l'impronta SHA-256 del file mostrato, e un testo riscritto ha un'altra
-- impronta, quindi le righe vecchie continuano a nominare la vecchia versione.
--
-- Nessuna colonna per la revoca: non esistono trattamenti facoltativi, e
-- revocare l'unico consenso significa chiudere il conto, un'altra operazione
-- con la sua traccia.
--
-- La riga sopravvive alla cancellazione del testo ma non a quella della
-- persona: un consenso senza chi lo ha dato non prova niente.

CREATE TABLE IF NOT EXISTS wf_consents (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  purpose    ENUM('privacy_notice') NOT NULL,
  document   VARCHAR(60) NOT NULL COMMENT 'nome del file mostrato, senza percorso',
  text_hash  CHAR(64) NOT NULL COMMENT 'SHA-256 del file mostrato, la versione del testo accettato',
  channel    VARCHAR(30) NOT NULL COMMENT 'la schermata da cui il consenso e stato dato',
  granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_consents_user (user_id, purpose, granted_at),
  CONSTRAINT fk_consents_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- username e full_name sono obbligatorie e senza predefinito: una riga
-- dell'applicazione nuova, che non le conosce, verrebbe rifiutata. Non si
-- tolgono ora perché le due applicazioni scrivono sulla stessa tabella.

-- username diventa facoltativa: ha un vincolo di unicità, e due valori assenti
-- convivono mentre due predefiniti uguali no. Senza nome utente la riga resta
-- invisibile alla ricerca dell'applicazione vecchia, come deve essere.

SET @legacy_username := (SELECT COUNT(*) FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                           AND COLUMN_NAME = 'username' AND IS_NULLABLE = 'NO');
SET @sql := IF(@legacy_username = 1,
  'ALTER TABLE wf_users MODIFY COLUMN username VARCHAR(50) NULL COMMENT ''colonna dello schema vecchio, assente sui conti nuovi''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- full_name riceve un predefinito vuoto: non ha vincoli e il nome vero vive in name.
SET @legacy_full_name := (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wf_users'
                            AND COLUMN_NAME = 'full_name' AND COLUMN_DEFAULT IS NULL);
SET @sql := IF(@legacy_full_name = 1,
  'ALTER TABLE wf_users ALTER COLUMN full_name SET DEFAULT ''''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
