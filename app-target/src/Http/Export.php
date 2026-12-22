<?php
declare(strict_types=1);

namespace Wf\Http;

use RuntimeException;
use Wf\Core\Archive;
use Wf\Core\ForbiddenError;
use Wf\Core\Logger;
use Wf\Core\MailKind;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\EventLog;
use Wf\Data\Inventory;
use Wf\Data\Memberships;
use Wf\Domain\Approval;
use Wf\Domain\CalendarDate;
use Wf\Domain\Csv;
use Wf\Security\Encryption;
use Wf\Security\Membership;
use Wf\Security\RateLimit;

/**
 * L'esportazione di tutto quello che si è scritto, in un file solo.
 *
 * Il file si compone e si trasmette nella stessa richiesta, senza copie su disco. Credenziali,
 * codici di recupero e valori dei collegamenti restano fuori.
 */
final class Export
{
    /** Il nome dell'esportazione nel registro delle azioni. */
    public const EVENT = 'data.export';

    /** La versione della forma del file: cambia con la disposizione delle chiavi. */
    private const FORMAT = 3;

    /** Il tipo del file trasmesso e la sua estensione. */
    private const TYPE = 'application/zip';
    private const EXTENSION = '.zip';

    /** Il documento dell'archivio con tutto ciò che non è una riga. */
    private const METADATA = 'metadata.json';

    /** La colonna cifrata dei movimenti, da aprire. */
    private const NOTES_COLUMN = 'notes';

    /** L'estensione di ciascuna tabella nell'archivio. */
    private const TABLE_EXTENSION = '.csv';

    /** La finestra in cui si contano le esportazioni, in secondi: un giorno. */
    private const WINDOW_SECONDS = 86400;

    /** L'attesa minima fra due esportazioni, in secondi: tiene basso il carico, non è una difesa. */
    private const THROTTLE_SECONDS = 300;

    /** Il prefisso dei testi dell'attesa. */
    private const TOO_SOON_TEXT = 'export.too_soon';

    /** Il prefisso delle frasi del rifiuto con gli importi nascosti. */
    private const CONCEALED_TEXT = 'export.concealed';

    /** L'esportazione della finestra che fa partire l'avviso: solo la seconda. */
    private const ALERT_AT = 2;

    /** Il nome del file quando dal nome del prodotto non resta niente di usabile. */
    private const FALLBACK_NAME = 'dati';

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /** Compone e trasmette il file. Il tetto fra due esportazioni viene prima del permesso. */
    public function download(): Response
    {
        $identity = $this->identity();
        $events = $this->context->events();

        $elapsed = $events->secondsSinceLast(self::EVENT, $identity);

        if ($elapsed !== null && $elapsed < self::THROTTLE_SECONDS) {
            return $this->tooSoon($identity, self::THROTTLE_SECONDS - $elapsed);
        }

        if ($this->context->concealed()) {
            return $this->concealed($identity);
        }

        $membership = $this->membership();
        $refusal = $this->consentRefusal($membership, $events, $identity);

        if ($refusal !== null) {
            return $refusal;
        }

        $inventory = new Inventory($this->context->database(), $membership);

        $person = $inventory->person();
        $counts = $inventory->counts(Inventory::carriedBy($membership));
        $metadata = $this->metadata($person, $inventory->preferences(), $counts);

        $total = array_sum($counts);

        $this->recordSuccess($events, $identity, $person, $total);

        $now = $this->context->now();

        return Response::streamed(
            $this->fileName(),
            self::TYPE,
            function () use ($inventory, $metadata, $counts, $now): void {
                Archive::stream($this->entries($inventory, $metadata, array_keys($counts)), $now);
            },
        );
    }

    /**
     * Il rifiuto quando manca l'autorizzazione, oppure null.
     *
     * @throws ForbiddenError se chi chiede non appartiene allo spazio
     */
    private function consentRefusal(Membership $membership, EventLog $events, int $identity): ?Response
    {
        $memberships = new Memberships($this->context->database(), $membership);
        $target = $memberships->own();

        if ($target === null) {
            throw new ForbiddenError('Esportazione chiesta senza appartenenza allo spazio.');
        }

        $consent = new Consent($this->context, $membership);
        $verdict = $consent->clear(
            Approval::EXPORT,
            $target,
            $memberships->workspaceName(),
            $this->context->now(),
        );

        if ($verdict['outcome'] !== Consent::CLEARED) {
            $events->record(self::EVENT, EventLog::DENIED, $identity);
            $this->context->logger()->write(
                Logger::WARNING,
                self::EVENT,
                'denied',
                'Esportazione senza quello che la autorizza: ' . $verdict['outcome'] . '.',
                $identity,
            );

            return $consent->refusal($verdict, Approval::EXPORT, null);
        }

        return null;
    }

    /**
     * Registra l'esportazione consegnata e l'eventuale avviso di esportazione ripetuta.
     *
     * @param array<string, mixed>|null $person
     */
    private function recordSuccess(EventLog $events, int $identity, ?array $person, int $total): void
    {
        $this->context->atomically(function () use ($events, $identity, $person): void {
            $events->record(self::EVENT, EventLog::SUCCESS, $identity);
            $this->warnIfRepeated($identity, $person);
        });
        $this->context->logger()->write(
            Logger::INFO,
            self::EVENT,
            'success',
            'Esportazione consegnata: ' . $total . ' righe.',
            $identity,
        );
    }

    /**
     * I file dell'archivio, uno per volta: i metadati, poi una tabella per entità.
     *
     * @param list<string> $entities
     * @return \Generator<string, iterable<string>>
     */
    private function entries(Inventory $inventory, string $metadata, array $entities): \Generator
    {
        yield self::METADATA => [$metadata];

        foreach ($entities as $entity) {
            yield $entity . self::TABLE_EXTENSION => $this->lines($inventory, $entity);
        }
    }

    /**
     * Le righe di una tabella, lette una fetta alla volta.
     *
     * @return \Generator<int, string>
     */
    private function lines(Inventory $inventory, string $entity): \Generator
    {
        $columns = Inventory::columnsOf($entity);

        yield Csv::BOM;
        yield Csv::line($columns, Csv::SPREADSHEET);

        $after = null;

        do {
            $slice = $inventory->chunk($entity, $after);

            foreach ($slice['rows'] as $row) {
                yield Csv::line($this->cells($columns, $this->readable($entity, $row)), Csv::SPREADSHEET);
            }

            $after = $slice['next'];
        } while ($after !== null);
    }

    /**
     * La riga con la nota del movimento aperta; una nota che non si apre esce vuota.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function readable(string $entity, array $row): array
    {
        if ($entity !== Inventory::MOVEMENTS) {
            return $row;
        }

        $sealed = $row[self::NOTES_COLUMN] ?? null;
        $row[self::NOTES_COLUMN] = is_string($sealed)
            ? $this->context->encryption()->reveal($sealed, Encryption::NOTES)
            : null;

        return $row;
    }

    /** Il rifiuto di chi torna prima del tetto, con l'attesa arrotondata per eccesso. */
    private function tooSoon(int $identity, int $wait): Response
    {
        $this->context->events()->record(self::EVENT, EventLog::DENIED, $identity);
        $this->context->logger()->write(
            Logger::WARNING,
            self::EVENT,
            'denied',
            'Esportazione chiesta di nuovo dopo meno del tempo dichiarato.',
            $identity,
        );

        return Response::html(
            Response::STATUS_TOO_MANY_REQUESTS,
            MessagePage::render(
                $this->context,
                self::TOO_SOON_TEXT,
                Routes::SETTINGS,
                'export.too_soon.link',
                $this->context->text(self::TOO_SOON_TEXT . '.' . RateLimit::shapeOf($wait), [
                    'number' => (string) RateLimit::minutesOf($wait),
                ]),
            ),
            ['Retry-After' => (string) $wait],
        );
    }

    /** Il rifiuto di chi chiede il file con gli importi nascosti. */
    private function concealed(int $identity): Response
    {
        $this->context->logger()->write(
            Logger::INFO,
            self::EVENT,
            'concealed',
            'Esportazione chiesta con gli importi nascosti: nessun file consegnato.',
            $identity,
        );

        return Response::html(
            Response::STATUS_CONFLICT,
            MessagePage::render(
                $this->context,
                self::CONCEALED_TEXT,
                Routes::SETTINGS,
                self::CONCEALED_TEXT . '.link',
            ),
        );
    }

    /**
     * Il documento con tutto ciò che non è una riga.
     *
     * @param array<string, mixed>|null $person
     * @param array<string, mixed>|null $settings
     * @param array<string, int>        $counts
     */
    private function metadata(?array $person, ?array $settings, array $counts): string
    {
        $body = json_encode(
            [
                'product' => $this->context->text('app.name'),
                'format' => self::FORMAT,
                'generated_at' => gmdate(DATE_ATOM, $this->context->now()),
                'notice' => $this->context->text('export.notice'),
                'omitted' => $this->context->text('export.omitted'),
                'inert' => $this->context->text('export.inert'),
                'person' => $person,
                'settings' => $settings,
                'counts' => $counts,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        );

        if ($body === false) {
            throw new RuntimeException('Esportazione non codificabile: ' . json_last_error_msg() . '.');
        }

        return $body . "\n";
    }

    /**
     * Le celle di una riga nell'ordine delle colonne, prese per nome.
     *
     * @param list<string>         $columns
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private function cells(array $columns, array $row): array
    {
        $cells = [];

        foreach ($columns as $column) {
            $value = $row[$column] ?? null;
            $cells[] = $value === null ? '' : (string) $value;
        }

        return $cells;
    }

    /**
     * Manda l'avviso alla seconda esportazione della giornata. Un messaggio che non parte non blocca la consegna.
     *
     * @param array<string, mixed>|null $person
     */
    private function warnIfRepeated(int $identity, ?array $person): void
    {
        if ($person === null) {
            return;
        }

        $seen = $this->context->events()->countedWithin(self::EVENT, $identity, self::WINDOW_SECONDS);

        if ($seen !== self::ALERT_AT) {
            return;
        }

        $email = (string) ($person['email'] ?? '');

        if ($email === '') {
            return;
        }

        $this->context->queueMail(
            $email,
            $this->context->text('email.export_repeated.subject'),
            $this->context->text('email.export_repeated.body', [
                'name' => (string) ($person['name'] ?? ''),
                'product' => $this->context->text('app.name'),
            ]),
            MailKind::Notice,
        );
    }

    /** Il nome del file: prodotto, giorno ed estensione. */
    private function fileName(): string
    {
        $slug = strtolower((string) preg_replace(
            '/[^A-Za-z0-9]+/',
            '-',
            $this->context->text('app.name'),
        ));
        $slug = trim($slug, '-');

        return ($slug === '' ? self::FALLBACK_NAME : $slug)
            . '-' . CalendarDate::today($this->context->now())
            . self::EXTENSION;
    }

    /** L'identità di chi chiede, controllata comunque. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Esportazione chiesta senza identità.');
        }

        return $identity;
    }

    /** Lo spazio e il ruolo di chi guarda; senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Esportazione raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
