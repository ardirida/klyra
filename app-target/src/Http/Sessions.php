<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\SecurityHeaders;
use Wf\Data\EventLog;
use Wf\Data\Tokens;
use Wf\Data\Users;
use Wf\Domain\Elapsed;
use Wf\Security\Csrf;
use Wf\Security\Session;
use Wf\Security\SessionStore;
use Wf\Security\Token;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * Le sessioni: da dove si è dentro e da dove si esce.
 * I quattro gesti tolgono accesso e non lo danno, quindi non chiedono la password.
 */
final class Sessions
{
    use SecurityNotice;
    use DeniedNote;
    use KeysChoice;
    use LinkPage;

    /** Il prefisso dei testi della pagina che chiude tutto da un collegamento. */
    private const LINK_TEXT = 'sessions.link';

    /** Il campo con la sessione da chiudere. */
    public const SESSION_FIELD = 'session';

    /** Il campo con il tetto scelto. */
    public const LIMIT_FIELD = 'limit';

    /** La chiave con i secondi che restano. */
    public const LEFT = 'left';

    /** Gli eventi delle quattro azioni nel registro tecnico. */
    private const SIGN_OUT_EVENT = 'session.signout';
    private const REVOKE_EVENT = SessionStore::REVOKE_EVENT;
    private const LIMIT_EVENT = 'session.limit';

    /** L'identificativo dell'avviso di esito. */
    private const NOTICE_ID = 'sessions-notice';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco, con l'avviso lasciato dall'invio precedente. */
    public function index(): Response
    {
        $identity = $this->identity();

        $this->context->events()->record(
            'session.list',
            EventLog::SUCCESS,
            $identity,
            $identity,
        );

        return Response::html(Response::STATUS_OK, $this->page(
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }

    /** I secondi che restano a questa sessione. La domanda non la rinnova. */
    public function state(): Response
    {
        $session = $this->context->session() ?? [];

        return Response::json(Response::STATUS_OK, [
            self::LEFT => Session::secondsLeft(
                (int) ($session['expires'] ?? 0),
                (int) ($session['idles_at'] ?? 0),
                $this->context->now(),
            ),
        ]);
    }

    /** L'uscita: chiude la sessione sul server e chiede al browser di svuotare cache, cookie e depositi. */
    public function signOut(): Response
    {
        $identity = $this->identity();
        $print = $this->currentPrint();

        $this->context->sessions()->close($print, $identity);
        $this->context->endSession();

        $this->context->logger()->write(
            Logger::INFO,
            self::SIGN_OUT_EVENT,
            'success',
            'Uscita dal proprio conto.',
            $identity,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::SIGNED_OUT,
            SecurityHeaders::clearing(),
        );
    }

    /** Chiude una sessione dell'elenco; se è quella in uso, vale come uscita. */
    public function revoke(): Response
    {
        $identity = $this->identity();
        $chosen = (string) ($this->context->form(self::SESSION_FIELD) ?? '');
        $current = $this->currentPrint();

        $closed = $this->context->atomically(function () use ($identity, $chosen): bool {
            if (!$this->context->sessions()->closeOwn($identity, $chosen)) {
                return false;
            }

            $this->announce($identity, 'email.session_revoked');

            return true;
        });

        if (!$closed) {
            $this->note(self::REVOKE_EVENT, 'Revoca di una sessione che non c\'era.');

            return $this->back(Routes::GONE);
        }

        return $this->revoked($identity, $chosen, $current);
    }

    /** La chiusura riuscita: la voce del registro, e l'uscita se era la sessione in uso. */
    private function revoked(int $identity, string $chosen, string $current): Response
    {
        $this->context->logger()->write(
            Logger::INFO,
            self::REVOKE_EVENT,
            'success',
            'Sessione chiusa dall\'elenco.',
            $identity,
        );

        if (hash_equals($current, $chosen)) {
            $this->context->endSession();

            return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SIGN_IN, SecurityHeaders::clearing());
        }

        return $this->back(Routes::CLOSED);
    }

    /** Chiude tutte le sessioni tranne questa, che cambia identificativo. */
    public function revokeAll(): Response
    {
        $identity = $this->identity();
        $store = $this->context->sessions();
        $print = $this->currentPrint();

        $done = $this->context->atomically(function () use ($store, $identity, $print): array {
            $closed = $store->revokeAll($identity, $print);
            $rotated = $store->rotate($print);

            $this->revokeChosenKeys($identity);

            $this->announce($identity, 'email.sessions_revoked');

            return ['closed' => $closed, 'session' => $rotated];
        });

        $this->context->replaceSession($done['session']);

        $this->context->logger()->write(
            Logger::INFO,
            self::REVOKE_EVENT,
            'success',
            'Chiuse tutte le sessioni tranne quella corrente: ' . $done['closed'] . '.',
            $identity,
        );

        return $this->back(Routes::CLOSED_ALL);
    }

    /** Scrive quante sessioni tenere aperte insieme e lo applica subito, chiudendo le meno usate. */
    public function limit(): Response
    {
        $identity = $this->identity();
        $chosen = $this->limitIn($this->context->form(self::LIMIT_FIELD));

        if ($chosen === null) {
            $this->note(self::LIMIT_EVENT, 'Tetto di sessioni fuori dagli estremi dichiarati.');

            return $this->back(Routes::INVALID);
        }

        $this->people()->chooseSessionLimit($identity, $chosen);
        $this->context->sessions()->enforce($identity, $chosen);

        $this->context->events()->record(self::LIMIT_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::LIMIT_EVENT,
            'success',
            'Tetto di sessioni aperte insieme portato a ' . $chosen . '.',
            $identity,
        );

        return $this->back(Routes::LIMIT_SAVED);
    }

    /** La pagina del collegamento che chiude ogni accesso, arrivato con l'avviso di un ingresso nuovo. */
    public function offer(): Response
    {
        $token = Token::presented($this->context->segment());
        $holder = $token === null
            ? null
            : (new Tokens($this->context->database()))->holderOf(
                Token::fingerprint($token),
                Token::SESSION_REVOKE,
                $this->context->now(),
            );

        return $holder === null
            ? $this->expired()
            : Response::html(Response::STATUS_OK, $this->linkPage(self::LINK_TEXT, Routes::REVOKE . '/' . $token));
    }

    /** Chiude ogni accesso di chi ha il collegamento e porta all'ingresso con l'invito a cambiare password. */
    public function revokeByLink(): Response
    {
        $token = Token::presented($this->context->segment());

        if ($token === null) {
            return $this->expired();
        }

        $outcome = $this->context->atomically(function () use ($token): ?array {
            $holder = (new Tokens($this->context->database()))->claim(
                Token::fingerprint($token),
                Token::SESSION_REVOKE,
                $this->context->now(),
            );

            if ($holder === null) {
                return null;
            }

            return ['holder' => $holder, 'closed' => $this->context->closeAccesses($holder)];
        });

        if ($outcome === null) {
            return $this->expired();
        }

        $holder = $outcome['holder'];
        $closed = $outcome['closed'];

        $this->context->logger()->write(
            Logger::INFO,
            self::REVOKE_EVENT,
            'success',
            'Chiuse tutte le sessioni da collegamento: ' . $closed . '.',
            $holder,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::REVOKED,
        );
    }

    /** La risposta a un collegamento che non vale: un esito solo, per non aiutare chi prova a caso. */
    private function expired(): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::REVOKE_EVENT,
            'denied',
            'Collegamento di chiusura scaduto, già usato o sconosciuto.',
        );

        return Response::html(
            Response::STATUS_GONE,
            $this->linkPage(self::LINK_TEXT, Routes::REVOKE . '/', $this->context->text(self::LINK_TEXT . '.expired')),
        );
    }

    /** Il tetto inviato, oppure null se non è ammesso. */
    private function limitIn(?string $written): ?int
    {
        if ($written === null || preg_match('/^[0-9]{1,2}$/', $written) !== 1) {
            return null;
        }

        $value = (int) $written;

        return $value >= SessionStore::MIN_LIMIT && $value <= SessionStore::MAX_LIMIT ? $value : null;
    }

    /**
     * Le righe dell'elenco, una per sessione.
     *
     * @return list<array{id: string, current: bool, device: string, started: string, seen: string}>
     */
    private function rows(int $now, string $current): array
    {
        $rows = [];

        foreach ($this->context->sessions()->listOf($this->identity(), $now, $current) as $session) {
            $rows[] = [
                'id' => $session['id'],
                'current' => $session['current'],
                'device' => $this->context->deviceText($session),
                'started' => $this->elapsedText((int) $session['created'], $now),
                'seen' => $this->elapsedText((int) $session['seen'], $now),
            ];
        }

        return $rows;
    }

    /** Il tempo passato da un istante, a parole, con giorno e ora. */
    private function elapsedText(int $moment, int $now): string
    {
        $stamp = Session::stamp($moment);

        return $this->context->text('sessions.when.at', [
            'elapsed' => $this->context->text('sessions.when.' . Elapsed::shapeOf($moment, $now), [
                'number' => (string) Elapsed::countOf($moment, $now),
            ]),
            'instant' => $this->context->text('when.instant', [
                'date' => Formatter::date($stamp) ?? $stamp,
                'clock' => gmdate('H:i', $moment),
            ]),
        ]);
    }

    /** L'avviso dell'esito, già reso, con il tono adatto. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::CLOSED => [Component::TONE_SUCCESS, 'notice.done', 'sessions.closed'],
            Routes::CLOSED_ALL => [Component::TONE_SUCCESS, 'notice.done', 'sessions.closed_all'],
            Routes::LIMIT_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'sessions.limit_saved'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'sessions.gone'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'sessions.invalid'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => $tone,
            'title' => $this->context->text($title),
            'text' => $this->context->text($text),
            'dismissible' => true,
            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** Il ritorno alla schermata con l'esito, con una redirezione. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SESSIONS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il riassunto della sessione in uso. */
    private function currentPrint(): string
    {
        $session = $this->context->session();

        if ($session === null) {
            throw new ForbiddenError('Schermata delle sessioni raggiunta senza una sessione.');
        }

        return (string) $session['id'];
    }

    /** Chi chiede; il controllo resta anche se la rotta è già riservata. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Schermata delle sessioni raggiunta senza identità.');
        }

        return $identity;
    }

    /** Il deposito della propria riga, con il tetto delle sessioni. */
    private function people(): Users
    {
        return new Users($this->context->database());
    }

    /** La schermata, con o senza avviso. */
    private function page(?string $notice): string
    {
        $this->context->streamHead();

        $now = $this->context->now();
        $current = $this->currentPrint();
        $limit = $this->limitVariables();

        return Response::view(__DIR__ . '/../View/sessions.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('sessions.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('sessions.intro'),
            'caption' => $this->context->text('sessions.caption'),
            'orderedBy' => 2,
            'columns' => [
                $this->context->text('sessions.column.device'),
                $this->context->text('sessions.column.started'),
                $this->context->text('sessions.column.seen'),
                $this->context->text('sessions.column.action'),
            ],
            'rows' => $this->rows($now, $current),
            'currentLabel' => $this->context->text('sessions.current'),
            'revokeLabel' => $this->context->text('sessions.revoke'),
            'revokePath' => Routes::SESSIONS_REVOKE,
            'allTitle' => $this->context->text('sessions.all.title'),
            'allText' => $this->context->text('sessions.all.text'),
            'allLabel' => $this->context->text('sessions.all.submit'),
            'allPath' => Routes::SESSIONS_REVOKE_ALL,
            'keysChoice' => $this->keysChoice($this->identity(), 'sessions-all'),
        ] + $limit + [
            'sessionField' => self::SESSION_FIELD,
            'backLabel' => $this->context->text('sessions.back.link'),
            'backPath' => Routes::PROFILE,
            'notice' => $notice,
            'token' => Csrf::tokenFor($current, $this->context->key()),
            'tokenField' => Csrf::FIELD,
        ]);
    }

    /**
     * Le variabili del modulo del tetto delle sessioni.
     *
     * @return array<string, mixed>
     */
    private function limitVariables(): array
    {
        $chosen = $this->people()->sessionLimitOf($this->identity());
        $choices = [];

        for ($value = SessionStore::MIN_LIMIT; $value <= SessionStore::MAX_LIMIT; $value++) {
            $choices[] = ['value' => (string) $value, 'chosen' => $value === $chosen];
        }

        return [
            'limitTitle' => $this->context->text('sessions.limit.title'),
            'limitText' => $this->context->text('sessions.limit.text'),
            'limitLabel' => $this->context->text('sessions.limit.label'),
            'limitSubmit' => $this->context->text('sessions.limit.submit'),
            'limitPath' => Routes::SESSIONS_LIMIT,
            'limitField' => self::LIMIT_FIELD,
            'limitChoices' => $choices,
            'limitWidth' => Component::fieldWidth(max(array_map(
                static fn (array $choice): int => mb_strlen((string) $choice['value'], 'UTF-8'),
                $choices,
            ))),
        ];
    }
}
