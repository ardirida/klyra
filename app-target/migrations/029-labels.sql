-- Le etichette, cioè le categorie che decide chi guarda i propri soldi.
--
-- La tassonomia di categorie serve da punto di partenza, ma è nostra: chi divide
-- le uscite fra "casa di Milano" e "casa al mare" non trova quelle parole nel
-- nostro elenco, perché sono il modo in cui pensa ai propri soldi. La categoria
-- resta e alimenta la ripartizione del reddito; le etichette si aggiungono
-- accanto, e nascono solo quando qualcuno le scrive.
--
-- L'etichetta appartiene allo spazio e non alla persona: chi entra trova le
-- parole con cui lo spazio si racconta.
--
-- Il nome è conservato due volte: come è stato scritto e nella forma su cui si
-- confronta, la sola con il vincolo di unicità, perché "Casa al mare" e "casa
-- al  mare" sono la stessa etichetta. Il legame movimento-etichette è molti a
-- molti; la chiave primaria è la coppia, quindi non si attacca due volte.
-- Ripete anche lo spazio, come lo storico degli importi: senza, la barriera
-- sarebbe una giunzione, da cui non si inserisce.
--
-- Il passo indietro è togliere tabelle e viste: costa le sole etichette.

CREATE TABLE IF NOT EXISTS wf_labels (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id INT UNSIGNED NOT NULL,
  name         VARCHAR(40) NOT NULL COMMENT 'come la persona ha scritto l etichetta',
  slug         VARCHAR(40) NOT NULL COMMENT 'la stessa parola nella forma su cui si confronta',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  version      INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'concorrenza ottimistica',
  PRIMARY KEY (id),
  UNIQUE KEY uq_labels_slug (workspace_id, slug),
  CONSTRAINT fk_labels_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wf_recurring_labels (
  workspace_id INT UNSIGNED NOT NULL COMMENT 'lo spazio del movimento, ripetuto qui perche la barriera lo legga senza giunzioni',
  recurring_id INT UNSIGNED NOT NULL,
  label_id     INT UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (recurring_id, label_id),
  KEY idx_recurring_labels_label (workspace_id, label_id),
  CONSTRAINT fk_recurring_labels_movement FOREIGN KEY (recurring_id) REFERENCES wf_recurring(id) ON DELETE CASCADE,
  CONSTRAINT fk_recurring_labels_label FOREIGN KEY (label_id) REFERENCES wf_labels(id) ON DELETE CASCADE,
  CONSTRAINT fk_recurring_labels_workspace FOREIGN KEY (workspace_id) REFERENCES wf_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_labels_own AS
    SELECT id, workspace_id, name, slug, created_at, updated_at, version
      FROM wf_labels
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;

CREATE OR REPLACE
  ALGORITHM = MERGE
  SQL SECURITY DEFINER
  VIEW wf_recurring_labels_own AS
    SELECT workspace_id, recurring_id, label_id, created_at
      FROM wf_recurring_labels
     WHERE workspace_id = wf_current_workspace()
  WITH CASCADED CHECK OPTION;
