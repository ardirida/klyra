-- Toglie il contenuto personale al colore dell'azione scelto da una persona.
--
-- Il colore dell'azione non si sceglie più: è quello del marchio per tutti, e
-- l'applicazione non legge né scrive più la colonna. La colonna resta, perché
-- la versione precedente la legge e la scrive, e un rilascio deve poter tornare
-- indietro senza trovare una colonna che manca. Qui ogni riga torna al valore
-- del marchio, che la versione precedente accetta e mostra: una preferenza che
-- non serve più a niente non si conserva. La toglierà una migrazione successiva,
-- quando nessuna versione che può tornare in servizio la nomina più.
--
-- Il passo indietro non serve: la versione precedente funziona con il valore
-- del marchio, che è quello che mostrava a chi non aveva scelto.

UPDATE wf_users SET accent = 'brand' WHERE accent <> 'brand';
