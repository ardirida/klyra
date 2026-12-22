<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\ForbiddenError;
use Wf\Core\Idempotency;
use Wf\Core\Inbound;
use Wf\Core\Logger;
use Wf\Core\Response;
use Wf\Core\Routes;
use Wf\Data\Accounts;
use Wf\Data\Categories;
use Wf\Data\EventLog;
use Wf\Data\Operations;
use Wf\Data\Recurring;
use Wf\Domain\CalendarDate;
use Wf\Domain\Csv as Format;
use Wf\Domain\Elapsed;
use Wf\Domain\Import;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Domain\Quota;
use Wf\Domain\SafeText;
use Wf\Security\Csrf;
use Wf\Security\Membership;
use Wf\View\Formatter;

/**
 * Portare dentro una tabella scritta altrove, e portarne fuori una da riempire.
 * Un valore illeggibile diventa una riga del rapporto, mai un valore predefinito. Prima l'anteprima, poi
 * l'applicazione; il file non si conserva.
 */
final class Csv
{
    /** Campo dell'invio con il file. */
    public const FILE_FIELD = 'file';

    /** Campo con il peso massimo del file: il nome è quello che legge l'interprete. */
    public const SIZE_FIELD = 'MAX_FILE_SIZE';

    /** I tre campi con cui chi importa dice che cosa deve succedere. */
    public const EXISTING_FIELD = 'existing';
    public const INVALID_FIELD = 'invalid';
    public const RUN_FIELD = 'run';

    /** Nomi delle due azioni nel registro. */
    public const EXPORT_EVENT = 'movements.export';

    /** Prefisso delle frasi di rifiuto con gli importi nascosti. */
    private const CONCEALED_TEXT = 'export.concealed';
    private const IMPORT_EVENT = 'movements.import';

    /** Per quanto tempo la pagina mostra l'ultima importazione. */
    private const LAST_IMPORT_SECONDS = 24 * Elapsed::HOUR_SECONDS;

    /** Tipo del file scaricato. */
    private const TYPE = 'text/csv; charset=utf-8';
    private const EXTENSION = '.csv';

    /** Chiavi dei nomi dei file da scaricare: seguono la lingua, e il primo e il terzo portano la data. */
    private const FILE_NAME = 'import.file.export';

    /** Nome del modello vuoto, senza data. */
    private const TEMPLATE_NAME = 'import.file.template';

    /** Nome del file con le sole righe scartate. */
    private const REJECTED_NAME = 'import.file.rejected';

    /** Byte letti per riconoscere il separatore, che si decide sulla prima riga. */
    private const PEEK_BYTES = 8192;

    /** Prefisso dei nomi delle colonne nel catalogo. */
    private const COLUMN_TEXT = 'import.column.';

    /** Prefisso dei motivi di scarto. */
    private const REASON_TEXT = 'import.reason.';

    /** Prefisso dei rifiuti del file intero. */
    private const REFUSAL_TEXT = 'import.refusal.';

    /** Prefisso dei nomi dei separatori. */
    private const SEPARATOR_TEXT = 'import.separator.';

    /** @var array<string, bool>|null */
    private ?array $categories = null;

    /** @var array<string, int>|null */
    private ?array $accounts = null;

    /** Riceve il contesto della richiesta: da lì vengono sessione, spazio, configurazione e database. */
    public function __construct(private readonly Context $context)
    {
    }

    /**
     * La tabella dei propri movimenti, da aprire in un foglio di calcolo.
     * È anche il modello da ricaricare: senza movimenti esce la sola intestazione.
     */
    public function download(): Response
    {
        $identity = $this->identity();

        if ($this->context->concealed()) {
            $this->context->logger()->write(
                Logger::INFO,
                self::EXPORT_EVENT,
                'concealed',
                'Tabella dei movimenti chiesta con gli importi nascosti: nessun file consegnato.',
                $identity,
            );

            return Response::html(
                Response::STATUS_CONFLICT,
                MessagePage::render(
                    $this->context,
                    self::CONCEALED_TEXT,
                    Routes::MOVEMENTS,
                    self::CONCEALED_TEXT . '.link',
                ),
            );
        }

        $movements = new Recurring($this->context->database(), $this->membership());

        $rows = [Import::COLUMNS];

        foreach ($movements->forExport() as $movement) {
            $rows[] = $this->lineOf($movement);
        }

        $this->context->events()->record(self::EXPORT_EVENT, EventLog::SUCCESS, $identity);
        $this->context->logger()->write(
            Logger::INFO,
            self::EXPORT_EVENT,
            'success',
            'Tabella dei movimenti consegnata: ' . (count($rows) - 1) . ' righe.',
            $identity,
        );

        return Response::download(
            $this->context->text(self::FILE_NAME, ['date' => CalendarDate::today($this->context->now())]) . self::EXTENSION,
            self::TYPE,
            Format::document($rows, Format::SPREADSHEET),
        );
    }

    /** Il modello vuoto: la riga dei nomi e una riga compilata d'esempio. */
    public function template(): Response
    {
        $this->identity();

        $example = Import::EXAMPLE;
        $example[0] = $this->context->text('import.template.example');

        return Response::download(
            $this->context->text(self::TEMPLATE_NAME) . self::EXTENSION,
            self::TYPE,
            Format::document([Import::COLUMNS, $example], Format::SPREADSHEET),
        );
    }

    /** La schermata da cui si carica un file. */
    public function form(): Response
    {
        $this->identity();

        return Response::html(Response::STATUS_OK, $this->page(null, null));
    }

    /**
     * Il file letto: che cosa succederebbe o che cosa è successo.
     * Risponde 200 se la lettura arriva in fondo, anche con righe da correggere, e 422 se il file non si legge.
     */
    public function submit(): Response
    {
        $identity = $this->identity();
        $run = $this->modeOf(self::RUN_FIELD, Import::RUNS, Import::PREVIEW);
        $existing = $this->modeOf(self::EXISTING_FIELD, Import::EXISTING_MODES, Import::REFUSE_EXISTING);
        $invalid = $this->modeOf(self::INVALID_FIELD, Import::INVALID_MODES, Import::ALL_OR_NOTHING);

        $upload = $this->context->upload(self::FILE_FIELD);
        $refusal = $this->refusalIn($upload);

        if ($refusal !== null) {
            return $this->refuse($identity, $refusal['reason'], $refusal['text']);
        }

        $movements = new Recurring($this->context->database(), $this->membership());

        $room = $this->roomFor($movements);

        $reading = $this->readFile((string) $upload['tmp'], $movements->takenNames(), $existing, $room);

        if (isset($reading['refusal'])) {
            return $this->refuse($identity, $reading['refusal'], $reading['detail'] ?? null);
        }

        $blocked = $invalid === Import::ALL_OR_NOTHING && $reading['discarded'] > 0;
        $applied = $run === Import::APPLY && !$blocked && $reading['operations'] !== [];

        if ($applied) {
            $this->applyImport($movements, $reading, $identity);
        }

        $report = $this->reportOf($reading, match (true) {
            $applied => 'applied',
            $blocked && $run === Import::APPLY => 'blocked',
            $run === Import::APPLY => 'nothing',
            $blocked => 'would_block',
            default => 'preview',
        });

        return Response::html(
            $run === Import::APPLY && !$applied ? Response::STATUS_UNPROCESSABLE_CONTENT : Response::STATUS_OK,
            $this->page($report, null),
        );
    }

    /** Quanti movimenti ci stanno ancora prima del limite. */
    private function roomFor(Recurring $movements): int
    {
        return Quota::state(
            Movement::total($movements->monthlyGroups(CalendarDate::today($this->context->now()))),
            Quota::RECURRING,
        )['left'];
    }

    /**
     * Scrive le righe valide dentro l'operazione con la sua chiave e registra l'esito alla prima esecuzione.
     *
     * @param array<string, mixed> $reading
     */
    private function applyImport(Recurring $movements, array $reading, int $identity): void
    {
        $key = $this->context->operationKey() ?? Idempotency::newKey();
        $operations = new Operations(
            $this->context->database(),
            $identity,
            $this->membership()->role,
        );
        $outcome = $operations->once(
            $this->context->now(),
            $key,
            self::IMPORT_EVENT,
            fn (): array => $movements->importAll(
                $reading['operations'],
                CalendarDate::today($this->context->now()),
            ),
        );
        $written = $outcome['result'];

        if (!$outcome['replayed']) {
            $this->context->events()->record(self::IMPORT_EVENT, EventLog::SUCCESS, $identity);
            $this->context->logger()->write(
                Logger::INFO,
                self::IMPORT_EVENT,
                'success',
                'Importazione applicata: ' . $written['added'] . ' aggiunte, '
                . $written['updated'] . ' riscritte, ' . $reading['discarded'] . ' scartate.',
                $identity,
            );
        }
    }

    /**
     * Una riga della tabella scaricata, con i valori come li scriverebbe una persona.
     *
     * @param array<string, mixed> $movement
     * @return list<string>
     */
    private function lineOf(array $movement): array
    {
        $account = $movement['account_name'] ?? null;

        return [
            (string) $movement['name'],
            Money::plain((int) $movement['amount_cents']),
            (string) $movement['direction'],
            (string) $movement['frequency'],
            $movement['charge_day'] === null ? '' : (string) $movement['charge_day'],
            $movement['charge_month'] === null ? '' : (string) $movement['charge_month'],
            (string) $movement['category_code'],
            Movement::choiceOf((int) $movement['essential']),
            $account === null ? '' : (string) $account,
            $movement['starts_on'] === null ? '' : (string) $movement['starts_on'],
            $movement['ends_on'] === null ? '' : (string) $movement['ends_on'],
        ];
    }

    /**
     * Che cosa impedisce di leggere il file, prima di aprirlo. I controlli vanno dal meno al più costoso.
     *
     * @param array{name: string, tmp: string, size: int, error: int}|null $upload
     * @return array{reason: string, text: string|null}|null
     */
    private function refusalIn(?array $upload): ?array
    {
        $refusal = $this->uploadRefusal($upload);

        if ($refusal !== null || $upload === null) {
            return $refusal;
        }

        return $this->signatureRefusal($upload['tmp']) ?? $this->typeRefusal($upload['tmp']);
    }

    /**
     * Il rifiuto per il caricamento in sé; null se è in regola.
     *
     * @param array{name: string, tmp: string, size: int, error: int}|null $upload
     * @return array{reason: string, text: string|null}|null
     */
    private function uploadRefusal(?array $upload): ?array
    {
        if ($upload === null || $upload['error'] === UPLOAD_ERR_NO_FILE) {
            return ['reason' => 'missing', 'text' => null];
        }

        if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['reason' => 'too_big', 'text' => null];
        }

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            return ['reason' => 'incomplete', 'text' => null];
        }

        if (!is_uploaded_file($upload['tmp'])) {
            return ['reason' => 'incomplete', 'text' => null];
        }

        if ($upload['size'] <= 0) {
            return ['reason' => 'empty', 'text' => null];
        }

        if ($upload['size'] > Import::MAX_BYTES) {
            return ['reason' => 'too_big', 'text' => null];
        }

        if (Inbound::misleadingName($upload['name'])) {
            return ['reason' => 'misleading_name', 'text' => null];
        }

        return null;
    }

    /**
     * Il rifiuto per un archivio riconosciuto dai primi byte o per un file che non si apre; null altrimenti.
     *
     * @return array{reason: string, text: string|null}|null
     */
    private function signatureRefusal(string $tmp): ?array
    {
        $peek = fopen($tmp, 'rb');

        if ($peek === false) {
            return ['reason' => 'incomplete', 'text' => null];
        }

        $head = fread($peek, Format::SIGNATURE_BYTES);
        fclose($peek);

        if ($head === false) {
            return ['reason' => 'incomplete', 'text' => null];
        }

        $format = Format::binaryFormat($head);

        if ($format !== null) {
            return ['reason' => 'binary', 'text' => $this->context->text('import.format.' . $format)];
        }

        return null;
    }

    /**
     * Il rifiuto per un tipo che non si legge; null se il tipo va bene.
     *
     * @return array{reason: string, text: string|null}|null
     */
    private function typeRefusal(string $tmp): ?array
    {
        if (!function_exists('finfo_open')) {
            return ['reason' => 'no_check', 'text' => null];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return ['reason' => 'no_check', 'text' => null];
        }

        $type = finfo_file($finfo, $tmp);
        finfo_close($finfo);

        if ($type === false || !Format::acceptedType($type)) {
            return ['reason' => 'wrong_type', 'text' => null];
        }

        return null;
    }

    /**
     * Il file letto riga per riga, senza tenerlo tutto in memoria, oppure il rifiuto del file intero.
     *
     * @param array<string, array{id: int, version: int, total: int}> $taken
     * @return array{refusal: string, detail?: string}|array{separator: string, read: int, added: int, updated: int, discarded: int, faults: list<array{row: int, column: string, reason: string}>, hidden: int, preview: list<array{row: int, name: string, amount: string, outcome: string}>, rejected: list<array{row: int, cells: list<string|null>, reasons: list<array{column: string, reason: string}>}>, header: list<string>, operations: list<array{id: int|null, version: int|null, values: array<string, mixed>}>}
     */
    private function readFile(string $path, array $taken, string $existing, int $room): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return ['refusal' => 'incomplete'];
        }

        $separator = Format::separatorOf(Format::withoutBom((string) fread($handle, self::PEEK_BYTES)));

        if ($separator === null) {
            fclose($handle);

            return ['refusal' => 'no_separator'];
        }

        $header = $this->headerOf($handle, $separator);

        if (isset($header['refusal'])) {
            fclose($handle);

            return $header;
        }

        $result = $this->readRows($handle, $header['names'], $separator, [
            'taken' => $taken,
            'existing' => $existing,
            'room' => $room,
        ]);
        fclose($handle);

        return $result;
    }

    /**
     * L'intestazione ridotta ai nomi di colonna, oppure il rifiuto del file intero.
     *
     * @param resource $handle
     * @return array{names: list<string>}|array{refusal: string, detail?: string}
     */
    private function headerOf($handle, string $separator): array
    {
        rewind($handle);
        $header = fgetcsv($handle, Import::MAX_ROW_BYTES, $separator, Format::QUOTE, '');

        if (!is_array($header) || $header === [null]) {
            return ['refusal' => 'empty'];
        }

        if (count($header) > Import::MAX_ROW_CELLS) {
            return ['refusal' => 'row_too_wide'];
        }

        $header = array_map(
            static fn (?string $cell): string => Import::normalise(Format::withoutBom((string) $cell)),
            $header,
        );

        $trouble = Import::headerFaults($header);

        if ($trouble['missing'] !== []) {
            return ['refusal' => 'missing_columns', 'detail' => implode(', ', $trouble['missing'])];
        }

        if ($trouble['unknown'] !== []) {
            return ['refusal' => 'unknown_columns', 'detail' => implode(', ', $trouble['unknown'])];
        }

        return ['names' => $header];
    }

    /**
     * Le righe dopo l'intestazione, una per volta. Il numero di riga conta l'intestazione, come il foglio di calcolo.
     *
     * @param resource $handle
     * @param list<string> $header
     * @param array{taken: array<string, array{id: int, version: int, total: int}>, existing: string, room: int} $against
     * @return array{refusal: string}|array{separator: string, read: int, added: int, updated: int, discarded: int, faults: list<array{row: int, column: string, reason: string}>, hidden: int, preview: list<array{row: int, name: string, amount: string, outcome: string}>, rejected: list<array{row: int, cells: list<string|null>, reasons: list<array{column: string, reason: string}>}>, header: list<string>, operations: list<array{id: int|null, version: int|null, values: array<string, mixed>}>}
     */
    private function readRows($handle, array $header, string $separator, array $against): array
    {
        $frame = $this->frameOf($header, $against);
        $tally = [
            'read' => 0, 'added' => 0, 'updated' => 0, 'discarded' => 0, 'faults' => [], 'hidden' => 0,
            'preview' => [], 'rejected' => [], 'operations' => [], 'seen' => [],
        ];
        $line = 1;

        while (($fields = fgetcsv($handle, Import::MAX_ROW_BYTES, $separator, Format::QUOTE, '')) !== false) {
            $line++;
            $refusal = $this->takeRow($tally, $frame, $fields, $line);

            if ($refusal !== null) {
                return ['refusal' => $refusal];
            }
        }

        return [
            'separator' => $separator,
            'read' => $tally['read'],
            'added' => $tally['added'],
            'updated' => $tally['updated'],
            'discarded' => $tally['discarded'],
            'faults' => $tally['faults'],
            'hidden' => $tally['hidden'],
            'preview' => $tally['preview'],
            'rejected' => $tally['rejected'],
            'header' => $header,
            'operations' => $tally['operations'],
        ];
    }

    /**
     * Quello che la lettura di ogni riga consulta senza cambiarlo.
     *
     * @param list<string> $header
     * @param array{taken: array<string, array{id: int, version: int, total: int}>, existing: string, room: int} $against
     * @return array<string, mixed>
     */
    private function frameOf(array $header, array $against): array
    {
        return [
            'header' => $header,
            'width' => count($header),
            'rules' => [
                'taken' => $against['taken'],
                'existing' => $against['existing'],
                'categories' => $this->categories(),
                'accounts' => $this->accounts(),
            ],
            'room' => $against['room'],

            'at' => [array_search(Import::NAME, $header, true), array_search(Import::AMOUNT, $header, true)],
        ];
    }

    /**
     * Una riga del file: la conta, la giudica e la mette fra scartate o da scrivere.
     * Restituisce il rifiuto del file intero quando la riga lo decide, altrimenti null.
     *
     * @param array<string, mixed> $tally
     * @param array<string, mixed> $frame
     * @param list<string|null> $fields
     */
    private function takeRow(array &$tally, array $frame, array $fields, int $line): ?string
    {
        if (count($fields) > Import::MAX_ROW_CELLS) {
            return 'row_too_wide';
        }

        if ($fields === [null] || $this->isBlank($fields)) {
            return null;
        }

        $tally['read']++;

        if ($tally['read'] > Import::MAX_ROWS) {
            return 'too_many_rows';
        }

        $collected = $this->faultsOf($fields, $frame['header'], $frame['width'], $frame['rules'], $tally['seen']);

        if ($collected['faults'] === [] && $collected['match'] === null && $tally['added'] >= $frame['room']) {
            $collected = self::refused(Import::NAME, Import::OVER_QUOTA);
        }

        if ($collected['faults'] !== []) {
            $this->discard($tally, $fields, $line, $collected['faults'], $frame['at']);

            return null;
        }

        $this->accept($tally, $collected['record'], $collected['match'], $line);

        return null;
    }

    /**
     * Una riga scartata: i motivi, la riga da correggere e l'anteprima.
     *
     * @param array<string, mixed> $tally
     * @param list<string|null> $fields
     * @param list<array{column: string, reason: string}> $faults
     * @param array{0: int|string|false, 1: int|string|false} $at
     */
    private function discard(array &$tally, array $fields, int $line, array $faults, array $at): void
    {
        $tally['discarded']++;

        foreach ($faults as $fault) {
            if (count($tally['faults']) >= Import::MAX_FAULTS) {
                $tally['hidden']++;

                continue;
            }

            $tally['faults'][] = ['row' => $line, 'column' => $fault['column'], 'reason' => $fault['reason']];
        }

        if (count($tally['rejected']) < Import::MAX_REJECTED) {
            $tally['rejected'][] = [
                'row' => $line,
                'cells' => $fields,
                'reasons' => array_map(
                    static fn (array $fault): array => [
                        'column' => $fault['column'],
                        'reason' => $fault['reason'],
                    ],
                    $faults,
                ),
            ];
        }

        if (count($tally['preview']) < Import::PREVIEW_ROWS) {
            $tally['preview'][] = [
                'row' => $line,
                'name' => $this->cellAt($fields, $at[0]),
                'amount' => $this->cellAt($fields, $at[1]),
                'outcome' => 'discarded',
            ];
        }
    }

    /**
     * Una riga da scrivere: entra fra le operazioni e nell'anteprima, e si conta.
     *
     * @param array<string, mixed> $tally
     * @param array<string, mixed> $record
     * @param array{id: int, version: int}|null $match
     */
    private function accept(array &$tally, array $record, ?array $match, int $line): void
    {
        $tally['seen'][Import::normalise((string) $record[Import::NAME])] = true;

        $tally['operations'][] = [
            'id' => $match === null ? null : $match['id'],
            'version' => $match === null ? null : $match['version'],
            'values' => $record,
        ];

        if (count($tally['preview']) < Import::PREVIEW_ROWS) {
            $tally['preview'][] = [
                'row' => $line,
                'name' => (string) $record[Import::NAME],

                'amount' => $this->context->concealed() ? Formatter::VEIL : Money::write((int) $record[Import::AMOUNT]),
                'outcome' => $match === null ? 'added' : 'updated',
            ];
        }

        $match === null ? $tally['added']++ : $tally['updated']++;
    }

    /**
     * Una cella per posizione, tagliata alla lunghezza di un nome, per l'anteprima di una riga scartata.
     *
     * @param list<string|null> $fields
     */
    private function cellAt(array $fields, int|string|false $at): string
    {
        if (!is_int($at) || !isset($fields[$at])) {
            return '';
        }

        return mb_substr(trim((string) $fields[$at]), 0, Import::NAME_MAX, 'UTF-8');
    }

    /**
     * Che cosa non va in una riga e a quale movimento corrisponde.
     * Qui i controlli che devono sapere che cosa c'è già: larghezza, nome ripetuto, nome esistente.
     *
     * @param list<string|null> $fields
     * @param list<string> $header
     * @param array{taken: array<string, array{id: int, version: int, total: int}>, existing: string, categories: array<string, string>, accounts: array<string, int>} $rules
     * @param array<string, bool> $seen
     * @return array{faults: list<array{column: string, reason: string}>, record: array<string, mixed>|null, match: array{id: int, version: int}|null}
     */
    private function faultsOf(array $fields, array $header, int $width, array $rules, array $seen): array
    {
        if (count($fields) !== $width) {
            return self::refused(Import::NAME, Import::WRONG_WIDTH);
        }

        $values = [];

        foreach ($header as $position => $column) {
            $cell = (string) $fields[$position];

            if (!Format::readable($cell)) {
                return self::refused($column, Import::NOT_READABLE);
            }

            if (SafeText::reversesReading($cell)) {
                return self::refused($column, Import::REVERSED);
            }

            $values[$column] = $cell;
        }

        $reading = Import::read($values, $rules['categories'], $rules['accounts'], Categories::DEFAULT_CODE);

        if ($reading['faults'] !== []) {
            return ['faults' => $reading['faults'], 'record' => null, 'match' => null];
        }

        return $this->matchOf($reading['record'], $rules, $seen);
    }

    /**
     * Il movimento a cui corrisponde una riga valida, oppure il motivo per cui non si scrive.
     *
     * @param array<string, mixed> $record
     * @param array{taken: array<string, array{id: int, version: int, total: int}>, existing: string, categories: array<string, string>, accounts: array<string, int>} $rules
     * @param array<string, bool> $seen
     * @return array{faults: list<array{column: string, reason: string}>, record: array<string, mixed>|null, match: array{id: int, version: int}|null}
     */
    private function matchOf(array $record, array $rules, array $seen): array
    {
        $key = Import::normalise((string) $record[Import::NAME]);

        if (isset($seen[$key])) {
            return self::refused(Import::NAME, Import::REPEATED);
        }

        $match = $rules['taken'][$key] ?? null;

        if ($match === null) {
            return ['faults' => [], 'record' => $record, 'match' => null];
        }

        if ($match['total'] > 1) {
            return self::refused(Import::NAME, Import::AMBIGUOUS);
        }

        if ($rules['existing'] === Import::REFUSE_EXISTING) {
            return self::refused(Import::NAME, Import::ALREADY_THERE);
        }

        return [
            'faults' => [],
            'record' => $record,
            'match' => ['id' => $match['id'], 'version' => $match['version']],
        ];
    }

    /**
     * L'esito di una riga rifiutata per un solo motivo.
     *
     * @return array{faults: list<array{column: string, reason: string}>, record: null, match: null}
     */
    private static function refused(string $column, string $reason): array
    {
        return [
            'faults' => [['column' => $column, 'reason' => $reason]],
            'record' => null,
            'match' => null,
        ];
    }

    /** Se una riga letta è fatta di sole celle vuote. */
    private function isBlank(array $fields): bool
    {
        foreach ($fields as $field) {
            if (trim((string) $field) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Il rapporto pronto da stampare.
     *
     * @param array<string, mixed> $reading
     * @param string $outcome
     * @return array<string, mixed>
     */
    private function reportOf(array $reading, string $outcome): array
    {
        $rows = $this->faultRows($reading['faults']);
        $preview = $this->previewRows($reading['preview']);

        return [
            'title' => $this->context->text('import.report.title'),
            'outcome' => $this->context->text('import.outcome.' . $outcome),
            'previewTitle' => $this->context->text('import.preview.title'),
            'previewCaption' => $this->context->plural('import.preview.caption', count($preview)),
            'previewColumns' => [
                $this->context->text('import.report.column.row'),
                $this->context->text('import.column.' . Import::NAME),
                $this->context->text('import.column.' . Import::AMOUNT),
                $this->context->text('import.preview.column.outcome'),
            ],
            'preview' => $preview,
        ] + $this->rejectedValues($reading) + $this->countValues($reading, $outcome) + [
            'faultsTitle' => $this->context->text('import.report.faults'),
            'faultsCaption' => $this->context->text('import.report.faults.caption'),
            'faultColumns' => [
                $this->context->text('import.report.column.row'),
                $this->context->text('import.report.column.field'),
                $this->context->text('import.report.column.reason'),
            ],
            'faults' => $rows,
            'hidden' => $reading['hidden'] === 0
                ? null
                : $this->context->plural('import.report.hidden', (int) $reading['hidden']),
        ];
    }

    /**
     * Le righe della tabella dei motivi, con le parole del catalogo.
     *
     * @param list<array{row: int, column: string, reason: string}> $faults
     * @return list<array{row: string, column: string, reason: string}>
     */
    private function faultRows(array $faults): array
    {
        $rows = [];

        foreach ($faults as $fault) {
            $rows[] = [
                'row' => (string) $fault['row'],
                'column' => $this->context->text(self::COLUMN_TEXT . $fault['column']),
                'reason' => $this->context->text(self::REASON_TEXT . $fault['reason']),
            ];
        }

        return $rows;
    }

    /**
     * Le righe dell'anteprima, con l'esito nelle parole del catalogo.
     *
     * @param list<array{row: int, name: string, amount: string, outcome: string}> $rows
     * @return list<array{row: string, name: string, amount: string, outcome: string}>
     */
    private function previewRows(array $rows): array
    {
        $preview = [];

        foreach ($rows as $row) {
            $preview[] = [
                'row' => (string) $row['row'],
                'name' => $row['name'],
                'amount' => $row['amount'],
                'outcome' => $this->context->text('import.preview.' . $row['outcome']),
            ];
        }

        return $preview;
    }

    /**
     * Le voci del file delle righe da correggere.
     *
     * @param array<string, mixed> $reading
     * @return array<string, mixed>
     */
    private function rejectedValues(array $reading): array
    {
        return [
            'rejectedLabel' => $this->context->plural('import.rejected.link', count($reading['rejected'])),
            'rejectedName' => $this->context->text(self::REJECTED_NAME, ['date' => CalendarDate::today($this->context->now())]) . self::EXTENSION,
            'rejectedFile' => $reading['rejected'] === [] ? null : $this->rejectedDocument($reading),
            'rejectedLeft' => count($reading['rejected']) < $reading['discarded']
                ? $this->context->plural('import.rejected.left', (int) $reading['discarded'] - count($reading['rejected']))
                : null,
        ];
    }

    /**
     * Le voci dei conteggi: separatore, righe aggiunte, riscritte e scartate.
     *
     * @param array<string, mixed> $reading
     * @return array<string, mixed>
     */
    private function countValues(array $reading, string $outcome): array
    {
        return [
            'separator' => $this->context->plural('import.report.separator', (int) $reading['read'], [
                'separator' => $this->context->text(
                    self::SEPARATOR_TEXT . $this->separatorName($reading['separator']),
                ),
            ]),
            'counts' => [
                ['label' => $this->context->text('import.count.added'), 'total' => (string) $reading['added']],
                ['label' => $this->context->text('import.count.updated'), 'total' => (string) $reading['updated']],
                ['label' => $this->context->text('import.count.discarded'), 'total' => (string) $reading['discarded']],
            ],
            'countsCaption' => $this->context->text(
                $outcome === 'applied' ? 'import.report.done' : 'import.report.would',
            ),
            'countColumns' => [
                $this->context->text('import.report.column.what'),
                $this->context->text('import.report.column.total'),
            ],
        ];
    }

    /**
     * Il file delle righe da correggere, con il motivo in coda.
     * Prima di ricaricarlo va tolta la colonna del motivo, o il confine la rifiuta.
     *
     * @param array<string, mixed> $reading
     */
    private function rejectedDocument(array $reading): string
    {
        $rows = [array_merge($reading['header'], [Import::REASON_COLUMN])];
        $width = count($reading['header']);

        foreach ($reading['rejected'] as $rejected) {
            $cells = [];

            for ($at = 0; $at < $width; $at++) {
                $cells[] = (string) ($rejected['cells'][$at] ?? '');
            }

            $motives = [];

            foreach ($rejected['reasons'] as $reason) {
                $motives[] = $this->context->text('import.rejected.reason', [
                    'column' => $this->context->text(self::COLUMN_TEXT . $reason['column']),
                    'reason' => $this->context->text(self::REASON_TEXT . $reason['reason']),
                ]);
            }

            $cells[] = implode(' ', $motives);
            $rows[] = $cells;
        }

        return Format::document($rows, Format::SPREADSHEET);
    }

    /** Il nome di un separatore nel catalogo. */
    private function separatorName(string $separator): string
    {
        return match ($separator) {
            ';' => 'semicolon',
            "\t" => 'tab',
            default => 'comma',
        };
    }

    /** Il rifiuto di un file illeggibile. Lascia la sua riga nel registro anche senza aver cambiato niente. */
    private function refuse(int $identity, string $reason, ?string $detail): Response
    {
        $this->context->events()->record(self::IMPORT_EVENT, EventLog::DENIED, $identity);
        $this->context->logger()->write(
            Logger::WARNING,
            self::IMPORT_EVENT,
            'denied',
            'File di importazione rifiutato: ' . $reason . '.',
            $identity,
        );

        $text = $this->context->text(self::REFUSAL_TEXT . $reason, [
            'number' => (string) Import::MAX_ROWS,
            'columns' => (string) $detail,
            'format' => (string) $detail,
        ]);

        return Response::html(Response::STATUS_UNPROCESSABLE_CONTENT, $this->page(null, $text));
    }

    /**
     * La pagina, con o senza rapporto.
     *
     * @param array<string, mixed>|null $report
     */
    private function page(?array $report, ?string $refusal): string
    {
        $last = $report === null ? $this->lastImport($this->identity()) : null;

        $this->context->streamHead();

        return Response::view(__DIR__ . '/../View/import.php', [
            'view' => $this->context->viewAttributes(),
            'operation' => Idempotency::newKey(),
            'operationField' => Idempotency::FIELD,
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('import.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('import.intro'),
            'last' => $last,
            'refusal' => $refusal,
            'report' => $report,
            'templateTitle' => $this->context->text('import.template.title'),
            'templateText' => $this->context->text('import.template.text'),
            'templateLabel' => $this->context->text('import.template.link'),
            'templatePath' => Routes::MOVEMENTS_TEMPLATE,
            'exportLabel' => $this->context->text('import.template.export'),
            'exportPath' => Routes::MOVEMENTS_CSV,
            'exportName' => $this->context->text(self::FILE_NAME, ['date' => CalendarDate::today($this->context->now())]) . self::EXTENSION,
            'shareLabel' => $this->context->text('share.file'),
            'columnsTitle' => $this->context->text('import.columns.title'),
            'columnsCaption' => $this->context->text('import.columns.caption'),
            'columnHeads' => [
                $this->context->text('import.columns.column.name'),
                $this->context->text('import.columns.column.rule'),
            ],
            'columns' => $this->columnRules(),
        ] + $this->formValues());
    }

    /**
     * Le colonne del file, con la regola di ciascuna.
     *
     * @return list<array{name: string, rule: string}>
     */
    private function columnRules(): array
    {
        $columns = [];

        foreach (Import::COLUMNS as $column) {
            $columns[] = [
                'name' => $column,
                'rule' => $this->context->text('import.rule.' . $column),
            ];
        }

        return $columns;
    }

    /**
     * I valori del modulo di caricamento.
     *
     * @return array<string, mixed>
     */
    private function formValues(): array
    {
        return [
            'formTitle' => $this->context->text('import.form.title'),
            'formText' => $this->context->text('import.form.text', [
                'number' => (string) Import::MAX_ROWS,
            ]),
            'fileLabel' => $this->context->text('import.form.file'),
            'fileHint' => $this->context->text('import.form.file_hint'),
            'drop' => [
                'hint' => $this->context->text('import.form.drop'),
                'ready' => $this->context->text('import.form.drop_ready'),
                'refused' => $this->context->text('import.form.drop_refused'),
                'taken' => $this->context->text('import.form.drop_taken'),
                'many' => $this->context->text('import.form.drop_many'),
                'folder' => $this->context->text('import.form.drop_folder'),
            ],
            'fileField' => self::FILE_FIELD,
            'sizeField' => self::SIZE_FIELD,
            'keepFile' => self::RUN_FIELD . '=' . Import::PREVIEW,
            'maxBytes' => Import::MAX_BYTES,
            'groups' => $this->groups(),
            'submitLabel' => $this->context->text('import.form.submit'),
            'submittingLabel' => $this->context->text('import.form.submitting'),
            'waitText' => $this->context->text('import.form.wait'),
            'actionPath' => Routes::MOVEMENTS_IMPORT,
            'backLabel' => $this->context->text('import.back'),
            'backPath' => Routes::MOVEMENTS,
            'token' => $this->context->csrfToken(),
            'tokenField' => Csrf::FIELD,
        ];
    }

    /** L'esito dell'ultima importazione di chi guarda, se recente: chi ha lasciato la pagina lo ritrova. */
    private function lastImport(int $identity): ?string
    {
        $elapsed = $this->context->events()->secondsSinceLast(self::IMPORT_EVENT, $identity);

        if ($elapsed === null || $elapsed >= self::LAST_IMPORT_SECONDS) {
            return null;
        }

        $now = $this->context->now();
        $moment = $now - $elapsed;
        $stamp = gmdate('Y-m-d H:i:s', $moment);

        return $this->context->text('import.last', [
            'when' => $this->context->text('import.when.at', [
                'elapsed' => $this->context->text('import.when.' . Elapsed::shapeOf($moment, $now), [
                    'number' => (string) Elapsed::countOf($moment, $now),
                ]),
                'instant' => $this->context->text('when.instant', [
                    'date' => Formatter::date($stamp) ?? $stamp,
                    'clock' => gmdate('H:i', $moment),
                ]),
            ]),
        ]);
    }

    /**
     * I tre gruppi di scelte, ciascuno con il valore meno distruttivo come partenza.
     *
     * @return list<array{field: string, legend: string, hint: string, options: list<array{value: string, label: string, chosen: bool}>}>
     */
    private function groups(): array
    {
        $declared = [
            self::RUN_FIELD => [Import::RUNS, Import::PREVIEW],
            self::EXISTING_FIELD => [Import::EXISTING_MODES, Import::REFUSE_EXISTING],
            self::INVALID_FIELD => [Import::INVALID_MODES, Import::ALL_OR_NOTHING],
        ];

        $groups = [];

        foreach ($declared as $field => [$values, $fallback]) {
            $chosen = $this->modeOf($field, $values, $fallback);
            $options = [];

            foreach ($values as $value) {
                $options[] = [
                    'value' => $value,
                    'label' => $this->context->text('import.' . $field . '.' . $value),
                    'chosen' => $value === $chosen,
                ];
            }

            $groups[] = [
                'field' => $field,
                'legend' => $this->context->text('import.' . $field . '.legend'),
                'hint' => $this->context->text('import.' . $field . '.hint'),
                'options' => $options,
            ];
        }

        return $groups;
    }

    /**
     * La scelta inviata, oppure quella di partenza. Un valore fuori elenco vale come assente.
     *
     * @param list<string> $allowed
     */
    private function modeOf(string $field, array $allowed, string $fallback): string
    {
        $value = $this->context->form($field);

        return $value !== null && in_array($value, $allowed, true) ? $value : $fallback;
    }

    /**
     * I codici di categoria con la fascia di ciascuno, letti una volta per richiesta.
     *
     * @return array<string, string>
     */
    private function categories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }

        $codes = [];

        foreach ((new Categories($this->context->database()))->listed() as $category) {
            $codes[$category['code']] = $category['bucket'];
        }

        return $this->categories = $codes;
    }

    /**
     * I conti di chi importa, per nome in minuscolo: il nome è l'unico modo per nominarli da un altro programma.
     *
     * @return array<string, int>
     */
    private function accounts(): array
    {
        if ($this->accounts !== null) {
            return $this->accounts;
        }

        $this->identity();
        $names = [];

        foreach ((new Accounts($this->context->database(), $this->membership()))->choices() as $account) {
            $names[Import::normalise($account['name'])] = $account['id'];
        }

        return $this->accounts = $names;
    }

    /** L'identità di chi chiede. Il controllo resta contro una rotta dichiarata male. */
    private function identity(): int
    {
        $identity = $this->context->identity();

        if ($identity === null) {
            throw new ForbiddenError('Tabella dei movimenti chiesta senza identità.');
        }

        return $identity;
    }

    /** Lo spazio e il ruolo di chi guarda. Senza appartenenza la schermata si ferma. */
    private function membership(): Membership
    {
        $membership = $this->context->membership();

        if ($membership === null) {
            throw new ForbiddenError('Importazione raggiunta senza appartenenza.');
        }

        return $membership;
    }
}
