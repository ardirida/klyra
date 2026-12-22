<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ConflictError;
use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Logger;
use Wf\Core\NotFoundError;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\Operations;
use Wf\Data\PublicId;
use Wf\Data\Trash as TrashStore;
use Wf\Domain\Reversal;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\Security\Permissions;
use Wf\Security\Session;
use Wf\View\Component;
use Wf\View\Formatter;

/**
 * Il cestino: dove finisce quello che è stato cancellato e da dove torna indietro.
 * Non si svuota a mano: le righe se ne vanno da sole quando la finestra finisce.
 */
final class Trash
{
    /** Il campo con la specie della riga. */
    public const KIND_FIELD = 'kind';

    /** Il campo con l'identificativo pubblico della riga. */
    public const ITEM_FIELD = 'item';

    /** Il campo con l'elenco di partenza: una scelta fra quelli dichiarati, mai un indirizzo libero. */
    public const BACK_FIELD = 'back';

    /** Gli elenchi da cui può partire un annullamento immediato, per specie. */
    public const BACK_TO = [
        TrashStore::RECURRING => Routes::MOVEMENTS,
        TrashStore::GOAL => Routes::GOALS,
        TrashStore::SCENARIO => Routes::SCENARIOS,
        TrashStore::LOAN => Routes::LOANS,
    ];

    /** Il valore del campo della destinazione. */
    public const BACK_LIST = 'list';

    /** Il campo con le righe scelte. */
    public const CHOSEN_FIELD = 'chosen';

    /** Il separatore fra specie e identificativo. */
    public const CHOSEN_SEPARATOR = ':';

    /** Il separatore fra due scelte. */
    public const CHOSEN_GLUE = ',';

    /** La forma del campo delle scelte; specie e appartenenza le controlla il controller. */
    public const CHOSEN_SHAPE = '/\A[a-z]{1,12}' . self::CHOSEN_SEPARATOR . '[' . PublicId::ALPHABET . ']{'
        . PublicId::LENGTH . '}(' . self::CHOSEN_GLUE . '[a-z]{1,12}' . self::CHOSEN_SEPARATOR
        . '[' . PublicId::ALPHABET . ']{' . PublicId::LENGTH . '})*\z/';

    /** La lunghezza massima del campo delle scelte: una pagina piena, con le virgole. */
    public const CHOSEN_MAX = TrashStore::PAGE * (12 + 1 + PublicId::LENGTH + 1);

    /** Gli eventi dei ritorni, uno per specie. */
    private const RESTORE_EVENTS = [
        TrashStore::RECURRING => 'recurring.restore',
        TrashStore::GOAL => 'goal.restore',
        TrashStore::SCENARIO => 'scenario.restore',
        TrashStore::LOAN => 'loan.restore',
    ];

    /** L'evento di un ritorno rifiutato, senza la specie perché a volte non si conosce ancora. */
    private const DENIED_EVENT = 'trash.restore';

    /** L'evento del ritorno di più righe; ogni riga lascia anche la voce della sua specie. */
    private const MANY_EVENT = 'trash.restore_many';

    /** L'identificativo dell'avviso di esito. */
    private const NOTICE_ID = 'trash-notice';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** L'elenco, con l'avviso lasciato dall'invio precedente. */
    public function index(): Response
    {
        return Response::html(Response::STATUS_OK, $this->page(
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }

    /** Riporta fuori una riga. Riga sparita e nome già occupato hanno risposte diverse. */
    public function restore(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $kind = (string) ($this->context->form(self::KIND_FIELD) ?? '');
        $item = (string) ($this->context->form(self::ITEM_FIELD) ?? '');

        if (!TrashStore::known($kind)) {
            $this->deny('Ritorno chiesto per una specie che non esiste.');

            return $this->back(Routes::GONE);
        }

        if ($store->live($kind) >= TrashStore::limitOf($kind)) {
            $this->deny('Ritorno oltre il limite dichiarato per la specie ' . $kind . '.');

            return $this->back(Routes::FULL);
        }

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::RESTORE_EVENTS[$kind],
                static fn (): array => ['item' => $store->restore($kind, $item)],
            );
        } catch (NotFoundError) {
            $this->deny('Ritorno di una riga che non è nel cestino.');

            return $this->back(Routes::GONE);
        } catch (ConflictError) {
            $this->deny('Ritorno impedito da un nome già occupato.');

            return $this->back(Routes::TAKEN);
        }

        return $this->restoredOne($done, $kind, $identity);
    }

    /**
     * Il ritorno riuscito: la voce del registro e la pagina di arrivo.
     *
     * @param array{result: array<string, mixed>, replayed: bool} $done
     */
    private function restoredOne(array $done, string $kind, int $identity): Response
    {
        $this->done($done, self::RESTORE_EVENTS[$kind], $identity, (int) $done['result']['item']);

        if ($this->context->form(self::BACK_FIELD) === self::BACK_LIST) {
            return Response::redirect(
                Response::STATUS_SEE_OTHER,
                self::BACK_TO[$kind] . '?' . Routes::OUTCOME . '=' . Routes::RESTORED,
            );
        }

        return $this->back(Routes::RESTORED);
    }

    /**
     * Riporta fuori più righe scelte, con gli stessi controlli del ritorno singolo. Una riga rifiutata non ferma le altre.
     */
    public function restoreMany(): Response
    {
        $identity = $this->identity();
        $store = $this->store();
        $written = (string) ($this->context->form(self::CHOSEN_FIELD) ?? '');
        $chosen = $this->chosenIn($written);

        if ($chosen === []) {
            $this->deny('Ritorno di più righe senza nessuna riga scelta.');

            return $this->back(Routes::GONE);
        }

        $restored = 0;
        $refused = 0;

        try {
            $done = $this->operations()->once(
                $this->context->now(),
                $this->operationKey(),
                self::MANY_EVENT,
                function () use ($store, $chosen, $identity, &$restored, &$refused): array {
                    [$restored, $refused] = $this->restoreChosen($store, $chosen, $identity);

                    return ['restored' => $restored, 'refused' => $refused];
                },
            );
        } catch (ForbiddenError $refusal) {
            $this->deny('Ritorno di più righe senza il permesso di scrivere.');

            throw $refusal;
        }

        return $this->restoredMany($done, $identity, $restored, $refused);
    }

    /**
     * Riporta fuori le righe scelte dentro l'operazione e dice quante sono tornate e quante no.
     *
     * @param list<array{0: string, 1: string}> $chosen
     * @return array{0: int, 1: int}
     */
    private function restoreChosen(TrashStore $store, array $chosen, int $identity): array
    {
        $restored = 0;
        $refused = 0;

        $live = [];

        foreach ($chosen as [$kind, $item]) {
            $live[$kind] ??= $store->live($kind);

            if ($live[$kind] >= TrashStore::limitOf($kind)) {
                $refused++;

                continue;
            }

            try {
                $id = $store->restore($kind, $item);
            } catch (NotFoundError | ConflictError) {
                $refused++;

                continue;
            }

            $live[$kind]++;
            $restored++;
            $this->context->events()->record(
                self::RESTORE_EVENTS[$kind],
                EventLog::SUCCESS,
                $identity,
                $id,
            );
        }

        return [$restored, $refused];
    }

    /**
     * L'esito del ritorno di più righe: la voce del registro e la pagina.
     *
     * @param array{result: array<string, mixed>, replayed: bool} $done
     */
    private function restoredMany(array $done, int $identity, int $restored, int $refused): Response
    {
        if ($done['replayed']) {
            $this->context->logger()->write(
                Logger::INFO,
                self::MANY_EVENT,
                'repeated',
                'Invio ripetuto: restituito l\'esito del primo, nessun secondo effetto.',
                $identity,
            );

            $restored = (int) $done['result']['restored'];
            $refused = (int) $done['result']['refused'];
        } else {
            $this->context->logger()->write(
                Logger::INFO,
                self::MANY_EVENT,
                $refused === 0 ? 'success' : 'partial',
                sprintf('Righe riprese dal cestino: %d, rimaste dentro: %d.', $restored, $refused),
                $identity,
            );
        }

        if ($restored === 0) {
            return $this->back(Routes::GONE);
        }

        return $this->back($refused === 0 ? Routes::RESTORED_MANY : Routes::RESTORED_PART);
    }

    /**
     * Le scelte lette dal campo, senza doppioni e con specie valide.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function chosenIn(string $written): array
    {
        $chosen = [];
        $seen = [];

        foreach (explode(self::CHOSEN_GLUE, $written) as $part) {
            if (substr_count($part, self::CHOSEN_SEPARATOR) !== 1) {
                continue;
            }

            [$kind, $item] = explode(self::CHOSEN_SEPARATOR, $part);

            if (!TrashStore::known($kind) || preg_match(PublicId::SHAPE, $item) !== 1) {
                continue;
            }

            if (isset($seen[$part])) {
                continue;
            }

            $seen[$part] = true;
            $chosen[] = [$kind, $item];
        }

        return $chosen;
    }

    /**
     * Le righe da mostrare. Ognuna ha il suo identificativo di operazione, perché due ritorni non si confondano.
     *
     * @return list<array{kind: string, code: string, item: string, name: string, when: string, left: string, operation: string}>
     */
    private function rows(int $now): array
    {
        $rows = [];

        foreach ($this->store()->items() as $item) {
            $deleted = Session::moment($item['deleted']);

            $rows[] = [
                'kind' => $this->context->text('trash.kind.' . $item['kind']),
                'code' => $item['kind'],
                'item' => $item['item'],
                'name' => $item['name'],
                'when' => $this->dayText($item['deleted']),
                'left' => $this->remainingText($deleted, $now),
                'operation' => Idempotency::newKey(),
            ];
        }

        return $rows;
    }

    /** Il giorno della cancellazione. */
    private function dayText(string $stamp): string
    {
        $day = Formatter::date($stamp);

        return $day ?? $this->context->text('trash.when.unknown');
    }

    /** Quanto manca prima che la riga sparisca e in che giorno; l'ultimo giorno ha una frase sua. */
    private function remainingText(int $deletedAt, int $now): string
    {
        $days = TrashStore::remaining($deletedAt, $now);
        $removal = Session::stamp(TrashStore::removalAt($deletedAt));
        $date = Formatter::date($removal) ?? $removal;

        if ($days < 1) {
            return $this->context->text('trash.left.at', ['left' => $this->context->text('trash.left.last'), 'date' => $date]);
        }

        return $this->context->text('trash.left.at', ['left' => $this->context->plural('trash.left', $days), 'date' => $date]);
    }

    /** L'avviso dell'esito, già reso, con il tono adatto. */
    private function noticeFor(?string $outcome): ?string
    {
        $notice = match ($outcome) {
            Routes::RESTORED => [Component::TONE_SUCCESS, 'notice.done', 'trash.restored'],
            Routes::RESTORED_MANY => [Component::TONE_SUCCESS, 'notice.done', 'trash.restored.all'],
            Routes::RESTORED_PART => [Component::TONE_WARNING, 'notice.partial', 'trash.restored.part'],
            Routes::GONE => [Component::TONE_DANGER, 'notice.failed', 'trash.gone'],
            Routes::FULL => [Component::TONE_DANGER, 'notice.failed', 'trash.full'],
            Routes::TAKEN => [Component::TONE_DANGER, 'notice.failed', 'trash.taken'],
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

    /**
     * L'annullamento immediato da offrire dopo una cancellazione, finché la finestra è aperta. Funzione pura.
     *
     * @param array{token: string, label: string} $command il gettone dell'invio e la parola del comando
     * @return array{label: string, path: string, token: string, tokenField: string, fields: array<string, string>}|null
     */
    public static function undo(string $kind, string $item, ?int $deletedAt, int $now, array $command): ?array
    {
        if (!TrashStore::known($kind) || !Reversal::within($deletedAt, $now)) {
            return null;
        }

        return [
            'label' => $command['label'],
            'path' => Routes::TRASH_RESTORE,
            'token' => $command['token'],
            'tokenField' => Csrf::FIELD,
            'fields' => [
                Idempotency::FIELD => Idempotency::newKey(),
                self::KIND_FIELD => $kind,
                self::ITEM_FIELD => $item,
                self::BACK_FIELD => self::BACK_LIST,
            ],
        ];
    }

    /** Il ritorno alla schermata con l'esito, con una redirezione. */
    private function back(string $outcome): Response
    {
        return Response::redirect(Response::STATUS_SEE_OTHER, Routes::TRASH . '?' . Routes::OUTCOME . '=' . $outcome);
    }

    /** La schermata, con o senza avviso. */
    private function page(?string $notice): string
    {
        $this->context->streamHead();

        $rows = $this->rows($this->context->now());
        $beyond = $this->store()->beyond();

        return Response::view(__DIR__ . '/../View/trash.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('trash.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('trash.intro'),

            'caption' => $beyond === 0
                ? $this->context->text('trash.caption')
                : $this->context->plural('trash.caption.beyond', $beyond, ['shown' => (string) TrashStore::PAGE]),
            'orderedBy' => 2,
            'columns' => [
                $this->context->text('trash.column.name'),
                $this->context->text('trash.column.kind'),
                $this->context->text('trash.column.when'),
                $this->context->text('trash.column.left'),
                $this->context->text('trash.column.action'),
            ],
            'rows' => $rows,
            'empty' => $rows === [] ? $this->context->text('trash.empty') : null,
            'writes' => $this->writes(),
        ] + $this->restoreVariables($rows) + [
            'notice' => $notice,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
            'operationField' => Idempotency::FIELD,
        ]);
    }

    /**
     * Le variabili dei comandi di ritorno, singolo e multiplo.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private function restoreVariables(array $rows): array
    {
        return [
            'denied' => $rows === [] ? null : $this->context->denied(Permissions::RECURRING_WRITE, 'trash.restore.title'),
            'restoreLabel' => $this->context->text('trash.restore'),
            'restorePath' => Routes::TRASH_RESTORE,
            'kindField' => self::KIND_FIELD,
            'itemField' => self::ITEM_FIELD,

            'selection' => $rows === [] || !$this->writes() ? null : [
                'path' => Routes::TRASH_RESTORE_MANY,
                'field' => self::CHOSEN_FIELD,
                'separator' => self::CHOSEN_SEPARATOR,
                'glue' => self::CHOSEN_GLUE,
                'operation' => Idempotency::newKey(),
                'column' => $this->context->text('trash.choose'),
                'row' => $this->context->text('trash.choose.row'),
                'all' => $this->context->text('trash.choose.all'),
                'none' => $this->context->text('trash.chosen.none'),
                'one' => $this->context->text('trash.chosen.one'),
                'many' => $this->context->text('trash.chosen.many'),
                'submit' => $this->context->text('trash.chosen.restore'),
                'submitOne' => $this->context->text('trash.chosen.restore.one'),
                'submitMany' => $this->context->text('trash.chosen.restore.many'),
                'clear' => $this->context->text('trash.chosen.clear'),
                'scope' => $this->context->text('trash.chosen.scope'),
            ],
        ];
    }

    /** Chi sta guardando; il controllo resta anche se la rotta è già riservata. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Cestino raggiunto senza identità.');
        }

        return $identity;
    }

    /** Se chi guarda può riportare fuori le righe; decide solo che cosa disegnare, la difesa sta nello strato dati. */
    private function writes(): bool
    {
        return $this->membership()->allows(Permissions::RECURRING_WRITE);
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Cestino raggiunto senza appartenenza.');
        }

        return $membership;
    }

    /** Il deposito del cestino di chi ha la sessione. */
    private function store(): TrashStore
    {
        return new TrashStore($this->context->database(), $this->membership());
    }

    /** Il registro delle operazioni già eseguite. */
    private function operations(): Operations
    {
        return new Operations($this->context->database(), $this->identity(), $this->membership()->role);
    }

    /** L'identificativo dell'operazione portato dall'invio. */
    private function operationKey(): string
    {
        return $this->context->operationKey() ?? '';
    }

    /**
     * Registra un ritorno riuscito, nel registro delle azioni e nel log.
     *
     * @param array{result: array<string, mixed>, replayed: bool} $outcome
     */
    private function done(array $outcome, string $event, int $identity, int $id): void
    {
        if ($outcome['replayed']) {
            $this->context->logger()->write(
                Logger::INFO,
                $event,
                'repeated',
                'Invio ripetuto: restituito l\'esito del primo, nessun secondo effetto.',
                $identity,
            );

            return;
        }

        $this->context->events()->record($event, EventLog::SUCCESS, $identity, $id);
        $this->context->logger()->write(Logger::INFO, $event, 'success', 'Riga ripresa dal cestino.', $identity);
    }

    /** Registra un rifiuto, nel registro delle azioni e nel log. */
    private function deny(string $detail): void
    {
        $identity = $this->context->identity();

        $this->context->events()->record(self::DENIED_EVENT, EventLog::DENIED, $identity);
        $this->context->logger()->write(Logger::WARNING, self::DENIED_EVENT, 'denied', $detail, $identity);
    }
}
