-- Ammette fra le richieste di secondo consenso le due decisioni su chi possiede uno spazio: dare la proprietà e toglierla.
--
-- Chi possiede lo spazio conferma le operazioni che non si disfano. Se la proprietà si potesse dare e togliere senza
-- quella conferma, basterebbe declassare l'altro proprietario per restare soli e non doverla più chiedere.
--
-- L'insieme è quello dell'enumerazione delle operazioni. Il vincolo si toglie e si rimette solo se la sua clausola non
-- nomina già l'ultima: la seconda esecuzione trova quella giusta e non fa niente. Le righe esistenti passano tutte. Il
-- passo indietro è rimettere la clausola con le tre operazioni di partenza.

SET @clause := (SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_approvals_operation');
SET @complete := @clause IS NOT NULL AND LOCATE('owner.demote', @clause) > 0;

SET @sql := IF(@clause IS NOT NULL AND NOT @complete,
  'ALTER TABLE wf_approvals DROP CHECK ck_approvals_operation',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(NOT @complete,
  'ALTER TABLE wf_approvals ADD CONSTRAINT ck_approvals_operation CHECK (operation IN (''workspace.delete'', ''data.export'', ''member.remove'', ''owner.appoint'', ''owner.demote''))',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
