<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\Invitations;
use Wf\Core\LegalText;
use Wf\Data\Signup;
use Wf\Data\Tokens;
use Wf\Domain\SafeText;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\FormGate;
use Wf\Security\FormTicket;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\Token;

/**
 * L'ingresso in uno spazio aperto da qualcun altro.
 *
 * Un indirizzo che ha già un conto si rifiuta alla fine e non subito, per non far scoprire chi è iscritto.
 * Il collegamento vale una volta; accettato, ritirato e scaduto si rispondono allo stesso modo.
 */
final class Invitation
{
    use PasswordCost;
    use PrivacyConsent;

    /** Il campo del nome. */
    public const NAME_FIELD = 'name';

    /** Il campo della password. */
    public const PASSWORD_FIELD = 'password';

    /** Il campo della presa visione dell'informativa. */
    public const CONSENT_FIELD = 'consent';

    /** Il valore della casella spuntata. */
    public const CONSENT_VALUE = 'si';

    /** La lunghezza massima del nome, come nella registrazione. */
    public const NAME_MAX = Registration::NAME_MAX;

    /** Lo scopo del consenso è quello della registrazione; il canale distingue chi è invitato. */
    private const CONSENT_PURPOSE = Registration::CONSENT_PURPOSE;
    private const CONSENT_CHANNEL = 'invitation_form';

    /** Il nome dell'ingresso nel registro su file. */
    private const EVENT = Invitations::ACCEPT_EVENT;

    /** L'identificativo del modulo. */
    private const FORM = 'invitation';

    /** Riceve il contesto della richiesta: da lì vengono sessione, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La pagina che il collegamento apre. */
    public function form(): Response
    {
        $invitation = $this->opened();

        if ($invitation === null) {
            return $this->expired();
        }

        $outcome = $this->context->query(Routes::OUTCOME);

        return Response::html(Response::STATUS_OK, $this->page(
            $invitation,
            $this->noticeFor(is_string($outcome) ? $outcome : null),
        ));
    }

    /** L'invio con cui il conto nasce; il collegamento si ricontrolla qui. */
    public function accept(): Response
    {
        $invitation = $this->opened();

        if ($invitation === null) {
            return $this->expired();
        }

        $screened = $this->screen($invitation);

        if ($screened !== null) {
            return $screened;
        }

        $name = trim((string) ($this->context->form(self::NAME_FIELD) ?? ''));
        $password = (string) ($this->context->form(self::PASSWORD_FIELD) ?? '');
        $agreed = $this->context->form(self::CONSENT_FIELD) === self::CONSENT_VALUE;

        if (
            !$agreed
            || !SafeText::isPersonName($name, self::NAME_MAX)
            || Password::problems($password, null, [Authentication::localPart($invitation['email']), $name, 'klyra']) !== []
        ) {
            $this->note('Campi non validi nell\'accettazione di un invito.');

            return $this->refuse($invitation, Routes::INVALID);
        }

        $database = $this->context->database();
        $signup = new Signup($database, new Tokens($database), $this->context->events());

        if ($signup->lookup($invitation['email'], $this->context->now()) !== null) {
            $this->note('Invito accettato da un indirizzo che ha già un conto.');

            return $this->refuse($invitation, Routes::MEMBER_TAKEN);
        }

        return $this->join($signup, $invitation, $name, $password);
    }

    /**
     * L'accettazione di un invito valido da un indirizzo senza conto.
     *
     * @param array{id: int, workspace: int, email: string, space: string} $invitation
     */
    private function join(Signup $signup, array $invitation, string $name, string $password): Response
    {
        $hash = Password::hash($password, $this->cost(), $this->context->pepper());

        try {
            $userId = $this->enrolled($signup, $invitation, $name, $hash);
        } catch (\PDOException $failure) {
            if (($failure->errorInfo[1] ?? null) !== 1062 || $signup->lookup($invitation['email'], $this->context->now()) === null) {
                throw $failure;
            }

            $this->note('Invito accettato da un indirizzo che ha già un conto.');

            return $this->refuse($invitation, Routes::MEMBER_TAKEN);
        }

        if ($userId === null) {
            return $this->expired();
        }

        return $this->joined($userId, $invitation);
    }

    /**
     * Consuma l'invito e crea il conto nella stessa transazione; null se l'invito era già consumato.
     *
     * @param array{id: int, workspace: int, email: string, space: string} $invitation
     */
    private function enrolled(Signup $signup, array $invitation, string $name, string $hash): ?int
    {
        $database = $this->context->database();
        $now = $this->context->now();

        return $this->context->atomically(function () use ($database, $signup, $invitation, $name, $hash, $now): ?int {
            if (!Invitations::consume($database, $invitation['id'], $now)) {
                return null;
            }

            return $signup->accept(
                ['email' => $invitation['email'], 'name' => $name, 'hash' => $hash],
                $this->consent(),
                $invitation['workspace'],
                $now,
            );
        });
    }

    /**
     * Il conto è nato: registro, azione dello spazio e ritorno all'accesso.
     *
     * @param array{id: int, workspace: int, email: string, space: string} $invitation
     */
    private function joined(int $userId, array $invitation): Response
    {
        $this->context->logger()->write(
            Logger::INFO,
            self::EVENT,
            'success',
            'Invito accettato, conto aperto dentro uno spazio esistente.',
            $userId,
        );

        $this->context->events()->record(self::EVENT, EventLog::SUCCESS, $userId, $invitation['id']);

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::JOINED,
        );
    }

    /**
     * Le due trappole del modulo pubblico: una risposta se fermano l'invio, null se no.
     *
     * @param array{id: int, workspace: int, email: string, space: string, inviter: string} $invitation
     */
    private function screen(array $invitation): ?Response
    {
        $verdict = FormGate::verdict(
            $this->context->submission(),
            $this->context->now(),
            $this->context->key(),
        );

        if ($verdict === FormGate::DECOY_FILLED) {
            $this->note('Campo esca compilato nell\'accettazione di un invito.');

            return $this->refuse($invitation, Routes::INVALID);
        }

        if (FormGate::refuses($verdict)) {
            $this->note('Accettazione di un invito senza un marcatore temporale utilizzabile.');

            return $this->refuse($invitation, Routes::STALE);
        }

        if (FormGate::suspects($verdict)) {
            $this->context->logger()->write(
                Logger::WARNING,
                self::EVENT,
                FormGate::SUSPECT_OUTCOME,
                'Accettazione partita prima che il modulo si potesse leggere.',
            );
        }

        return null;
    }

    /**
     * L'invito che il collegamento apre, oppure null.
     *
     * @return array{id: int, workspace: int, email: string, space: string, inviter: string}|null
     */
    private function opened(): ?array
    {
        $presented = Token::presented($this->context->form(Routes::TOKEN)
            ?? $this->context->query(Routes::TOKEN));

        if ($presented === null) {
            return null;
        }

        return Invitations::open(
            $this->context->database(),
            Token::fingerprint($presented),
            $this->context->now(),
        );
    }

    /** La pagina per un collegamento che non vale più, senza dire perché. */
    private function expired(): Response
    {
        $this->note('Collegamento di invito che non apre nessuno spazio.');

        return Response::html(Response::STATUS_GONE, MessagePage::render(
            $this->context,
            'invitation.expired',
            Routes::SIGN_IN,
            'invitation.expired.link',
        ));
    }

    /**
     * La pagina rifiutata, con l'avviso e quello che era stato scritto.
     *
     * @param array{id: int, workspace: int, email: string, space: string, inviter: string} $invitation
     */
    private function refuse(array $invitation, string $outcome): Response
    {
        return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($invitation, $this->noticeFor($outcome)));
    }

    /**
     * La schermata, con o senza avviso.
     *
     * @param array{id: int, workspace: int, email: string, space: string, inviter: string} $invitation
     */
    private function page(array $invitation, ?string $notice): string
    {
        return Response::view(__DIR__ . '/../View/invitation.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('invitation.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'intro' => $this->context->text('invitation.intro', [
                'inviter' => $invitation['inviter'],
                'space' => $invitation['space'],
                'role' => $this->context->text('members.role.' . Permissions::GUEST),
            ]),
            'address' => $this->context->text('invitation.address', ['email' => $invitation['email']]),
            'username' => $invitation['email'],
            'notice' => $notice,
            'formId' => self::FORM,
            'action' => Routes::INVITATION,
            'decoyId' => self::FORM . '-website',
            'decoyLabel' => $this->context->text('invitation.decoy.label'),
            'nameLabel' => $this->context->text('invitation.name.label'),
            'nameHint' => $this->context->text('invitation.name.hint'),
        ] + $this->formVariables($notice));
    }

    /**
     * Le variabili del modulo di accettazione.
     *
     * @return array<string, mixed>
     */
    private function formVariables(?string $notice): array
    {
        $token = Token::presented($this->context->form(Routes::TOKEN)
            ?? $this->context->query(Routes::TOKEN)) ?? '';

        return [
            'password' => $this->context->passwordChoice(
                [
                    'id' => self::FORM . '-password',
                    'name' => self::PASSWORD_FIELD,
                    'labelKey' => 'invitation.password.label',
                    'hintKey' => 'invitation.password.hint',
                ],
                false,
                $notice === null ? null : self::FORM . '-notice',
            ),
            'consentLabel' => $this->context->text('invitation.consent.label'),
            'submit' => $this->context->text('invitation.submit'),
            'nameField' => self::NAME_FIELD,
            'nameMax' => (string) self::NAME_MAX,
            'consentField' => self::CONSENT_FIELD,
            'consentValue' => self::CONSENT_VALUE,
            'nameValue' => trim((string) ($this->context->form(self::NAME_FIELD) ?? '')),
            'agreed' => $this->context->form(self::CONSENT_FIELD) === self::CONSENT_VALUE,
            'linkField' => Routes::TOKEN,
            'link' => $token,
            'decoyField' => FormGate::DECOY_FIELD,
            'stampField' => FormGate::STAMP_FIELD,
            'stamp' => FormGate::stamp($this->context->now(), $this->context->key()),
            'tokenField' => Csrf::FIELD,
            'csrf' => Csrf::tokenFor(
                FormTicket::fingerprint($this->context->formTicket()),
                $this->context->key(),
            ),
            'noticePath' => Routes::NOTICE,
            'noticeLabel' => $this->context->text('invitation.notice'),
        ];
    }

    /** L'avviso di questo esito, se c'è. */
    private function noticeFor(?string $outcome): ?string
    {
        return match ($outcome) {
            Routes::INVALID => $this->invalidText(),
            Routes::STALE => $this->context->text('invitation.stale'),
            Routes::MEMBER_TAKEN => $this->context->text('invitation.taken'),
            default => null,
        };
    }

    /** Il rifiuto dei campi, detto per il primo che non va. */
    private function invalidText(): string
    {
        $limits = [
            'name' => (string) self::NAME_MAX,
            'number' => (string) Password::MIN_LENGTH,
            'max' => (string) Password::MAX_LENGTH,
        ];
        $name = $this->context->form(self::NAME_FIELD);
        $password = $this->context->form(self::PASSWORD_FIELD);

        if ($name === null && $password === null) {
            return $this->context->text('invitation.invalid', $limits);
        }

        $name = trim($name ?? '');

        if (!SafeText::isPersonName($name, self::NAME_MAX)) {
            return $this->context->text('invitation.invalid.name', $limits);
        }

        $problems = Password::problems($password ?? '');

        if (in_array(Password::TOO_COMMON, $problems, true)) {
            return $this->context->text('password.too_common');
        }

        if ($problems !== []) {
            return $this->context->text('invitation.invalid.password', $limits);
        }

        if ($this->context->form(self::CONSENT_FIELD) !== self::CONSENT_VALUE) {
            return $this->context->text('invitation.invalid.consent', $limits);
        }

        return $this->context->text('invitation.invalid', $limits);
    }

    /** Scrive il rifiuto nel registro su file. */
    private function note(string $detail): void
    {
        $this->context->logger()->write(Logger::WARNING, self::EVENT, 'denied', $detail);
    }
}
