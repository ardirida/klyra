-- Toglie le tre tabelle dello schema vecchio che la 009 ha mandato in pensione:
-- le spese, le impostazioni e il registro delle azioni dell'applicazione
-- precedente.
--
-- La 009 le aveva rinominate perché erano l'unica copia di ciò che la revisione
-- precedente aveva scritto, e la conversione andava giudicata sui numeri prima
-- di buttarle. Quel giudizio si fa prima di questa migrazione: ogni spesa
-- vecchia ha il suo movimento con lo stesso identificativo e importo, e una
-- copia delle tre tabelle è fuori dal database. Tenerle oltre vorrebbe dire
-- conservare senza scadenza importi, nomi e indirizzi in chiaro che nessun
-- codice legge, e avere schemi diversi fra basi convertite e nuove.
--
-- Nessun codice né vista le nomina e le loro chiavi esterne puntano verso le
-- tabelle vive: toglierle non tocca altro. Ogni istruzione agisce solo se la
-- tabella esiste. Il passo indietro è ricaricare le tabelle dalla copia.

DROP TABLE IF EXISTS zz_wf_expenses;
DROP TABLE IF EXISTS zz_wf_user_settings;
DROP TABLE IF EXISTS zz_wf_audit_log;
