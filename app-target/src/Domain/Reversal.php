<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Da che cosa si torna indietro, e come: annullamento immediato, cestino o nessuno dei due.
 *
 * Ogni azione distruttiva ha una riga qui; una prova confronta l'elenco con il registro. Pura.
 */
final class Reversal
{
    /** L'annullamento nel messaggio di esito, poi il cestino. */
    public const UNDO = ReversalClass::Undo->value;

    /** Il solo cestino. */
    public const TRASH = ReversalClass::Trash->value;

    /** Nessuna delle due, con la ragione. */
    public const OTHER = ReversalClass::Other->value;

    /** Le tre classi. */
    public const CLASSES = [self::UNDO, self::TRASH, self::OTHER];

    /** Secondi in cui il messaggio offre l'annullamento: trenta, misurati sull'istante del database. */
    public const WINDOW_SECONDS = 30;

    /**
     * I verbi finali che dicono che qualcosa se ne va, per la prova.
     *
     * @var list<string>
     */
    public const DESTRUCTIVE_VERBS = [
        'archive',
        'cancel',
        'clear',
        'close',
        'delete',
        'forget',
        'purge',
        'remove',
        'replace',
        'reset',
        'revoke',
        'withdraw',
    ];

    /**
     * Ogni azione distruttiva, con la sua classe e la ragione quando non torna indietro.
     *
     * @var array<string, array{class: string, reason: ?string}>
     */
    public const ACTIONS = [
        'recurring.delete' => ['class' => self::UNDO, 'reason' => null],
        'goal.delete' => ['class' => self::UNDO, 'reason' => null],
        'scenario.delete' => ['class' => self::UNDO, 'reason' => null],
        'loan.delete' => ['class' => self::UNDO, 'reason' => null],

        'account.archive' => [
            'class' => self::OTHER,
            'reason' => 'Il conto non si cancella: i movimenti lo nominano. Si archivia, e da archiviato torna in servizio con il proprio comando, che è un ritorno completo e non un rimedio a un errore.',
        ],
        'account.delete' => [
            'class' => self::OTHER,
            'reason' => 'Nessuna schermata produce questo gesto: il nome resta nel registro perché la conversione dei dati vecchi lo ha lasciato in tabella, e una pagina che non sapesse nominarlo tacerebbe proprio sulla storia più lontana.',
        ],
        'account.close' => [
            'class' => self::OTHER,
            'reason' => 'La chiusura del conto non ha bisogno di un annullamento immediato perché ha trenta giorni di ripensamento, che sono la stessa cosa su una scala diversa: fino alla scadenza si rientra e il conto torna com\'era.',
        ],
        'movements.import' => [
            'class' => self::OTHER,
            'reason' => 'In modo sostitutivo l\'importazione rimpiazza righe che non finiscono nel cestino, ed è una delle due azioni dichiarate non annullabili: si difende prima invece che dopo, chiedendo di digitare quante righe verranno rimpiazzate.',
        ],
        'view.forget' => [
            'class' => self::OTHER,
            'reason' => 'Una vista salvata è un filtro con un nome, non un dato: rifarla costa i due gesti con cui era stata fatta, e un cestino delle viste sarebbe una schermata in più per qualcosa che nessuno perde.',
        ],
        'member.remove' => [
            'class' => self::OTHER,
            'reason' => 'Togliere una persona dallo spazio è una decisione sulla riservatezza, e un annullamento che la riportasse dentro con un tocco renderebbe facile rimetterci qualcuno per sbaglio. Si invita di nuovo, che è lo stesso gesto con cui era entrata.',
        ],
        'passkey.remove' => [
            'class' => self::OTHER,
            'reason' => 'Una chiave tolta non si rimette: quello che se ne va è la fiducia in un dispositivo, e ridarla deve costare la registrazione, cioè il gesto che l\'aveva data la prima volta.',
        ],
        'api_token.revoke' => [
            'class' => self::OTHER,
            'reason' => 'Una chiave revocata è una chiave che potrebbe essere stata rubata: rimetterla in servizio annullerebbe la difesa invece dell\'errore. Se ne crea un\'altra, e il programma riceve la nuova.',
        ],
        'invitation.revoke' => [
            'class' => self::OTHER,
            'reason' => 'Un invito ritirato è un indirizzo a cui si è deciso di non aprire: si manda un invito nuovo, che è il gesto originale, e nel frattempo il collegamento vecchio resta morto.',
        ],
        'approval.withdraw' => [
            'class' => self::OTHER,
            'reason' => 'Ritirare il proprio consenso a un\'operazione è già l\'annullamento di qualcosa: annullare il ritiro vorrebbe dire riconcedere un consenso, che è una decisione da prendere di nuovo e non da rimediare.',
        ],
        'session.close' => [
            'class' => self::OTHER,
            'reason' => 'Uscire non perde lavoro: quello che si è salvato resta, e per tornare si entra, che è il gesto che si fa comunque.',
        ],
        'session.revoke' => [
            'class' => self::OTHER,
            'reason' => 'Chiudere una sessione altrove è una difesa: chi la usa dall\'altra parte potrebbe non essere chi la ha aperta, e un annullamento gliela restituirebbe.',
        ],
        'recovery.reset' => [
            'class' => self::OTHER,
            'reason' => 'La password nuova sostituisce la vecchia, che nessuno conserva in chiaro e che quindi non si potrebbe rimettere: si cambia di nuovo, con lo stesso modulo.',
        ],
        'session.purge' => [
            'class' => self::OTHER,
            'reason' => 'Non è un gesto di una persona: è la pulizia periodica che toglie le sessioni scadute, cioè righe che non servono più a nessuno.',
        ],
        'ratelimit.purge' => [
            'class' => self::OTHER,
            'reason' => 'Non è un gesto di una persona: è la pulizia periodica dei conteggi di frequenza già scaduti.',
        ],
        'ratelimit.clear' => [
            'class' => self::OTHER,
            'reason' => 'Non è un gesto di una persona: azzera il conteggio di chi è stato bloccato quando la difesa ha finito il proprio compito, e riportarlo indietro rimetterebbe un blocco che si è deciso di togliere.',
        ],
    ];

    /** Se la finestra dell'annullamento è ancora aperta. */
    public static function within(?int $deletedAt, int $now): bool
    {
        if ($deletedAt === null) {
            return false;
        }

        return $now >= $deletedAt && $now - $deletedAt <= self::WINDOW_SECONDS;
    }

    /** La classe di un'azione, o null se non è dichiarata. */
    public static function classOf(string $action): ?string
    {
        return self::ACTIONS[$action]['class'] ?? null;
    }

    /** Se l'azione offre l'annullamento nel suo messaggio. */
    public static function undoable(string $action): bool
    {
        return self::classOf($action) === self::UNDO;
    }
}
