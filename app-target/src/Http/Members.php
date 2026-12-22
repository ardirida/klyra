<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\Closure;
use Wf\Data\EventLog;
use Wf\Data\InvitationObstacle;
use Wf\Data\Invitations;
use Wf\Data\Memberships;
use Wf\Data\Operations;
use Wf\Data\Signup;
use Wf\Data\Users;
use Wf\Domain\Access;
use Wf\Domain\Approval;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Fields;
use Wf\Security\Impersonation;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;
use Wf\Security\Token;
use Wf\Domain\CalendarDate;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * I membri dello spazio e chi decide chi entra.
 *
 * L'elenco lo vedono tutti; comandi e indirizzi solo chi possiede lo spazio. Togliere qualcuno chiude
 * subito le sue sessioni e lascia allo spazio i dati che aveva scritto.
 */
final class Members
{
    use CredentialCheck;
    use DeniedNote;
    use SpaceNotice;

    /** Il nome nel registro della proprietà data e di quella tolta. */
    private const ROLE_EVENTS = [Permissions::OWNER => 'member.promote', Permissions::GUEST => 'member.demote'];

    /** Il campo dell'indirizzo da invitare. */
    public const EMAIL_FIELD = 'email';

    /** Il campo del ruolo che una decisione sulla proprietà dà. */
    public const ROLE_FIELD = 'role';

    /** La lettera che racconta la proprietà data e quella tolta. */
    private const ROLE_LETTERS = [Permissions::OWNER => 'email.ownership_given', Permissions::GUEST => 'email.ownership_taken'];

    /** Il campo dell'appartenenza su cui si agisce. */
    public const MEMBER_FIELD = 'member';

    /** Il campo dell'invito da ritirare. */
    public const INVITATION_FIELD = 'invitation';

    /** L'identificativo dell'avviso in cima. */
    private const NOTICE_ID = 'members-notice';

    /** L'identificativo del modulo di invito. */
    private const INVITE_FORM = 'members-invite';

    /** L'identificativo del modulo per chiedere di scrivere. */
    private const REQUEST_FORM = 'members-request';

    /** I giorni di validità di un invito, ricavati dalla durata dichiarata. */
    private const INVITE_DAYS = Invitations::LIFETIME_SECONDS / 86400;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco dei membri, con o senza comandi. Nel registro va chi guarda davvero, anche durante un'osservazione. */
    public function index(): Response
    {
        $outcome = $this->context->query(Routes::OUTCOME);
        $viewer = $this->ownMembership();

        $this->context->events()->record(
            'member.list',
            EventLog::SUCCESS,
            $viewer->userId,
            $viewer->workspaceId,
        );

        return Response::html(Response::STATUS_OK, $this->page($this->noticeFor(is_string($outcome) ? $outcome : null)));
    }

    /**
     * Invita un indirizzo nello spazio come ospite, con la password corrente.
     *
     * Un indirizzo che ha già un conto lo scopre solo all'accettazione, per non far sapere chi è iscritto.
     */
    public function invite(): Response
    {
        $membership = $this->membership();
        $now = $this->context->now();
        $obstacle = $this->invitations()->obstacle($now);

        if ($obstacle !== null) {
            $this->note(Invitations::SEND_EVENT, 'Invito che lo spazio adesso non può mandare: ' . $obstacle->value . '.');

            return $this->back($obstacle === InvitationObstacle::Full ? Routes::FULL : Routes::INVITES_SPENT);
        }

        $email = Authentication::email((string) ($this->context->form(self::EMAIL_FIELD) ?? ''));

        if ($email === null) {
            $this->note(Invitations::SEND_EVENT, 'Invito con un indirizzo che non è di posta.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::INVALID)));
        }

        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($membership->userId);

        if ($limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now) > 0) {
            $this->note(Invitations::SEND_EVENT, 'Invito durante il blocco dei tentativi sulla password.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::MISMATCH)));
        }

        if (!$this->proven($membership->userId, $this->context->form(Consent::PASSWORD_FIELD) ?? '')) {
            $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);
            $this->context->events()->record(Invitations::SEND_EVENT, EventLog::DENIED, $membership->userId);
            $this->note(Invitations::SEND_EVENT, 'Password non corrispondente nell\'invito.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->noticeFor(Routes::MISMATCH)));
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $membership->userId);

        return $this->send($membership, $email);
    }

    /** L'invio di un invito valido: tetto per destinatario, poi scrittura. */
    private function send(Membership $membership, string $email): Response
    {
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $reach = [RateLimit::IDENTITY => $this->context->identityPrint($email)];

        if ($limit->wait(RateLimit::SIGN_UP, $reach, $now) > 0) {
            $this->note(Invitations::SEND_EVENT, 'Invito verso un indirizzo già oltre il tetto di invii.');

            return $this->back(Routes::INVITED);
        }

        $limit->fail(RateLimit::SIGN_UP, $reach, $now);

        $this->write($membership, $email, Token::newToken(), $now);

        return $this->back(Routes::INVITED);
    }

    /** Scrive invito, messaggio e riga di registro dentro l'operazione con la sua chiave. */
    private function write(Membership $membership, string $email, string $token, int $now): void
    {
        $this->operations()->once(
            $now,
            $this->context->operationKey() ?? '',
            Invitations::SEND_EVENT,
            function () use ($email, $token, $membership, $now): array {
                $invitation = $this->invitations()->send($email, Token::fingerprint($token), $now);

                $this->deliverInvitation($email, $membership, $token);

                $this->context->events()->recordOrFail(
                    Invitations::SEND_EVENT,
                    EventLog::SUCCESS,
                    $membership->userId,
                    $invitation,
                );

                return ['invitation' => $invitation];
            },
        );
    }

    /** Ritira un invito non ancora usato. */
    public function withdraw(): Response
    {
        $membership = $this->membership();
        $chosen = $this->identifierIn($this->context->form(self::INVITATION_FIELD));

        if ($chosen === null) {
            $this->note(Invitations::REVOKE_EVENT, 'Ritiro di un invito con identificativo malformato.');

            return $this->back(Routes::INVALID);
        }

        if (!$this->invitations()->revoke($chosen, $this->context->now())) {
            $this->note(Invitations::REVOKE_EVENT, 'Ritiro di un invito che non era più in attesa.');

            return $this->back(Routes::GONE);
        }

        $this->context->events()->record(
            Invitations::REVOKE_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $chosen,
        );

        return $this->back(Routes::WITHDRAWN);
    }

    /** Dà la proprietà a un membro o gliela toglie, con la conferma che la decisione richiede. */
    public function role(): Response
    {
        $membership = $this->membership();
        $role = $this->roleIn($this->context->form(self::ROLE_FIELD));
        $duration = $this->context->form(Access::UNTIL_FIELD) ?? Access::ALWAYS;

        if ($role === null || !in_array($duration, Access::choices(), true)) {
            $this->note(Memberships::ROLE_EVENT, 'Cambio di ruolo con campi fuori dalle scelte ammesse.');

            return $this->back(Routes::INVALID);
        }

        $operation = $role === Permissions::OWNER ? Approval::APPOINT_OWNER : Approval::DEMOTE_OWNER;
        $found = $this->confirmed($membership, $operation, Memberships::ROLE_EVENT);

        if ($found instanceof Response) {
            return $found;
        }

        $until = Access::until($duration, $this->context->now());

        if (!$this->memberships()->changeRole($found['id'], $role, $found['version'], $until)) {
            $this->note(Memberships::ROLE_EVENT, 'Cambio di ruolo rifiutato: resterebbe uno spazio senza proprietario.');

            return $this->back(Routes::LAST_OWNER);
        }

        $this->context->events()->record(self::ROLE_EVENTS[$role], EventLog::SUCCESS, $membership->userId, $found['id']);
        $this->announceOwnership($membership, $found, $role, $until);

        return $this->back(Routes::ROLE_SAVED);
    }

    /**
     * Racconta la decisione sulla proprietà a chi la condivide e a chi la riguarda.
     *
     * @param array{user: int, name: string} $found il membro di cui è cambiato il ruolo
     */
    private function announceOwnership(Membership $membership, array $found, string $role, ?int $until): void
    {
        $users = new Users($this->context->database());
        $people = array_column($this->memberships()->owners(), null, 'user');
        $people[$found['user']] = ['user' => $found['user'], 'name' => $found['name'], 'email' => $users->emailOf($found['user'])];

        $this->tell(array_values($people), $membership->userId, self::ROLE_LETTERS[$role], [
            'author' => $users->nameOf($membership->userId),
            'person' => $found['name'],
            'until' => $until === null
                ? $this->context->text('email.ownership.always')
                : $this->context->text('email.ownership.until', ['date' => $this->day($until)]),
            'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::MEMBERS,
        ]);
    }

    /**
     * Se un gesto può riguardare un membro. Di chi è lo spazio lo decide solo chi lo possiede, mai per sé e mai per chi ha
     * chiuso il conto; tutto il resto riguarda chiunque.
     *
     * @param array{user: int, closed: ?int} $found
     */
    public static function reaches(string $operation, array $found, Membership $actor): bool
    {
        return !in_array($operation, [Approval::APPOINT_OWNER, Approval::DEMOTE_OWNER], true)
            || ($actor->allows(Permissions::OWNERSHIP_WRITE) && $found['user'] !== $actor->userId && $found['closed'] === null);
    }

    /**
     * Il membro indicato, se il gesto su di lui ha la conferma che serve; altrimenti la risposta che lo rifiuta.
     *
     * @return array{id: int, user: int, role: string, version: int, name: string, until: ?int, requested: ?int, closed: ?int}|Response
     */
    private function confirmed(Membership $membership, string $operation, string $event): array|Response
    {
        $chosen = $this->identifierIn($this->context->form(self::MEMBER_FIELD));

        if ($chosen === null) {
            $this->note($event, 'Gesto su un membro con identificativo malformato.');

            return $this->back(Routes::INVALID);
        }

        $now = $this->context->now();
        $found = $this->memberships()->find($chosen, $now);

        if ($found === null || !self::reaches($operation, $found, $membership)) {
            $this->note($event, 'Gesto su un membro che non c\'è o che non può riguardarlo.');

            return $this->back(Routes::GONE);
        }

        $consent = new Consent($this->context, $membership);
        $verdict = $consent->clear($operation, $chosen, $found['name'], $now);

        if ($verdict['outcome'] !== Consent::CLEARED) {
            $this->context->events()->record($event, EventLog::DENIED, $membership->userId, $chosen);
            $this->note($event, 'Gesto su un membro senza quello che lo autorizza: ' . $verdict['outcome'] . '.');

            return $consent->refusal($verdict, $operation, $chosen);
        }

        return ['id' => $chosen] + $found;
    }

    /** Chiede ai proprietari di poter scrivere; una domanda in attesa non riparte. */
    public function request(): Response
    {
        $membership = $this->membership();
        $now = $this->context->now();
        $store = $this->memberships();

        $asked = $this->context->atomically(function () use ($store, $membership, $now): bool {
            if (!$store->requestAccess($now)) {
                return false;
            }

            $this->context->events()->record(
                Memberships::REQUEST_EVENT,
                EventLog::SUCCESS,
                $membership->userId,
                $store->own(),
            );

            $this->tell($store->owners(), $membership->userId, 'email.access', [
                'requester' => (new Users($this->context->database()))->nameOf($membership->userId),
                'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::MEMBERS,
            ]);

            return true;
        });

        if (!$asked) {
            $this->note(Memberships::REQUEST_EVENT, 'Domanda di scrivere già in attesa, oppure di chi scrive già.');

            return $this->back(Routes::ACCESS_PENDING);
        }

        return $this->back(Routes::ACCESS_REQUESTED);
    }

    /** Toglie un membro: prima l'appartenenza, poi le sessioni. */
    public function remove(): Response
    {
        $membership = $this->membership();
        $found = $this->confirmed($membership, Approval::REMOVE_MEMBER, Memberships::REMOVE_EVENT);

        if ($found instanceof Response) {
            return $found;
        }

        $removed = $this->context->atomically(function () use ($found): bool {
            if (!$this->memberships()->remove($found['id'], $this->context->now())) {
                return false;
            }

            // Il conto resta di chi esce: da uno spazio suo, vuoto, continua a usarlo oppure lo chiude.
            Signup::foundSpace($this->context->database(), $found['user'], $found['name']);

            return true;
        });

        if (!$removed) {
            $this->note(Memberships::REMOVE_EVENT, 'Rimozione rifiutata: resterebbe uno spazio senza proprietario.');

            return $this->back(Routes::LAST_OWNER);
        }

        return $this->removed($membership, $found);
    }

    /**
     * La rimozione riuscita: chiude le sessioni del membro e lo registra.
     *
     * @param array{id: int, user: int} $found
     */
    private function removed(Membership $membership, array $found): Response
    {
        $closed = $this->context->sessions()->revokeAll($found['user']);

        $this->context->logger()->write(
            Logger::INFO,
            Memberships::REMOVE_EVENT,
            'success',
            'Membro tolto dallo spazio, sessioni chiuse: ' . $closed . '.',
            $membership->userId,
        );

        $this->context->events()->record(
            Memberships::REMOVE_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $found['id'],
        );

        return $this->back(Routes::REMOVED);
    }

    /** Comincia a guardare lo spazio come un ospite: lo fa chi lo governa, e mai su chi lo governa con lui. */
    public function observe(): Response
    {
        $membership = $this->ownMembership();
        $chosen = $this->identifierIn($this->context->form(self::MEMBER_FIELD));

        if ($chosen === null) {
            $this->note(Impersonation::BEGIN_EVENT, 'Osservazione con identificativo malformato.');

            return $this->back(Routes::INVALID);
        }

        $found = (new Memberships($this->context->database(), $membership))->find($chosen, $this->context->now());

        if ($found === null) {
            $this->note(Impersonation::BEGIN_EVENT, 'Osservazione di un membro che non c\'era.');

            return $this->back(Routes::GONE);
        }

        if (!$membership->allows(Permissions::MEMBERS_WRITE) || Permissions::allows($found['role'], Permissions::MEMBERS_WRITE)) {
            $this->context->events()->record(
                Impersonation::BEGIN_EVENT,
                EventLog::DENIED,
                $membership->userId,
                $found['user'],
            );
            $this->note(Impersonation::BEGIN_EVENT, 'Osservazione chiesta da un ospite, oppure di chi governa lo spazio.');

            return $this->back(Routes::OBSERVE_REFUSED);
        }

        if (!$this->context->observe(Impersonation::begin($found['user'], $chosen, $this->context->now()))) {
            $this->note(Impersonation::BEGIN_EVENT, 'Osservazione su una sessione che non c\'era più.');

            return $this->back(Routes::GONE);
        }

        return $this->observed($membership, $found);
    }

    /**
     * L'osservazione cominciata: le due voci del registro e il ritorno a casa.
     *
     * @param array{user: int} $found
     */
    private function observed(Membership $membership, array $found): Response
    {
        $this->context->events()->record(
            Impersonation::BEGIN_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $found['user'],
        );

        $this->context->logger()->write(
            Logger::INFO,
            Impersonation::BEGIN_EVENT,
            'success',
            'Osservazione cominciata su un membro dello spazio.',
            $membership->userId,
        );

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::HOME);
    }

    /** Finisce l'osservazione; funziona anche se non ce n'è una in corso. */
    public function restore(): Response
    {
        $membership = $this->ownMembership();
        $observed = $this->context->impersonation();

        if ($observed === null) {
            return $this->back(Routes::RESTORED_SELF);
        }

        if (!$this->context->stopObserving()) {
            $this->note(Impersonation::END_EVENT, 'Ritorno su una sessione che non c\'era più.');

            return $this->back(Routes::GONE);
        }

        $this->context->events()->record(
            Impersonation::END_EVENT,
            EventLog::SUCCESS,
            $membership->userId,
            $observed['user'],
        );

        $this->context->logger()->write(
            Logger::INFO,
            Impersonation::END_EVENT,
            'success',
            'Osservazione finita per scelta di chi guardava.',
            $membership->userId,
        );

        return $this->back(Routes::RESTORED_SELF);
    }

    /** Il messaggio dell'invito, con chi invita e quanto dura. */
    private function deliverInvitation(string $email, Membership $membership, string $token): void
    {
        $people = new Users($this->context->database());
        $link = $this->context->config()->text(ConfigSchema::APP_BASE_URL)
            . Routes::INVITATION . '?' . Routes::TOKEN . '=' . rawurlencode($token);

        $this->context->queueMail(
            $email,
            $this->context->text('email.invitation.subject'),
            $this->context->text('email.invitation.body', [
                'inviter' => $people->nameOf($membership->userId),
                'link' => $link,
                'days' => (string) self::INVITE_DAYS,
                'product' => $this->context->text('app.name'),
            ]),
            MailKind::Person,
        );
    }

    /** La schermata, con o senza avviso; chi non può usare i comandi trova la domanda di scrivere. */
    private function page(?string $notice): string
    {
        $membership = $this->membership();
        $this->context->streamHead();

        $writes = $membership->allows(Permissions::MEMBERS_WRITE);
        $store = $this->memberships();
        $now = $this->context->now();
        $rows = $this->memberRows($store->all($now), $membership);
        $pending = $this->pendingRows($writes, $now);

        return Response::view(__DIR__ . '/../View/members.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('members.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('members.intro'),
            'notice' => $notice ?? '',
            'inviteInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::INVALID),
            'caption' => $this->context->text('members.caption'),
            'columns' => [
                $this->context->text('members.column.name'),
                $this->context->text('members.column.email'),
                $this->context->text('members.column.role'),
                $this->context->text('members.column.actions'),
            ],
            'rows' => $rows,
            'writes' => $writes,
            'emails' => Fields::visible(Fields::MEMBERS, $membership->role, Fields::MEMBER_EMAIL),
            'request' => $writes ? null : $this->requestBlock($store->status($now)),
        ] + $this->memberCommandVariables() + $this->invitationVariables($pending));
    }

    /**
     * Le righe dei membri, ciascuna con i gesti che chi guarda può fare su di lei.
     *
     * @param list<array{id: int, user: int, name: string, email?: string, role: string, since: string, until: ?int, requested: ?int, closed: ?int}> $members
     * @return list<array<string, mixed>>
     */
    private function memberRows(array $members, Membership $membership): array
    {
        $writes = $membership->allows(Permissions::MEMBERS_WRITE);
        $rows = [];

        foreach ($members as $member) {
            $governs = Permissions::allows($member['role'], Permissions::MEMBERS_WRITE);
            $rows[] = [
                'id' => (string) $member['id'],
                'name' => $member['name'],
                'email' => $member['email'] ?? null,
                'role' => $member['until'] === null
                    ? $this->context->text('members.role.' . $member['role'])
                    : $this->context->text('members.role.until', ['date' => $this->day($member['until'])]),
                'requested' => $writes && $member['requested'] !== null
                    ? $this->context->text('members.requested', ['date' => $this->day($member['requested'])])
                    : null,
                'closed' => $member['closed'] === null
                    ? null
                    : $this->context->text('members.closed', ['date' => $this->day(Closure::removalAt($member['closed']))]),
                'self' => $member['user'] === $membership->userId,
                'observable' => $writes && !$governs,
                'decisions' => $this->decisionsOn($member, $membership),
            ];
        }

        return $rows;
    }

    /**
     * Le decisioni sulla proprietà che chi guarda può prendere su un membro, come collegamenti alla schermata della conferma.
     *
     * @param array{id: int, user: int, role: string, closed: ?int} $member
     * @return list<array{label: string, path: string}>
     */
    private function decisionsOn(array $member, Membership $membership): array
    {
        $offered = match ($member['role']) {
            Permissions::OWNER => [Approval::DEMOTE_OWNER],
            Permissions::DEPUTY => [Approval::APPOINT_OWNER, Approval::DEMOTE_OWNER],
            default => [Approval::APPOINT_OWNER],
        };
        $decisions = [];

        foreach ($offered as $operation) {
            if (self::reaches($operation, $member, $membership)) {
                $decisions[] = [
                    'label' => $this->context->text('members.decision.' . $operation),
                    'path' => self::confirmationPath($operation) . $member['id'],
                ];
            }
        }

        return $decisions;
    }

    /** L'indirizzo della schermata che conferma un gesto, a cui manca il membro in fondo. */
    private static function confirmationPath(string $operation): string
    {
        return Routes::APPROVALS . '?' . Routes::OPERATION . '=' . rawurlencode($operation) . '&' . Routes::IDENTIFIER . '=';
    }

    /**
     * Gli inviti aperti, visibili solo a chi può invitare.
     *
     * @return list<array{id: string, email: string, inviter: string, expires: string}>
     */
    private function pendingRows(bool $writes, int $now): array
    {
        $pending = [];

        if ($writes) {
            foreach ($this->invitations()->pending($now) as $invitation) {
                $pending[] = [
                    'id' => (string) $invitation['id'],
                    'email' => $invitation['email'],
                    'inviter' => $invitation['inviter'],
                    'expires' => $this->context->text('when.instant', [
                        'date' => Formatter::date($invitation['expires']) ?? '',
                        'clock' => \Wf\Domain\Activity::clock($invitation['expires']) ?? '',
                    ]),
                ];
            }
        }

        return $pending;
    }

    /**
     * Le variabili dei comandi sulle righe dei membri.
     *
     * @return array<string, mixed>
     */
    private function memberCommandVariables(): array
    {
        return [
            'selfLabel' => $this->context->text('members.self'),
            'observeLabel' => $this->context->text('members.observe.submit'),
            'observePath' => Routes::MEMBERS_OBSERVE,
            'removeLabel' => $this->context->text('members.remove.submit'),
            'removePath' => self::confirmationPath(Approval::REMOVE_MEMBER),
            'keepText' => $this->context->text('members.remove.keep'),
        ];
    }

    /**
     * Le variabili del modulo di invito e degli inviti aperti.
     *
     * @param list<array{id: string, email: string, inviter: string, expires: string}> $pending
     * @return array<string, mixed>
     */
    private function invitationVariables(array $pending): array
    {
        return [
            'inviteTitle' => $this->context->text('members.invite.title'),
            'inviteText' => $this->context->text('members.invite.text'),
            'inviteLabel' => $this->context->text('members.invite.email'),
            'inviteHint' => $this->context->text('members.invite.hint'),
            'inviteSubmit' => $this->context->text('members.invite.submit'),
            'invitePath' => Routes::MEMBERS_INVITE,
            'inviteId' => self::INVITE_FORM,
            'pendingTitle' => $this->context->text('members.pending.title'),
            'pendingEmpty' => $this->context->text('members.pending.empty'),
            'pendingCaption' => $this->context->text('members.pending.caption'),
            'inviterColumn' => $this->context->text('members.column.inviter'),
            'pendingColumn' => $this->context->text('members.column.expires'),
            'pending' => $pending,
            'withdrawLabel' => $this->context->text('members.pending.withdraw'),
            'withdrawPath' => Routes::MEMBERS_WITHDRAW,
            'emailField' => self::EMAIL_FIELD,
            'inviteEmail' => trim((string) ($this->context->form(self::EMAIL_FIELD) ?? '')),
            'passwordLabel' => $this->context->text('members.password.label'),
            'passwordField' => Consent::PASSWORD_FIELD,
            'passwordMax' => Password::MAX_LENGTH,
            'memberField' => self::MEMBER_FIELD,
            'invitationField' => self::INVITATION_FIELD,
            'operationField' => Idempotency::FIELD,
            'operation' => $this->formKey(),
            'backLabel' => $this->context->text('members.back'),
            'backPath' => Routes::SETTINGS,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
        ];
    }

    /**
     * Al posto dei comandi: la domanda di scrivere o la notizia che aspetta risposta.
     *
     * @param array{role: string, until: ?int, requested: ?int}|null $status
     * @return array{text: string, form: ?string}
     */
    private function requestBlock(?array $status): array
    {
        $requested = $status['requested'] ?? null;

        if ($requested !== null) {
            return [
                'text' => $this->context->text('members.request.pending', ['date' => $this->day($requested)]),
                'form' => null,
            ];
        }

        return [
            'text' => $this->context->text('members.request.text'),
            'form' => Component::render(Component::FORM, [
                'id' => self::REQUEST_FORM,
                'action' => Routes::MEMBERS_REQUEST,
                'token' => $this->context->csrfToken(),
                'tokenField' => Csrf::FIELD,
                'operation' => $this->formKey(),
                'operationField' => Idempotency::FIELD,
                'hidden' => [],
                'summary' => null,
                'fields' => '',
                'submit' => $this->context->text('members.request.submit'),
                'submitting' => $this->context->text('members.request.submitting'),
                'secondary' => null,
                'danger' => false,
                'guard' => false,
                'live' => null,
            ]),
        ];
    }

    /** Il giorno di un istante; un istante illeggibile lascia il posto vuoto. */
    private function day(int $moment): string
    {
        return Formatter::date(CalendarDate::today($moment)) ?? '';
    }

    /** Il ruolo presentato, oppure null se non è dichiarato. */
    private function roleIn(mixed $presented): ?string
    {
        if (!is_string($presented)) {
            return null;
        }

        return in_array($presented, Permissions::ASSIGNABLE, true) ? $presented : null;
    }

    /** L'identificativo presentato, oppure null se non ne ha la forma. */
    private function identifierIn(mixed $presented): ?int
    {
        if (!is_string($presented) || preg_match(Memberships::IDENTIFIER_SHAPE, $presented) !== 1) {
            return null;
        }

        return (int) $presented;
    }

    /** L'avviso di questo esito, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::INVITED => [Component::TONE_SUCCESS, 'notice.done', 'members.invited'],
            Routes::WITHDRAWN => [Component::TONE_SUCCESS, 'notice.done', 'members.withdrawn'],
            Routes::ROLE_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'members.role_saved'],
            Routes::REMOVED => [Component::TONE_SUCCESS, 'notice.done', 'members.removed'],
            Routes::LAST_OWNER => [Component::TONE_DANGER, 'notice.failed', 'members.last_owner'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'members.gone'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'members.invalid'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'members.full'],
            Routes::INVITES_SPENT => [Component::TONE_DANGER, 'notice.failed', 'members.daily'],
            Routes::OBSERVE_REFUSED => [Component::TONE_DANGER, 'notice.failed', 'members.observe_refused'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'members.password_mismatch'],
            Routes::RESTORED_SELF => [Component::TONE_SUCCESS, 'notice.done', 'members.restored'],
            Routes::ACCESS_REQUESTED => [Component::TONE_SUCCESS, 'notice.done', 'members.request.sent'],
            Routes::ACCESS_PENDING => [Component::TONE_INFO, 'notice.info', 'members.request.already'],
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

    /** Il ritorno all'elenco con l'esito. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::MEMBERS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** L'identificativo del prossimo invio: dopo un rifiuto resta lo stesso. */
    private function formKey(): string
    {
        return $this->context->operationKey() ?? Idempotency::newKey();
    }

    /** Il ricordo delle operazioni già eseguite. */
    private function operations(): Operations
    {
        return new Operations(
            $this->context->database(),
            $this->membership()->userId,
            $this->membership()->role,
        );
    }

    /** Il deposito dei membri dello spazio. */
    private function memberships(): Memberships
    {
        return new Memberships($this->context->database(), $this->membership());
    }

    /** Il deposito degli inviti dello spazio. */
    private function invitations(): Invitations
    {
        return new Invitations($this->context->database(), $this->membership());
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Schermata dei membri raggiunta senza appartenenza.');
        }

        return $membership;
    }

    /** Il proprio posto nello spazio, senza l'osservazione di mezzo. */
    private function ownMembership(): Membership
    {
        $membership = $this->context->ownMembership();

        if ($membership === null) {
            throw new ForbiddenError('Gesto sui membri raggiunto senza appartenenza.');
        }

        return $membership;
    }
}
