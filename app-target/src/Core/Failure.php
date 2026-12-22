<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * La forma con cui un errore esce verso chi ha chiesto dati, con codici stabili in inglese.
 * Mai tracce o percorsi; il riferimento lega la risposta al registro.
 */
final class Failure
{
    /** Il codice di stato, ripetuto nel corpo perché il corpo si conserva da solo. */
    public const STATUS = 'status';

    /** La parola stabile che dice quale caso si è verificato. */
    public const CODE = 'error';

    /** Che cosa non è successo, in una riga, per chi legge. */
    public const TITLE = 'title';

    /** Che cosa fare adesso. */
    public const TEXT = 'text';

    /** Il ponte verso il registro. */
    public const REFERENCE = 'reference';

    /** Fra quanti secondi ha senso riprovare, dove una risposta lo sa. */
    public const RETRY_AFTER = 'retry_after';

    /**
     * I campi di ogni risposta di errore, tutti e soli, in quest'ordine.
     *
     * @var list<string>
     */
    public const FIELDS = [self::STATUS, self::CODE, self::TITLE, self::TEXT, self::REFERENCE];

    /**
     * Il solo campo facoltativo, quando c'è un'attesa vera.
     *
     * @var list<string>
     */
    public const OPTIONAL = [self::RETRY_AFTER];

    /** Quello che è arrivato è più grande di quanto si accetti. */
    public const TOO_LARGE = FailureCode::TooLarge->value;

    /** La macchina è sotto carico e questa richiesta si può rimandare. */
    public const OVERLOADED = FailureCode::Overloaded->value;

    /** Serve una sessione e non ce n'è una. */
    public const SESSION_REQUIRED = FailureCode::SessionRequired->value;

    /** L'invio non porta la prova di provenienza, o ne porta una che non torna. */
    public const CSRF_FAILED = FailureCode::CsrfFailed->value;

    /** La prova di provenienza di questo invio era già stata spesa. */
    public const PROOF_SPENT = FailureCode::ProofSpent->value;

    /** Il conto non ha ancora messo in vigore il secondo fattore. */
    public const SECOND_FACTOR_REQUIRED = FailureCode::SecondFactorRequired->value;

    /** Un'osservazione è in corso, e finché dura niente cambia. */
    public const IMPERSONATION_READ_ONLY = FailureCode::ImpersonationReadOnly->value;

    /** Troppe richieste nella finestra concessa. */
    public const TOO_MANY_REQUESTS = FailureCode::TooManyRequests->value;

    /** La richiesta non si legge: host fuori dall'elenco, corpo non interpretabile. */
    public const BAD_REQUEST = FailureCode::BadRequest->value;

    /** Quello che è stato chiesto non c'è, per chi ha chiesto. */
    public const NOT_FOUND = FailureCode::NotFound->value;

    /** Il percorso c'è e non accetta questo metodo. */
    public const METHOD_NOT_ALLOWED = FailureCode::MethodNotAllowed->value;

    /** La riga è cambiata sotto le mani di chi la stava modificando. */
    public const CONFLICT = FailureCode::Conflict->value;

    /** L'invio non rispetta lo schema della rotta. */
    public const INVALID_INPUT = FailureCode::InvalidInput->value;

    /** Un difetto del programma, oppure una configurazione che non si legge. */
    public const INTERNAL = FailureCode::Internal->value;

    /** Una dipendenza essenziale non risponde, oppure l'installazione non c'è. */
    public const UNAVAILABLE = FailureCode::Unavailable->value;

    /** La richiesta non è partita perché manca la rete: lo scrive il lavoratore di servizio, senza correlazione. */
    public const OFFLINE = FailureCode::Offline->value;

    /** Le tre risposte dell'API pubblica a chi non porta una credenziale valida o esce dal proprio ambito. */
    public const API_UNAUTHORIZED = FailureCode::ApiUnauthorized->value;
    public const API_TOKEN_EXPIRED = FailureCode::ApiTokenExpired->value;
    public const API_FORBIDDEN = FailureCode::ApiForbidden->value;

    /**
     * Il codice stabile di uno stato quando chi risponde non ne dichiara uno.
     *
     * @var array<int, string>
     */
    public const OF_STATUS = [
        400 => self::BAD_REQUEST,
        401 => self::SESSION_REQUIRED,
        403 => self::NOT_FOUND,
        404 => self::NOT_FOUND,
        405 => self::METHOD_NOT_ALLOWED,
        409 => self::CONFLICT,
        413 => self::TOO_LARGE,
        422 => self::INVALID_INPUT,
        429 => self::TOO_MANY_REQUESTS,
        500 => self::INTERNAL,
        503 => self::UNAVAILABLE,
    ];

    /** Il codice di uno stato che nessuno ha nominato: quello del difetto. Pura. */
    public static function codeOf(int $status): string
    {
        return self::OF_STATUS[$status] ?? self::INTERNAL;
    }

    /**
     * Il corpo di una risposta di errore: i campi obbligatori in ordine, poi il facoltativo; il resto si scarta. Pura.
     *
     * @param array{title: string, text: string, reference: ?string} $message
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function payload(int $status, string $code, array $message, array $extra = []): array
    {
        $body = [
            self::STATUS => $status,
            self::CODE => $code,
            self::TITLE => $message['title'],
            self::TEXT => $message['text'],
            self::REFERENCE => $message['reference'],
        ];

        foreach (self::OPTIONAL as $field) {
            if (array_key_exists($field, $extra)) {
                $body[$field] = $extra[$field];
            }
        }

        return $body;
    }

    /**
     * La risposta di errore pronta da mandare.
     *
     * @param array{title: string, text: string, reference: ?string} $message
     * @param array<string, mixed>  $extra
     * @param array<string, string> $headers
     */
    public static function json(
        int $status,
        string $code,
        array $message,
        array $extra = [],
        array $headers = [],
    ): Response {
        return Response::json($status, self::payload($status, $code, $message, $extra), $headers);
    }

    /**
     * Che cosa manca o avanza in un corpo di errore; vuoto se la forma torna. Pura.
     *
     * @param array<string, mixed> $body
     * @return list<string>
     */
    public static function missing(array $body): array
    {
        $findings = [];

        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $body)) {
                $findings[] = 'manca il campo ' . $field;
            }
        }

        foreach (array_keys($body) as $field) {
            if (!in_array($field, self::FIELDS, true) && !in_array($field, self::OPTIONAL, true)) {
                $findings[] = 'porta il campo ' . (string) $field . ', che la forma non prevede';
            }
        }

        if ($findings !== []) {
            return $findings;
        }

        if (!is_string($body[self::CODE]) || $body[self::CODE] === '') {
            $findings[] = 'il codice stabile è vuoto';
        } elseif (is_string($body[self::TITLE]) && $body[self::CODE] === $body[self::TITLE]) {
            $findings[] = 'il codice stabile è il messaggio';
        }

        if (!is_string($body[self::REFERENCE]) || $body[self::REFERENCE] === '') {
            $findings[] = 'manca l\'identificatore di correlazione';
        }

        if ($body[self::STATUS] !== (int) $body[self::STATUS]) {
            $findings[] = 'il codice di stato non è un numero';
        }

        return $findings;
    }
}
