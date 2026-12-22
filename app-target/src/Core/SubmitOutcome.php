<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Tutti i valori che l'esito di un invio può assumere nell'indirizzo.
 */
enum SubmitOutcome: string
{
    case RestoredMany = 'ripristinate';
    case RestoredPart = 'ripristinate-in-parte';
    case Refused = 'rifiutato';
    case Sent = 'inviato';
    case Invalid = 'campi';
    case Stale = 'scaduto';
    case Unreachable = 'irraggiungibile';
    case TooCommon = 'diffusa';
    case ResetDone = 'reimpostata';
    case Changed = 'cambiata';
    case Mismatch = 'attuale';
    case ClosedAccount = 'chiuso';
    case Reopened = 'riaperto';
    case Revoked = 'revocate';
    case SessionExpired = 'scaduta';
    case Elsewhere = 'altrove';
    case SignedOut = 'uscita';
    case AddressChanged = 'indirizzo';
    case Reclaimed = 'ripreso';
    case ViewSaved = 'aspetto';
    case NameSaved = 'nome';
    case NameRefused = 'nome-rifiutato';
    case BoardSaved = 'quadro';
    case Created = 'creato';
    case Saved = 'salvato';
    case Archived = 'archiviato';
    case Restored = 'ripristinato';
    case Full = 'pieno';
    case ViewStored = 'vista-salvata';
    case ViewReplaced = 'vista-aggiornata';
    case ViewForgotten = 'vista-tolta';
    case ViewUnnamed = 'vista-senza-nome';
    case ViewsFull = 'viste-piene';
    case Suspended = 'sospeso';
    case Resumed = 'ripreso';
    case Needed = 'necessario';
    case Giveup = 'rinunciabile';
    case Reverted = 'riportato';
    case Deleted = 'eliminato';
    case Reached = 'raggiunto';
    case Abandoned = 'abbandonato';
    case Closed = 'chiusa';
    case ClosedAll = 'chiuse';
    case LimitSaved = 'tetto';
    case Gone = 'sparita';
    case Taken = 'occupato';
    case Armed = 'attivato';
    case Disarmed = 'disattivato';
    case CodeMismatch = 'codice';
    case InvitesSpent = 'inviti-finiti';
    case Invited = 'invitato';
    case Withdrawn = 'ritirato';
    case RoleSaved = 'ruolo';
    case Removed = 'tolto';
    case Observing = 'osservo';
    case ObserveRefused = 'osservabile';
    case RestoredSelf = 'tornato';
    case AccessRequested = 'accesso';
    case AccessPending = 'attesa';
    case LastOwner = 'ultimo';
    case MemberTaken = 'preso';
    case Joined = 'entrato';
    case Requested = 'chiesto';
    case Granted = 'concesso';
    case Dropped = 'lasciato';
    case ConsentNeeded = 'consenso';
    case Started = 'avviato';
    case Planted = 'esempi';
    case Uprooted = 'senza_esempi';
    case KeyAdded = 'chiave_aggiunta';
    case KeyRemoved = 'chiave_tolta';
    case KeyRefused = 'chiave_rifiutata';
    case KeysFew = 'poche_chiavi';
    case KeyUnregistered = 'chiave_non_registrata';
    case KeyLast = 'ultima_chiave';
    case PasswordOff = 'password_spenta';
    case PasswordOn = 'password_accesa';
    case KeyCreated = 'chiave_creata';
    case ApiRevoked = 'chiave_revocata';
    case InstalmentAdded = 'rata';
    case InstalmentFull = 'rata-oltre-il-limite';
    case BalancesSaved = 'saldi';
    case SalaryAnswered = 'non-stipendio';
}
