<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Il genere di un messaggio, cioè chi lo può provocare.
 *
 * Ogni genere ha il proprio tetto verso la stessa casella: chi ne esaurisce uno non toglie posto agli altri.
 */
enum MailKind: string
{
    /** Un avviso su quello che è successo al proprio conto: lo provoca solo chi ci è dentro. */
    case Notice = 'notice';

    /** Il collegamento che conferma un indirizzo: lo provoca chiunque lo scriva in un modulo. */
    case Address = 'address';

    /** Il collegamento per scegliere una password nuova: lo provoca chiunque scriva un indirizzo. */
    case Recovery = 'recovery';

    /** Un messaggio da parte di un'altra persona: un invito, una domanda, una richiesta di consenso. */
    case Person = 'person';
}
