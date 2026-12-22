-- Le credenziali programmatiche con cui un cliente chiama l'API pubblica: un
-- valore che vale solo per certi permessi e solo fino a una data.
--
-- Segue lo schema di wf_tokens: del valore in chiaro resta l'impronta. In più
-- ha ambito (i permessi della chiave), scadenza obbligatoria e ultimo uso, che
-- l'interfaccia mostra perché una chiave che non si usa più è da togliere.
--
-- La chiave appartiene a una persona dentro uno spazio: da lì passa la barriera
-- di appartenenza. La revoca segna la riga e non la cancella, così l'ultimo uso
-- resta la prova di quando ha smesso di servire.
--
-- Il passo è reversibile: DROP TABLE.

CREATE TABLE IF NOT EXISTS wf_api_tokens (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(80) NOT NULL COMMENT 'il nome che la persona ha dato alla chiave per riconoscerla',
  token_hash   CHAR(64) NOT NULL COMMENT 'SHA-256 del valore, il valore in chiaro non e mai salvato',
  scopes       VARCHAR(255) NOT NULL COMMENT 'i permessi a cui la chiave da accesso, separati da virgola',
  expires_at   DATETIME NOT NULL COMMENT 'oltre questo istante la chiave non vale più',
  last_used_at DATETIME NULL COMMENT 'l''ultima chiamata riuscita con questa chiave',
  revoked_at   DATETIME NULL COMMENT 'quando la chiave e stata tolta, se lo e stata',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_tokens_hash (token_hash),
  KEY idx_api_tokens_workspace (workspace_id, revoked_at),
  CONSTRAINT fk_api_tokens_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES wf_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
