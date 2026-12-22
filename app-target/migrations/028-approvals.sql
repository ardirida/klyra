-- Il secondo consenso sulle operazioni che non si disfano.
--
-- Tre gesti portano via più di quello che si vede: la chiusura del conto di chi
-- possiede lo spazio, l'esportazione completa e la rimozione di un membro.
-- Nessuno produce un errore, perché chi li compie ne ha il permesso, ed è il
-- gesto che un conto rubato compie per primo. Li distingue una seconda persona
-- che guarda: la richiesta resta ferma finché un secondo proprietario la
-- concede, o scade.
--
-- Le righe sono lavoro in corso, la storia sta nel registro delle azioni. La
-- chiave unica ammette una richiesta viva per spazio, operazione e
-- appartenenza: chi chiede due volte ritrova la prima, e due identiche in
-- attesa non direbbero quale ha concesso.
--
-- La colonna target è l'appartenenza riguardata: il membro tolto per la
-- rimozione, chi ha chiesto per le altre due. Il legame fa sparire la richiesta
-- quando quel qualcuno non c'è più. Chi ha chiesto e chi ha concesso nominano
-- la persona, perché nel registro il soggetto è una persona.

CREATE TABLE IF NOT EXISTS wf_approvals (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id INT UNSIGNED NOT NULL,
  operation    VARCHAR(32) NOT NULL COMMENT 'uno dei tre gesti dichiarati dal modello del secondo consenso',
  target       INT UNSIGNED NOT NULL COMMENT 'l appartenenza a cui l operazione si riferisce',
  requested_by INT UNSIGNED NOT NULL COMMENT 'la persona che ha chiesto',
  requested_at DATETIME NOT NULL,
  expires_at   DATETIME NOT NULL COMMENT 'oltre questo istante la richiesta non concede piu niente',
  granted_by   INT UNSIGNED NULL COMMENT 'il secondo proprietario che ha concesso, finche nessuno concede resta vuota',
  granted_at   DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  version      INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'concorrenza ottimistica',
  PRIMARY KEY (id),
  UNIQUE KEY uq_approvals_live (workspace_id, operation, target),
  KEY idx_approvals_expiry (expires_at),
  CONSTRAINT fk_approvals_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_approvals_target FOREIGN KEY (target) REFERENCES wf_memberships(id) ON DELETE CASCADE,
  CONSTRAINT fk_approvals_requester FOREIGN KEY (requested_by) REFERENCES wf_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_approvals_granter FOREIGN KEY (granted_by) REFERENCES wf_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_approvals_own AS
    SELECT id, workspace_id, operation, target, requested_by, requested_at, expires_at,
           granted_by, granted_at, created_at, updated_at, version
      FROM wf_approvals
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
