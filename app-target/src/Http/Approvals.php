<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\PermissionError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\Approvals as ApprovalStore;
use Wf\Data\EventLog;
use Wf\Data\Memberships;
use Wf\Data\Users;
use Wf\Domain\Access;
use Wf\Domain\Approval;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\Session;
use Wf\View\Component;

/**
 * Le operazioni che non si disfano e la seconda persona che le guarda.
 * Chiusura del conto, esportazione completa, rimozione di un membro e ogni decisione su chi possiede lo spazio chiedono
 * il consenso di un altro proprietario; da soli servono password e nome riscritto.
 */
final class Approvals
{
    use DeniedNote;
    use SpaceNotice;

    /** Campo dell'operazione. */
    public const OPERATION_FIELD = 'operation';

    /** Campo dell'appartenenza che l'operazione riguarda. */
    public const MEMBER_FIELD = 'member';

    /** Campo della richiesta su cui si agisce. */
    public const REQUEST_FIELD = 'request';

    /** Identificativo dell'avviso in cima alla schermata. */
    private const NOTICE_ID = 'approvals-notice';

    /** Prefisso dei testi che descrivono un'operazione. */
    private const OPERATION_TEXT = 'approvals.operation.';

    /** Ore di vita di una richiesta, ricavate dalla durata dichiarata. */
    private const LIFETIME_HOURS = Approval::LIFETIME_SECONDS / 3600;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /**
     * La schermata: l'operazione nominata, se c'è, e le richieste in attesa.
     * La chiusura del conto va alla sua schermata, che la chiede già.
     */
    public function index(): Response
    {
        $named = $this->context->query(Routes::OPERATION);

        if ($named === Approval::DELETE_SPACE) {
            return Response::redirect(Response::STATUS_SEE_OTHER, Routes::CLOSURE);
        }

        $outcome = $this->context->query(Routes::OUTCOME);

        return Response::html(Response::STATUS_OK, $this->page(
            $this->noticeFor(is_string($outcome) ? $outcome : null),
        ));
    }

    /**
     * Apre la richiesta e avvisa gli altri proprietari. Una richiesta ripetuta restituisce quella esistente
     * e non manda un secondo messaggio.
     */
    public function request(): Response
    {
        $membership = $this->membership();
        $operation = $this->operationIn($this->context->form(self::OPERATION_FIELD));
        $target = $this->targetFor($operation);

        if ($operation === null || $target === null) {
            $this->note(ApprovalStore::REQUEST_EVENT, 'Richiesta di consenso con operazione o oggetto fuori dalle scelte ammesse.');

            return $this->back($operation, Routes::INVALID);
        }

        $opened = $this->context->atomically(function () use ($operation, $target, $membership): array {
            $opened = $this->store()->open($operation, $target, $this->context->now());

            if ($opened['fresh']) {
                $this->context->events()->record(
                    ApprovalStore::REQUEST_EVENT,
                    EventLog::SUCCESS,
                    $membership->userId,
                    $opened['request']['id'],
                );

                $this->announce($operation, $membership);
            }

            return $opened;
        });

        return $this->back($operation, Routes::REQUESTED);
    }

    /**
     * Concede una richiesta di un altro proprietario. Chi chiede non concede a sé stesso: lo impedisce lo strato
     * dati.
     */
    public function grant(): Response
    {
        $membership = $this->membership();
        $chosen = $this->identifierIn($this->context->form(self::REQUEST_FIELD));

        if ($chosen === null) {
            $this->note(ApprovalStore::GRANT_EVENT, 'Consenso concesso con identificativo malformato.');

            return $this->back(null, Routes::INVALID);
        }

        if (!$this->store()->grant($chosen, $this->context->now())) {
            $this->note(ApprovalStore::GRANT_EVENT, 'Consenso concesso su una richiesta che non lo aspettava.');

            return $this->back(null, Routes::GONE);
        }

        $this->context->events()->record(
            ApprovalStore::GRANT_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $chosen,
        );

        return $this->back(null, Routes::GRANTED);
    }

    /** Toglie una richiesta, propria o altrui, anche già concessa, finché l'operazione non è compiuta. */
    public function withdraw(): Response
    {
        $membership = $this->membership();
        $chosen = $this->identifierIn($this->context->form(self::REQUEST_FIELD));

        if ($chosen === null) {
            $this->note(ApprovalStore::WITHDRAW_EVENT, 'Ritiro di una richiesta con identificativo malformato.');

            return $this->back(null, Routes::INVALID);
        }

        if (!$this->store()->withdraw($chosen)) {
            $this->note(ApprovalStore::WITHDRAW_EVENT, 'Ritiro di una richiesta che non c\'era più.');

            return $this->back(null, Routes::GONE);
        }

        $this->context->events()->record(
            ApprovalStore::WITHDRAW_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $chosen,
        );

        return $this->back(null, Routes::DROPPED);
    }

    /**
     * Avvisa gli altri proprietari con l'indirizzo della schermata, non con un collegamento che concede:
     * lo seguirebbe il programma di posta che apre i collegamenti in anticipo.
     */
    private function announce(string $operation, Membership $membership): void
    {
        $this->tell($this->memberships()->owners(), $membership->userId, 'email.approval', [
            'requester' => (new Users($this->context->database()))->nameOf($membership->userId),
            'operation' => $this->context->text(self::OPERATION_TEXT . $operation),
            'hours' => (string) self::LIFETIME_HOURS,
            'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::APPROVALS,
        ]);
    }

    /** La schermata, con l'eventuale avviso. Il modulo dell'operazione compare solo se ne è stata nominata una. */
    private function page(?string $notice): string
    {
        $membership = $this->membership();
        $shared = $membership->allows(Permissions::APPROVALS_READ);
        $named = $this->operationIn($this->context->query(Routes::OPERATION));

        // Chi non vede le richieste ha qui una cosa sola da confermare: portare via i propri dati.
        if (!$shared && $named !== Approval::EXPORT) {
            throw new PermissionError('Schermata delle conferme raggiunta da un ruolo che non le vede.');
        }

        $this->context->streamHead();

        $now = $this->context->now();
        $requests = $shared ? $this->requestRows($membership, $now) : null;

        return Response::view(__DIR__ . '/../View/approvals.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('approvals.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('approvals.intro'),
            'notice' => $notice ?? '',
            'passwordInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::INVALID),
            'confirmInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::MISMATCH),
            'gate' => $named === null ? null : $this->gate($named, $now),
            'listTitle' => $this->context->text('approvals.list.title'),
            'listEmpty' => $this->context->text('approvals.list.empty'),
            'listCaption' => $this->context->text('approvals.list.caption'),
            'columns' => [
                $this->context->text('approvals.column.operation'),
                $this->context->text('approvals.column.subject'),
                $this->context->text('approvals.column.requester'),
                $this->context->text('approvals.column.expires'),
                $this->context->text('approvals.column.state'),
                $this->context->text('approvals.column.actions'),
            ],
            'requests' => $requests,
            'grantLabel' => $this->context->text('approvals.grant'),
            'grantPath' => Routes::APPROVALS_GRANT,
            'dropLabel' => $this->context->text('approvals.drop'),
            'dropPath' => Routes::APPROVALS_WITHDRAW,
            'requestField' => self::REQUEST_FIELD,
            'operationField' => self::OPERATION_FIELD,
            'memberField' => self::MEMBER_FIELD,
            'backLabel' => $this->context->text('approvals.back'),
            'backPath' => Routes::SETTINGS,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
        ]);
    }

    /**
     * Le richieste dello spazio, pronte per la tabella.
     *
     * @return list<array<string, mixed>>
     */
    private function requestRows(Membership $membership, int $now): array
    {
        $requests = [];

        foreach ($this->store()->all($now) as $request) {
            $requests[] = [
                'id' => (string) $request['id'],
                'operation' => $this->context->text(self::OPERATION_TEXT . $request['operation']),
                'subject' => $request['subjectName'],
                'requester' => $request['requesterName'],
                'expires' => $this->context->text('when.instant', [
                    'date' => \Wf\View\Formatter::date($request['expiresAt']) ?? '',
                    'clock' => \Wf\Domain\Activity::clock($request['expiresAt']) ?? '',
                ]),
                'state' => $this->context->text(
                    'approvals.state.' . Approval::stateOf($this->shapeOf($request), $now),
                ),
                'granter' => $request['granterName'],
                'grantable' => $membership->allows(Permissions::OWNERSHIP_WRITE)
                    && Approval::grantableBy($this->shapeOf($request), $membership->userId, $now),
            ];
        }

        return $requests;
    }

    /**
     * Il blocco dell'operazione nominata: che cosa fa, da chi dipende e il modulo che la compie.
     *
     * @return array<string, mixed>|null
     */
    private function gate(string $operation, int $now): ?array
    {
        $target = $this->targetFor($operation);

        if ($target === null) {
            return null;
        }

        $membership = $this->membership();
        $own = $membership->allows(Permissions::APPROVALS_READ) ? '' : '.own';
        $situation = $this->consent()->situation($operation, $target, $now);
        $request = $situation['request'];
        $waiting = $request === null ? null : Approval::stateOf($request, $now);

        return [
            'operation' => $operation,
            'title' => $this->context->text(self::OPERATION_TEXT . $operation),
            'text' => $this->context->text('approvals.gate.' . $operation . $own),
            'subject' => $this->subjectOf($operation, $target),
            'member' => in_array($operation, Approval::ON_MEMBER, true) ? (string) $target : '',
            'fields' => $this->ownershipFields($operation),
            'actionPath' => match ($operation) {
                Approval::REMOVE_MEMBER => Routes::MEMBERS_REMOVE,
                Approval::APPOINT_OWNER, Approval::DEMOTE_OWNER => Routes::MEMBERS_ROLE,
                default => Routes::EXPORT,
            },
            'submitLabel' => $this->context->text('approvals.gate.submit.' . $operation),
            'reinforced' => $situation['path'] === Approval::REINFORCED,
            'aloneText' => $this->context->text('approvals.gate.alone' . $own),
            'waitingText' => $this->context->text('approvals.gate.waiting', [
                'number' => (string) self::LIFETIME_HOURS,
            ]),
            'pending' => $waiting === Approval::PENDING,
            'granted' => $waiting === Approval::GRANTED,
            'pendingText' => $this->context->text('approvals.gate.pending'),
            'grantedText' => $this->context->text('approvals.gate.granted'),
            'expires' => $request === null ? '' : $this->context->text('when.instant', [
                'date' => \Wf\View\Formatter::date(Session::stamp($request['expires'])) ?? '',
                'clock' => \Wf\Domain\Activity::clock(Session::stamp($request['expires'])) ?? '',
            ]),
            'askLabel' => $this->context->text('approvals.gate.ask'),
            'askPath' => Routes::APPROVALS_REQUEST,
            'passwordLabel' => $this->context->text('approvals.gate.password'),
            'confirmLabel' => $this->context->text('approvals.gate.confirm'),
            'confirmHint' => $this->context->text('approvals.gate.hint', [
                'name' => $this->subjectOf($operation, $target),
            ]),
            'passwordField' => Consent::PASSWORD_FIELD,
            'confirmField' => Consent::CONFIRM_FIELD,
            'passwordMax' => Password::MAX_LENGTH,
            'requester' => $request !== null && $request['requester'] === $membership->userId,
        ];
    }

    /** I campi già resi delle decisioni sulla proprietà: il ruolo che si dà e, per una nomina, quanto dura. */
    private function ownershipFields(string $operation): string
    {
        $role = match ($operation) {
            Approval::APPOINT_OWNER => Permissions::OWNER,
            Approval::DEMOTE_OWNER => Permissions::GUEST,
            default => null,
        };

        if ($role === null) {
            return '';
        }

        $field = [
            'hint' => null,
            'error' => null,
            'required' => true,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
        ];

        return Component::render(Component::FIELD, $field + [
            'id' => 'approvals-role',
            'name' => Members::ROLE_FIELD,
            'label' => $this->context->text('members.role.label'),
            'type' => 'select',
            'value' => $role,
            'options' => [['value' => $role, 'label' => $this->context->text('members.role.' . $role)]],
        ]) . ($role === Permissions::GUEST ? '' : Component::render(Component::FIELD, $field + [
            'id' => 'approvals-until',
            'name' => Access::UNTIL_FIELD,
            'label' => $this->context->text('members.until.label'),
            'type' => 'select',
            'value' => Access::ALWAYS,
            'options' => array_map(
                fn (string $choice): array => ['value' => $choice, 'label' => $this->context->text('members.until.' . $choice)],
                Access::choices(),
            ),
        ]));
    }

    /** Il nome dell'oggetto dell'operazione, quello da riscrivere nella conferma rinforzata. */
    private function subjectOf(string $operation, int $target): string
    {
        if (in_array($operation, Approval::ON_MEMBER, true)) {
            $found = $this->memberships()->find($target, $this->context->now());

            return $found === null ? '' : $found['name'];
        }

        return $this->memberships()->workspaceName();
    }

    /** L'appartenenza che l'operazione riguarda: il membro nominato, oppure chi agisce. */
    private function targetFor(?string $operation): ?int
    {
        if ($operation === null) {
            return null;
        }

        if (!in_array($operation, Approval::ON_MEMBER, true)) {
            return $this->memberships()->own();
        }

        $presented = $this->context->form(self::MEMBER_FIELD) ?? $this->context->query(Routes::IDENTIFIER);
        $chosen = $this->identifierIn($presented);
        $found = $chosen === null ? null : $this->memberships()->find($chosen, $this->context->now());

        return $found === null || !Members::reaches($operation, $found, $this->membership()) ? null : $chosen;
    }

    /**
     * La forma che il modello sa leggere, presa da una riga dell'elenco.
     *
     * @param array{requester: int, granter: ?int, expires: int} $request
     * @return array{requester: int, granter: ?int, expires: int}
     */
    private function shapeOf(array $request): array
    {
        return [
            'requester' => $request['requester'],
            'granter' => $request['granter'],
            'expires' => $request['expires'],
        ];
    }

    /** L'operazione presentata, oppure null se non è dichiarata. */
    private function operationIn(mixed $presented): ?string
    {
        if (!is_string($presented) || !Approval::declares($presented)) {
            return null;
        }

        return $presented;
    }

    /** L'identificativo presentato, oppure null se non ne ha la forma. */
    private function identifierIn(mixed $presented): ?int
    {
        if (!is_string($presented) || preg_match(ApprovalStore::IDENTIFIER_SHAPE, $presented) !== 1) {
            return null;
        }

        return (int) $presented;
    }

    /** L'avviso dell'esito, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::REQUESTED => [Component::TONE_SUCCESS, 'notice.done', 'approvals.requested'],
            Routes::GRANTED => [Component::TONE_SUCCESS, 'notice.done', 'approvals.granted'],
            Routes::DROPPED => [Component::TONE_SUCCESS, 'notice.done', 'approvals.dropped'],
            Routes::CONSENT_NEEDED => [Component::TONE_DANGER, 'notice.failed', 'approvals.needed'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'approvals.gone'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'approvals.mismatch'],
            Routes::REFUSED => [Component::TONE_DANGER, 'notice.failed', 'approvals.refused'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'approvals.invalid'],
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
            'transient' => false,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** Il ritorno alla schermata, con l'operazione e l'esito. */
    private function back(?string $operation, string $outcome): Response
    {
        $query = Routes::OUTCOME . '=' . $outcome;

        if ($operation !== null) {
            $query .= '&' . Routes::OPERATION . '=' . rawurlencode($operation);
        }

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::APPROVALS . '?' . $query);
    }

    /** Il deposito delle richieste di consenso, legato allo spazio di chi chiede. */
    private function store(): ApprovalStore
    {
        return new ApprovalStore($this->context->database(), $this->membership());
    }

    /** Il deposito dei membri, legato allo spazio di chi chiede. */
    private function memberships(): Memberships
    {
        return new Memberships($this->context->database(), $this->membership());
    }

    /** Chi controlla se un'operazione ha il consenso che le serve. */
    private function consent(): Consent
    {
        return new Consent($this->context, $this->membership());
    }

    /** Lo spazio e il ruolo di chi guarda. Senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata delle conferme raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
