<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Core\ConfigSchema;
use Wf\Data\EmailChange;
use Wf\Data\EventLog;
use Wf\Data\Memberships;
use Wf\Data\Settings as SettingsStore;
use Wf\Data\Tokens;
use Wf\Data\ReclaimPoints;
use Wf\Data\Users;
use Wf\Data\Version;
use Wf\Domain\Approval;
use Wf\Domain\Money;
use Wf\Domain\SafeText;
use Wf\Security\Authentication;
use Wf\Security\Csrf;
use Wf\Security\Destination;
use Wf\Security\MailDomain;
use Wf\Security\Membership;
use Wf\Security\Password;
use Wf\Security\RateLimit;
use Wf\Security\Token;
use Wf\View\Board;
use Wf\View\Component;
use Wf\View\Preferences;

/**
 * Le impostazioni: i numeri che la persona dichiara di sé e l'aspetto del prodotto.
 * Il tema va nel profilo; contrasto, effetti, densità e importi nascosti restano nel cookie del dispositivo.
 */
final class Settings
{
    use CredentialCheck;
    use LinkPage;
    use SecurityNotice;

    /** Il prefisso dei testi della pagina che conferma un indirizzo. */
    private const CONFIRM_TEXT = 'address.confirm';

    /** I campi del modulo dei numeri. */
    public const INCOME_FIELD = 'income';
    public const PAYMENTS_FIELD = 'payments';
    public const MONTHS_FIELD = 'months';
    public const RETURN_FIELD = 'expected_return';
    public const CURRENCY_FIELD = 'currency';

    /** I cinque campi dei numeri, in ordine di lettura. */
    public const PLAN_FIELDS = [
        self::INCOME_FIELD,
        self::PAYMENTS_FIELD,
        self::MONTHS_FIELD,
        self::RETURN_FIELD,
        self::CURRENCY_FIELD,
    ];

    /** L'identificativo del modulo, base di quelli dei campi. */
    public const PLAN_FORM = 'settings-plan';

    /** I campi del modulo dell'indirizzo. */
    public const ADDRESS_FIELD = 'email';
    public const PASSWORD_FIELD = 'current_password';

    /** Gli eventi dei salvataggi nel registro delle azioni. */
    private const EVENT = 'settings.save';
    private const APPEARANCE_EVENT = 'settings.appearance';

    /** L'evento del riordino dei riquadri. */
    private const BOARD_EVENT = 'settings.board';

    /** Il campo del nome del profilo. */
    public const NAME_FIELD = 'name';

    /** La lunghezza massima del nome, come alla registrazione. */
    public const NAME_MAX = 100;

    private const NAME_EVENT = 'settings.name';

    /** I tre campi del riordino: ne arriva uno per volta. */
    public const BOARD_UP_FIELD = 'up';
    public const BOARD_DOWN_FIELD = 'down';
    public const BOARD_RESET_FIELD = 'reset';

    /** Gli eventi del comando che nasconde o mostra gli importi: cambia un cookie, ma va registrato lo stesso. */
    private const CONCEAL_EVENT = 'amounts.conceal';
    private const REVEAL_EVENT = 'amounts.reveal';

    /** La stringa di ricerca della pagina di partenza, per tornarci con gli stessi filtri. */
    public const BACK_QUERY_FIELD = Routes::BACK_QUERY;
    private const ADDRESS_EVENT = 'email.change';


    /** Il prefisso delle chiavi che dicono l'attesa. */
    private const WAIT_TEXT = 'settings.blocked.';

    /** L'identificativo dell'avviso di esito. */
    private const NOTICE_ID = 'settings-notice';

    /** Le cifre massime nei campi brevi: un limite del modulo, non del database. */
    public const SHORT_DIGITS = 2;

    /** Le cifre per scrivere una percentuale con i decimali. */
    public const RATE_LENGTH = 6;

    /** I secondi di un'ora. */
    private const HOUR_SECONDS = 3600;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** La schermata, con l'avviso lasciato dall'invio precedente. */
    public function index(): Response
    {
        return Response::html(Response::STATUS_OK, $this->page(
            $this->stored(),
            [],
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }

    /** L'invio dei numeri. Un rifiuto ripropone quello che era stato scritto, per non far riscrivere tutto. */
    public function save(): Response
    {
        $submitted = $this->submitted();
        $errors = $this->problemsIn($submitted);

        if ($errors !== []) {
            $this->context->events()->record(self::EVENT, EventLog::FAILURE, $this->context->identity());
            $this->context->logger()->write(
                Logger::WARNING,
                self::EVENT,
                'denied',
                'Campi non validi nelle impostazioni.',
                $this->context->identity(),
            );

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($submitted, $errors, $this->refusal()));
        }

        try {
            $this->store()->savePlan(
                (int) Money::parse($submitted[self::INCOME_FIELD]),
                (int) $submitted[self::PAYMENTS_FIELD],
                (int) $submitted[self::MONTHS_FIELD],
                $this->basisPointsIn($submitted[self::RETURN_FIELD]) ?? 0,
                (string) Money::currency($submitted[self::CURRENCY_FIELD]),
                $this->revision(),
            );
        } catch (ConflictError) {
            $this->context->events()->record(self::EVENT, EventLog::FAILURE, $this->context->identity());
            $this->deny(self::EVENT, 'Impostazioni riscritte su una revisione vecchia.');

            return Response::html(Response::STATUS_CONFLICT, $this->page($submitted, [], $this->conflict()));
        }

        $identity = $this->context->identity();

        $this->context->events()->record(self::EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::EVENT,
            'success',
            'Impostazioni salvate.',
            $identity,
        );

        return $this->back(Routes::SAVED);
    }

    /** L'invio delle preferenze visive: il tema va nel profilo, il cookie le porta tutte. */
    public function appearance(): Response
    {
        $chosen = Preferences::chosen($this->context->submission());

        (new Users($this->context->database()))
            ->chooseAppearance($this->identity(), $chosen[Preferences::THEME]);

        Response::cookie(
            Preferences::COOKIE,
            Preferences::value($chosen),
            Preferences::options($this->context->now() + Preferences::LIFETIME_SECONDS),
        );

        $identity = $this->context->identity();

        $this->context->events()->record(self::APPEARANCE_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::APPEARANCE_EVENT,
            'success',
            'Preferenze visive salvate.',
            $identity,
        );

        return $this->back(Routes::VIEW_SAVED);
    }

    /** Il nome del profilo, riscritto con gli stessi controlli della registrazione. Non chiede la password. */
    public function name(): Response
    {
        $identity = $this->identity();
        $wanted = trim($this->context->form(self::NAME_FIELD) ?? '');

        if (!SafeText::isPersonName($wanted, self::NAME_MAX)) {
            $this->context->events()->record(self::NAME_EVENT, EventLog::DENIED, $identity);

            return $this->back(Routes::NAME_REFUSED);
        }

        (new Users($this->context->database()))->chooseName($identity, $wanted);

        $this->context->events()->record(self::NAME_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::NAME_EVENT,
            'success',
            'Nome del profilo aggiornato.',
            $identity,
        );

        return $this->back(Routes::NAME_SAVED);
    }

    /** Nasconde o mostra gli importi e torna alla pagina di partenza con i suoi filtri. */
    public function privacy(): Response
    {
        $current = $this->context->preferences();
        $concealed = $current[Preferences::PRIVACY] === Preferences::PRIVACY_ON;
        $chosen = Preferences::with(
            $current,
            Preferences::PRIVACY,
            $concealed ? Preferences::PRIVACY_OFF : Preferences::PRIVACY_ON,
        );

        Response::cookie(
            Preferences::COOKIE,
            Preferences::value($chosen),
            Preferences::options($this->context->now() + Preferences::LIFETIME_SECONDS),
        );

        $event = $concealed ? self::REVEAL_EVENT : self::CONCEAL_EVENT;
        $identity = $this->context->identity();

        $this->context->events()->record($event, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            $event,
            'success',
            $concealed ? 'Importi mostrati di nuovo.' : 'Importi nascosti.',
            $identity,
        );

        return Response::redirect(Response::STATUS_SEE_OTHER, $this->origin());
    }

    /** La pagina di partenza con la sua stringa di ricerca, se valide; altrimenti la pagina iniziale. */
    private function origin(): string
    {
        $path = Destination::internal($this->context->form(Routes::DESTINATION), $this->context->routes());

        if ($path === null) {
            return Destination::FALLBACK;
        }

        $query = $this->context->form(self::BACK_QUERY_FIELD) ?? '';

        return $query === '' ? $path : $path . '?' . $query;
    }

    /** Sposta un riquadro del quadro o ripristina l'ordine. Dal client arriva solo il gesto, non la fila. */
    public function board(): Response
    {
        $identity = $this->identity();
        $users = new Users($this->context->database());
        $submission = $this->context->submission();

        $up = $submission[self::BOARD_UP_FIELD] ?? '';
        $down = $submission[self::BOARD_DOWN_FIELD] ?? '';
        $reset = ($submission[self::BOARD_RESET_FIELD] ?? '') !== '';

        if ($reset) {
            $order = Board::DECLARED;
        } elseif ($up !== '') {
            $order = Board::moved($users->boardOrderOf($identity), $up, true);
        } elseif ($down !== '') {
            $order = Board::moved($users->boardOrderOf($identity), $down, false);
        } else {
            $order = $users->boardOrderOf($identity);
        }

        $users->chooseBoardOrder($identity, $order);

        $subject = $this->context->identity();

        $this->context->events()->record(self::BOARD_EVENT, EventLog::SUCCESS, $subject);
        $this->context->logger()->write(
            Logger::INFO,
            self::BOARD_EVENT,
            'success',
            'Ordine dei riquadri del quadro salvato.',
            $subject,
        );

        return $this->back(Routes::BOARD_SAVED);
    }

    /**
     * La richiesta di cambio indirizzo: il nuovo aspetta la conferma della sua casella.
     * Non si controlla qui se è già usato, per non rivelare chi ha un conto: lo fa il vincolo di unicità.
     */
    public function address(): Response
    {
        $identity = $this->identity();
        $now = $this->context->now();
        $limit = $this->context->rateLimit();
        $subjects = $this->subjects($identity);
        $wait = $limit->wait(RateLimit::PASSWORD_CHANGE, $subjects, $now);

        if ($wait > 0) {
            $this->deny(self::ADDRESS_EVENT, 'Cambio di indirizzo durante il blocco.');

            return $this->blocked($wait);
        }

        $wanted = Authentication::email($this->context->form(self::ADDRESS_FIELD) ?? '');
        $users = new Users($this->context->database());

        if ($wanted === null || $wanted === $users->emailOf($identity)) {
            $this->deny(self::ADDRESS_EVENT, 'Indirizzo nuovo assente, illeggibile o uguale a quello in uso.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->stored(), [], $this->noticeFor(Routes::INVALID)));
        }

        if (MailDomain::unreachable($wanted, $this->context->mailDomains())) {
            $this->deny(self::ADDRESS_EVENT, 'Indirizzo nuovo con un dominio che non riceve posta.');

            return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->stored(), [], $this->noticeFor(Routes::UNREACHABLE)));
        }

        $refused = $this->passwordRefusal($identity, $limit, $subjects, $now);

        if ($refused !== null) {
            return $refused;
        }

        return $this->requested($identity, $users, $wanted, $limit, $now);
    }

    /**
     * Controlla la password del cambio indirizzo: restituisce il rifiuto, oppure null.
     *
     * @param array<string, string> $subjects
     */
    private function passwordRefusal(int $identity, RateLimit $limit, array $subjects, int $now): ?Response
    {
        if (!$this->proven($identity, $this->context->form(self::PASSWORD_FIELD) ?? '')) {
            $this->context->events()->record(self::ADDRESS_EVENT, EventLog::DENIED, $identity);
            $this->deny(self::ADDRESS_EVENT, 'Password non corrispondente nel cambio di indirizzo.');

            $refused = $limit->fail(RateLimit::PASSWORD_CHANGE, $subjects, $now);

            return RateLimit::isBlock($refused)
                ? $this->blocked($refused)
                : Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page($this->stored(), [], $this->noticeFor(Routes::MISMATCH)));
        }

        $limit->clear(RateLimit::PASSWORD_CHANGE, $subjects, $identity);

        return null;
    }

    /** Registra la richiesta di cambio verso un indirizzo valido, con il tetto di invii per destinatario. */
    private function requested(int $identity, Users $users, string $wanted, RateLimit $limit, int $now): Response
    {
        $reach = [RateLimit::IDENTITY => $this->context->identityPrint($wanted)];

        if ($limit->wait(RateLimit::SIGN_UP, $reach, $now) > 0) {
            $this->deny(self::ADDRESS_EVENT, 'Cambio di indirizzo verso una casella già oltre il tetto di invii.');

            return $this->back(Routes::SENT);
        }

        $limit->fail(RateLimit::SIGN_UP, $reach, $now);

        $this->requestChange($identity, $users, $wanted, $now);

        $this->context->events()->record(self::ADDRESS_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::ADDRESS_EVENT,
            'success',
            'Cambio di indirizzo richiesto.',
            $identity,
        );

        return $this->back(Routes::SENT);
    }

    /** La richiesta, la conferma alla casella nuova e l'avviso a quella di adesso, nella stessa transazione. */
    private function requestChange(int $identity, Users $users, string $wanted, int $now): void
    {
        $token = Token::newToken();

        $this->changeAndNotify($identity, 'email.address_notice', function () use ($identity, $users, $wanted, $token, $now): bool {
            $this->changes($identity)->request($wanted, Token::fingerprint($token), $now);

            $this->context->queueMail(
                $wanted,
                $this->context->text('email.address_confirm.subject'),
                $this->context->text('email.address_confirm.body', [
                    'name' => $users->nameOf($identity),
                    'product' => $this->context->text('app.name'),
                    'number' => (string) intdiv(EmailChange::WINDOW_SECONDS, self::HOUR_SECONDS),
                    'link' => $this->context->config()->text(ConfigSchema::APP_BASE_URL) . Routes::ADDRESS_CONFIRM . '/' . $token,
                ]),
                MailKind::Address,
            );

            return true;
        }, ['address' => $wanted]);
    }

    /** La pagina del collegamento che conferma l'indirizzo nuovo. */
    public function offerAddress(): Response
    {
        $token = Token::presented($this->context->segment());
        $holder = $token === null
            ? null
            : (new Tokens($this->context->database()))->holderOf(
                Token::fingerprint($token),
                EmailChange::CONFIRM_TYPE,
                $this->context->now(),
            );

        return $holder === null
            ? $this->expiredLink()
            : Response::html(Response::STATUS_OK, $this->linkPage(self::CONFIRM_TEXT, Routes::ADDRESS_CONFIRM . '/' . $token));
    }

    /**
     * Mette in vigore l'indirizzo nuovo. Un indirizzo ormai di altri riceve lo stesso rifiuto di un collegamento scaduto.
     */
    public function confirmAddress(): Response
    {
        $holder = $this->context->atomically($this->confirmedBy(...));

        if ($holder === null) {
            return $this->expiredLink();
        }

        $this->context->endSession();

        $this->context->events()->record(self::ADDRESS_EVENT, EventLog::SUCCESS, $holder);
        $this->context->logger()->write(
            Logger::INFO,
            self::ADDRESS_EVENT,
            'success',
            'Indirizzo cambiato da collegamento.',
            $holder,
        );

        return Response::redirect(
            Response::STATUS_SEE_OTHER,
            Routes::SIGN_IN . '?' . Routes::OUTCOME . '=' . Routes::ADDRESS_CHANGED,
        );
    }

    /**
     * Consuma il collegamento, cambia l'indirizzo e chiude ogni accesso, nella transazione di chi chiama.
     *
     * @return ?int di chi è il conto, o null se il collegamento o l'indirizzo non valgono più
     */
    private function confirmedBy(): ?int
    {
        $token = Token::presented($this->context->segment());
        $holder = $token === null
            ? null
            : (new Tokens($this->context->database()))->claim(
                Token::fingerprint($token),
                EmailChange::CONFIRM_TYPE,
                $this->context->now(),
            );

        if ($holder === null) {
            return null;
        }

        $changes = $this->changes($holder);
        $wanted = $changes->pending() ?? '';

        try {
            $changed = $this->changeAndNotify($holder, 'email.address_done', function () use ($changes, $holder, $wanted): bool {
                $keeper = (new ReclaimPoints($this->context->database()))->keeperOf($wanted, $this->context->now());

                if ($keeper !== null && $keeper !== $holder) {
                    throw new ConflictError('Indirizzo che un altro conto ha appena lasciato e può ancora riprendere.');
                }

                if ($changes->confirm($this->context->now()) === null) {
                    return false;
                }

                $this->context->closeAccesses($holder);

                return true;
            }, ['address' => $wanted]);
        } catch (ConflictError) {
            $changes->discard();
            $this->deny(self::ADDRESS_EVENT, 'Indirizzo nuovo già di un altro conto.');

            return null;
        }

        return $changed ? $holder : null;
    }

    /** Il deposito del cambio indirizzo per il conto indicato, anche senza sessione. */
    private function changes(int $identity): EmailChange
    {
        $database = $this->context->database();
        $membership = $this->context->identity() === $identity
            ? $this->membership()
            : Memberships::lookup($database, $identity, $this->context->now());

        if ($membership === null) {
            throw new ForbiddenError('Cambio di indirizzo di una persona senza appartenenza.');
        }

        return new EmailChange($database, $identity, $membership->role, new Tokens($database));
    }

    /** La risposta a un collegamento che non vale: un esito solo per tutti i casi, per non aiutare chi prova a caso. */
    private function expiredLink(): Response
    {
        $this->context->logger()->write(
            Logger::WARNING,
            self::ADDRESS_EVENT,
            'denied',
            'Collegamento di indirizzo scaduto, già usato o sconosciuto.',
        );

        return Response::html(
            Response::STATUS_GONE,
            $this->linkPage(self::CONFIRM_TEXT, Routes::ADDRESS_CONFIRM . '/', $this->context->text(self::CONFIRM_TEXT . '.expired')),
        );
    }

    /** L'identità di chi chiede; il controllo resta anche se la rotta è già riservata. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Impostazioni raggiunte senza identità.');
        }

        return $identity;
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Impostazioni raggiunte senza appartenenza.');
        }

        return $membership;
    }

    /** Il rifiuto per troppi tentativi, con il codice e l'intestazione dell'attesa. */
    private function blocked(int $wait): Response
    {
        $text = $this->context->text(self::WAIT_TEXT . RateLimit::shapeOf($wait), [
            'number' => (string) RateLimit::minutesOf($wait),
        ]);

        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            $this->page($this->stored(), [], $this->toast(Component::TONE_DANGER, 'notice.failed', $text, Countdown::declare($this->context, $wait, Routes::ADDRESS))),
            ['Retry-After' => (string) $wait],
        );
    }

    /** Scrive nel registro tecnico un rifiuto. */
    private function deny(string $event, string $detail): void
    {
        $this->context->logger()->write(
            Logger::WARNING,
            $event,
            'denied',
            $detail,
            $this->context->identity(),
        );
    }

    /**
     * I valori conservati, come li mostra il modulo.
     *
     * @return array<string, string>
     */
    private function stored(): array
    {
        $settings = $this->store();
        $plan = $settings->plan();

        return [
            self::INCOME_FIELD => Money::write($plan['income']),
            self::PAYMENTS_FIELD => (string) $plan['payments'],
            self::MONTHS_FIELD => (string) $plan['months'],
            self::RETURN_FIELD => Money::write($settings->expectedReturn()),
            self::CURRENCY_FIELD => $settings->currency(),
        ];
    }

    /**
     * I valori inviati, senza spazi ai bordi.
     *
     * @return array<string, string>
     */
    private function submitted(): array
    {
        $values = [];

        foreach (self::PLAN_FIELDS as $name) {
            $values[$name] = trim($this->context->form($name) ?? '');
        }

        return $values;
    }

    /**
     * Un messaggio per ogni campo sbagliato, guardando tutti i campi insieme.
     *
     * @param array<string, string> $values
     * @return array<string, string> nome del campo verso chiave del catalogo
     */
    private function problemsIn(array $values): array
    {
        $errors = [];
        $income = Money::parse($values[self::INCOME_FIELD]);

        if ($income === null || $income < 0 || $income > SettingsStore::MAX_INCOME_CENTS) {
            $errors[self::INCOME_FIELD] = 'settings.error.income';
        }

        if (
            !$this->withinBounds(
                $values[self::PAYMENTS_FIELD],
                SettingsStore::MIN_PAYMENTS,
                SettingsStore::MAX_PAYMENTS,
            )
        ) {
            $errors[self::PAYMENTS_FIELD] = 'settings.error.payments';
        }

        if (!$this->withinBounds($values[self::MONTHS_FIELD], 0, SettingsStore::MAX_FUND_MONTHS)) {
            $errors[self::MONTHS_FIELD] = 'settings.error.months';
        }

        $rate = $this->basisPointsIn($values[self::RETURN_FIELD]);

        if ($rate === null || $rate < 0 || $rate > SettingsStore::MAX_RETURN_BP) {
            $errors[self::RETURN_FIELD] = 'settings.error.return';
        }

        if (Money::currency($values[self::CURRENCY_FIELD]) === null) {
            $errors[self::CURRENCY_FIELD] = 'settings.error.currency';
        }

        return $errors;
    }

    /** I punti base di una percentuale scritta, letta come un importo con due decimali. */
    private function basisPointsIn(string $written): ?int
    {
        return Money::parse($written);
    }

    /** Se il valore è un intero fra i due estremi. */
    private function withinBounds(string $written, int $low, int $high): bool
    {
        if (preg_match('/^[0-9]{1,3}$/', $written) !== 1) {
            return false;
        }

        $value = (int) $written;

        return $value >= $low && $value <= $high;
    }

    /** L'avviso dell'esito, già reso. Numeri, aspetto e riordino hanno messaggi diversi. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::SAVED => [Component::TONE_SUCCESS, 'notice.done', 'settings.saved'],
            Routes::VIEW_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'view.saved'],
            Routes::NAME_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'settings.name.saved'],
            Routes::NAME_REFUSED => [Component::TONE_DANGER, 'notice.failed', 'settings.name.refused'],
            Routes::BOARD_SAVED => [Component::TONE_SUCCESS, 'notice.done', 'board.saved'],
            Routes::SENT => [Component::TONE_SUCCESS, 'notice.done', 'settings.address.sent'],
            Routes::INVALID => [Component::TONE_DANGER, 'notice.failed', 'settings.address.invalid'],
            Routes::MISMATCH => [Component::TONE_DANGER, 'notice.failed', 'settings.address.mismatch'],
            Routes::UNREACHABLE => [Component::TONE_DANGER, 'notice.failed', 'settings.address.unreachable'],
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        [$tone, $title, $text] = $notice;

        return $this->toast($tone, $title, $this->context->text($text));
    }

    /** L'avviso di un invio rifiutato. */
    private function refusal(): string
    {
        return $this->toast(Component::TONE_DANGER, 'notice.failed', $this->context->text('settings.refused'));
    }

    /**
     * Un avviso di esito.
     *
     * @param ?array<string, string> $countdown l'attesa da far scorrere, se il messaggio ne dichiara una
     */
    private function toast(string $tone, string $titleKey, string $text, ?array $countdown = null): string
    {
        return Component::render(Component::TOAST, [
            'id' => self::NOTICE_ID,
            'tone' => $tone,
            'title' => $this->context->text($titleKey),
            'text' => $text,
            'countdown' => $countdown,
            'dismissible' => true,

            'transient' => $tone === Component::TONE_SUCCESS,
            'close' => $this->context->text('toast.close'),
            'action' => null,
        ]);
    }

    /** Il ritorno alla schermata con l'esito. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::SETTINGS . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** Il deposito delle proprie impostazioni; il controllo resta anche se la rotta è già riservata. */
    private function store(): SettingsStore
    {
        $settings = $this->context->settings();

        if ($settings === null) {
            throw new ForbiddenError('Impostazioni raggiunte senza identità.');
        }

        return $settings;
    }

    /**
     * La schermata con valori ed errori.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function page(array $values, array $errors, ?string $notice): string
    {
        $this->context->streamHead();

        return Response::view(__DIR__ . '/../View/settings.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('settings.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('settings.intro'),
            'planTitle' => $this->context->text('settings.plan.title'),
            'planText' => $this->context->text('settings.plan.text'),
            'plan' => $this->planForm($values, $errors),
            'appearance' => $this->context->appearance(),
            'board' => $this->boardSection(),
            'nameTitle' => $this->context->text('settings.name.title'),
            'nameText' => $this->context->text('settings.name.text'),
            'nameLabel' => $this->context->text('settings.name.label'),
            'nameHint' => $this->context->text('settings.name.hint'),
            'nameSubmit' => $this->context->text('settings.name.submit'),
            'namePath' => Routes::SETTINGS_NAME,
            'nameField' => self::NAME_FIELD,
            'nameCurrent' => (new Users($this->context->database()))->nameOf($this->identity()),
            'nameMax' => self::NAME_MAX,
            'addressTitle' => $this->context->text('settings.address.title'),
            'addressText' => $this->context->text('settings.address.text'),
            'addressCurrent' => $this->context->text('settings.address.current', [
                'address' => (new Users($this->context->database()))->emailOf($this->identity()),
            ]),
            'addressPending' => $this->pendingText(),
            'addressLabel' => $this->context->text('settings.address.label'),
            'addressHint' => $this->context->text('settings.address.hint'),
            'addressPasswordLabel' => $this->context->text('settings.address.password'),
            'addressSubmit' => $this->context->text('settings.address.submit'),
            'addressPath' => Routes::ADDRESS,
            'addressField' => self::ADDRESS_FIELD,
            'addressValue' => trim($this->context->form(self::ADDRESS_FIELD) ?? ''),
            'passwordField' => self::PASSWORD_FIELD,
            'addressMax' => Authentication::EMAIL_MAX,
            'passwordMax' => Password::MAX_LENGTH,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'exportTitle' => $this->context->text('settings.export.title'),
            'exportText' => $this->context->text('settings.export.text'),
            'exportLabel' => $this->context->text('settings.export.link'),
            'exportPath' => Routes::APPROVALS . '?' . Routes::OPERATION . '=' . rawurlencode(Approval::EXPORT),
            'moreTitle' => $this->context->text('settings.more.title'),
            'indexLabel' => $this->context->text('settings.index.label'),
            'sessionsLabel' => $this->context->text('settings.sessions.link'),
            'sessionsPath' => Routes::SESSIONS,
            'apiLabel' => $this->context->text('settings.api.link'),
            'apiPath' => Routes::SETTINGS_API,
            'closureLabel' => $this->context->text('settings.closure.link'),
            'closurePath' => Routes::CLOSURE,
            'versionLabel' => $this->context->text('settings.version.link'),
            'versionPath' => Routes::VERSION,
            'backLabel' => $this->context->text('settings.back.link'),
            'backPath' => Routes::PROFILE,
            'notice' => $notice,
            'addressInvalid' => $notice !== null && in_array($notice, [$this->noticeFor(Routes::INVALID), $this->noticeFor(Routes::UNREACHABLE)], true),
            'passwordInvalid' => $notice !== null && $notice === $this->noticeFor(Routes::MISMATCH),
        ]);
    }

    /**
     * La sezione per riordinare i riquadri: due comandi per riga, usabili anche da tastiera.
     *
     * @return array{title: string, intro: string, path: string, token: string, tokenField: string, upField: string, downField: string, resetField: string, up: string, down: string, reset: string, legend: string, rows: list<array{name: string, label: string, position: string, first: bool, last: bool}>}
     */
    private function boardSection(): array
    {
        $order = (new Users($this->context->database()))->boardOrderOf($this->identity());
        $rows = [];
        $last = count($order) - 1;

        foreach ($order as $at => $name) {
            $rows[] = [
                'name' => $name,
                'label' => $this->context->text('board.card.' . $name),
                'position' => $this->context->text('board.position', [
                    'number' => (string) ($at + 1),
                    'total' => (string) count($order),
                ]),
                'first' => $at === 0,
                'last' => $at === $last,
            ];
        }

        return [
            'title' => $this->context->text('board.title'),
            'intro' => $this->context->text('board.intro'),
            'legend' => $this->context->text('board.legend'),
            'path' => Routes::SETTINGS_BOARD,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'upField' => self::BOARD_UP_FIELD,
            'downField' => self::BOARD_DOWN_FIELD,
            'resetField' => self::BOARD_RESET_FIELD,
            'up' => $this->context->text('board.up'),
            'down' => $this->context->text('board.down'),
            'reset' => $this->context->text('board.reset'),
            'rows' => $rows,
        ];
    }

    /** La frase con l'indirizzo che aspetta conferma, oppure null. */
    private function pendingText(): ?string
    {
        $pending = $this->changes($this->identity())->pending();

        return $pending === null ? null : $this->context->text('settings.address.pending', ['address' => $pending]);
    }

    /**
     * Il modulo dei cinque numeri, già reso.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function planForm(array $values, array $errors): string
    {
        return Component::render(Component::FORM, [
            'id' => self::PLAN_FORM,
            'action' => Routes::SETTINGS_SAVE,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operation' => $this->context->operationKey() ?? Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'hidden' => $this->revisionField(),
            'summary' => $this->context->formSummary(self::PLAN_FORM, $errors),
            'fields' => Component::fields($this->fieldsFor($values, $errors), $this->context->text('field.optional')),
            'submit' => $this->context->text('settings.plan.submit'),
            'submitting' => $this->context->text('settings.plan.submitting'),
            'secondary' => null,
            'danger' => false,

            'guard' => true,
            'live' => null,
        ]);
    }

    /**
     * Il campo nascosto con la revisione letta adesso; manca se la riga non esiste ancora.
     *
     * @return array<string, string>
     */
    private function revisionField(): array
    {
        $version = $this->store()->plan()['version'];

        return $version === null ? [] : [Version::FIELD => (string) $version];
    }

    /** La revisione riportata dall'invio, null al primo salvataggio. Una revisione non valida vale come vecchia. */
    private function revision(): ?int
    {
        $presented = $this->context->form(Version::FIELD);

        if ($presented === null || $presented === '') {
            return null;
        }

        $version = Version::presented($this->context->submission());

        if ($version === null) {
            throw new ConflictError('Invio senza una revisione utilizzabile.');
        }

        return $version;
    }

    /** L'avviso di un invio fatto su una revisione vecchia. */
    private function conflict(): string
    {
        return $this->toast('warning', 'notice.attention', $this->context->text('settings.conflict'));
    }

    /**
     * I cinque campi con valore ed errore.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function fieldsFor(array $values, array $errors): array
    {
        return [
            $this->planField($values, $errors, self::INCOME_FIELD, 'text', [
                'maxlength' => Money::MAX_LENGTH,
                'inputmode' => 'decimal',
                'money' => true,
            ]),

            $this->planField($values, $errors, self::PAYMENTS_FIELD, 'select', [
                'options' => $this->rangeOptions(
                    SettingsStore::MIN_PAYMENTS,
                    SettingsStore::MAX_PAYMENTS,
                ),
            ]),
            $this->context->glossary('payments'),

            $this->planField($values, $errors, self::MONTHS_FIELD, 'text', [
                'maxlength' => self::SHORT_DIGITS,
                'inputmode' => 'numeric',

                'required' => false,
            ]),
            $this->context->glossary('emergencyFund'),
            $this->planField($values, $errors, self::RETURN_FIELD, 'text', [
                'maxlength' => self::RATE_LENGTH,
                'inputmode' => 'decimal',
            ]),
            $this->context->glossary('basisPoints'),
            $this->planField($values, $errors, self::CURRENCY_FIELD, 'text', ['maxlength' => Money::CURRENCY_LENGTH]),
        ];
    }

    /**
     * Un campo del modulo; le chiavi proprie vincono su quelle predefinite.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, mixed> $extra
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function planField(array $values, array $errors, string $name, string $type, array $extra): array
    {
        $error = $errors[$name] ?? null;

        return [Component::FIELD, $extra + [
            'id' => self::PLAN_FORM . '-' . $name,
            'name' => $name,
            'label' => $this->context->text('settings.field.' . $name . '.label'),
            'type' => $type,
            'value' => $values[$name] ?? '',
            'hint' => $this->context->text('settings.field.' . $name . '.hint'),
            'error' => $error === null ? null : $this->context->text($error),
            'required' => true,
            'disabled' => false,
            'autocomplete' => null,
            'inputmode' => null,
            'maxlength' => null,
            'options' => [],
        ]];
    }

    /**
     * Le scelte di un elenco di numeri consecutivi.
     *
     * @return list<array{value: string, label: string}>
     */
    private function rangeOptions(int $low, int $high): array
    {
        $options = [];

        for ($value = $low; $value <= $high; $value++) {
            $options[] = ['value' => (string) $value, 'label' => (string) $value];
        }

        return $options;
    }
}
