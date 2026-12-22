<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Data\Approvals;
use Wf\Data\Memberships;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Users;
use Wf\Domain\Approval;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\RateLimit;

/**
 * Che cosa serve a un'operazione che non si disfa per partire, e la spesa del permesso.
 *
 * Con un secondo proprietario si aspetta il suo consenso, da soli si riscrive il nome; la password serve sempre.
 * Ordine dei controlli: blocco per tentativi, nome, password.
 */
final class Consent
{
    use CredentialCheck;

    /** Campi della password e del nome riscritto. */
    public const PASSWORD_FIELD = 'current_password';
    public const CONFIRM_FIELD = 'confirm';

    /** Lunghezza massima del nome riscritto, la stessa dei nomi di persone e spazi. */
    public const CONFIRM_MAX = Registration::NAME_MAX;

    /** Prefisso dei testi che dicono quanto aspettare. */
    private const BLOCKED_TEXT = 'approvals.blocked';

    /** Esiti della richiesta di partire. */
    public const CLEARED = ConsentOutcome::Cleared->value;
    public const CONSENT_MISSING = ConsentOutcome::ConsentMissing->value;
    public const MISMATCH = ConsentOutcome::Mismatch->value;
    public const INVALID = ConsentOutcome::Invalid->value;
    public const BLOCKED = ConsentOutcome::Blocked->value;

    /** Riceve il contesto della richiesta e l'appartenenza di chi agisce. */
    public function __construct(
        private readonly Context $context,
        private readonly Membership $membership,
    ) {
    }

    /**
     * A che punto è l'operazione. Solo lettura: non apre e non spende niente.
     *
     * @return array{path: string, request: ?array{id: int, operation: string, target: int, requester: int, granter: ?int, expires: int}}
     */
    public function situation(string $operation, int $target, int $now): array
    {
        $path = $this->path();

        return [
            'path' => $path,
            'request' => $path === Approval::SECOND_CONSENT
                ? $this->approvals()->live($operation, $target, $now)
                : null,
        ];
    }

    /**
     * La strada di chi agisce: un proprietario aspetta l'altro, se c'è; chi ha la proprietà per un tempo aspetta sempre
     * un proprietario; un ospite agisce solo su quello che è suo, e risponde per sé.
     */
    public function path(): string
    {
        return match (true) {
            $this->membership->allows(Permissions::OWNERSHIP_WRITE) => Approval::pathFor(count($this->memberships()->owners())),
            $this->membership->allows(Permissions::APPROVALS_WRITE) => Approval::SECOND_CONSENT,
            default => Approval::REINFORCED,
        };
    }

    /**
     * Se l'operazione può partire, spendendo ciò che la autorizza. Una chiamata per invio.
     *
     * @param string $expected
     * @return array{outcome: string, wait: int}
     */
    public function clear(string $operation, int $target, string $expected, int $now): array
    {
        $second = $this->path() === Approval::SECOND_CONSENT;
        $identity = $this->membership->userId;
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            return ['outcome' => self::BLOCKED, 'wait' => $wait];
        }

        if (!$second && !Approval::matches($expected, (string) ($this->context->form(self::CONFIRM_FIELD) ?? ''))) {
            return ['outcome' => self::MISMATCH, 'wait' => 0];
        }

        if (!$this->proven($identity, (string) ($this->context->form(self::PASSWORD_FIELD) ?? ''))) {
            $refused = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($refused)
                ? ['outcome' => self::BLOCKED, 'wait' => $refused]
                : ['outcome' => self::INVALID, 'wait' => 0];
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        if ($second) {
            return [
                'outcome' => $this->spend($operation, $target, $now) ? self::CLEARED : self::CONSENT_MISSING,
                'wait' => 0,
            ];
        }

        return ['outcome' => self::CLEARED, 'wait' => 0];
    }

    /** Spende il consenso concesso all'operazione e dice se c'era. La chiusura del conto la usa da sola. */
    public function spend(string $operation, int $target, int $now): bool
    {
        return $this->approvals()->spend($operation, $target, $now);
    }

    /**
     * La risposta a un permesso negato. Il blocco per tentativi porta la sua attesa, arrotondata per eccesso.
     *
     * @param array{outcome: string, wait: int} $verdict
     */
    public function refusal(array $verdict, string $operation, ?int $target): Response
    {
        if ($verdict['outcome'] === self::BLOCKED) {
            return Response::html(
                Response::STATUS_TOO_MANY_REQUESTS,
                MessagePage::render(
                    $this->context,
                    self::BLOCKED_TEXT,
                    Routes::APPROVALS,
                    self::BLOCKED_TEXT . '.link',
                    $this->context->text(
                        self::BLOCKED_TEXT . '.' . RateLimit::shapeOf($verdict['wait']),
                        ['number' => (string) RateLimit::minutesOf($verdict['wait'])],
                    ),
                ),
                ['Retry-After' => (string) $verdict['wait']],
            );
        }

        $outcome = match ($verdict['outcome']) {
            self::CONSENT_MISSING => Routes::CONSENT_NEEDED,
            self::MISMATCH => Routes::MISMATCH,
            self::INVALID => Routes::REFUSED,
            default => Routes::INVALID,
        };

        $query = Routes::OUTCOME . '=' . $outcome . '&' . Routes::OPERATION . '=' . rawurlencode($operation);

        if ($target !== null) {
            $query .= '&' . Routes::IDENTIFIER . '=' . $target;
        }

        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::APPROVALS . '?' . $query);
    }

    /** Il deposito delle richieste di consenso, legato allo spazio di chi agisce. */
    private function approvals(): Approvals
    {
        return new Approvals($this->context->database(), $this->membership);
    }

    /** Il deposito dei membri, legato allo spazio di chi agisce. */
    private function memberships(): Memberships
    {
        return new Memberships($this->context->database(), $this->membership);
    }
}
