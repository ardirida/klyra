<?php
declare(strict_types=1);

namespace Wf\Domain;

/**
 * Le regole con cui una riga scritta altrove diventa, o non diventa, un movimento.
 *
 * Non si indovina mai: un valore illeggibile dà un motivo con colonna e riga. Pura.
 */
final class Import
{
    /** Il nome. Obbligatorio. */
    public const NAME = ImportColumn::Name->value;

    /** L'importo di ogni volta. Obbligatorio. */
    public const AMOUNT = ImportColumn::Amount->value;

    /** Se esce o se entra. */
    public const DIRECTION = ImportColumn::Direction->value;

    /** Ogni quanto torna. */
    public const FREQUENCY = ImportColumn::Frequency->value;

    /** Il giorno del mese. */
    public const CHARGE_DAY = ImportColumn::ChargeDay->value;

    /** Il mese, per quello che torna una volta all'anno. */
    public const CHARGE_MONTH = ImportColumn::ChargeMonth->value;

    /** La categoria. */
    public const CATEGORY = ImportColumn::Category->value;

    /** Se si può togliere. */
    public const ESSENTIAL = ImportColumn::Essential->value;

    /** Il conto. */
    public const ACCOUNT = ImportColumn::Account->value;

    /** Da quando vale, e fino a quando. */
    public const STARTS_ON = ImportColumn::StartsOn->value;
    public const ENDS_ON = ImportColumn::EndsOn->value;

    /**
     * Le colonne nell'ordine del file generato; quelle caricate valgono per intestazione.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        self::NAME,
        self::AMOUNT,
        self::DIRECTION,
        self::FREQUENCY,
        self::CHARGE_DAY,
        self::CHARGE_MONTH,
        self::CATEGORY,
        self::ESSENTIAL,
        self::ACCOUNT,
        self::STARTS_ON,
        self::ENDS_ON,
    ];

    /**
     * Le colonne obbligatorie: nome e importo.
     *
     * @var list<string>
     */
    public const REQUIRED = [self::NAME, self::AMOUNT];

    /**
     * La riga di esempio del modello vuoto.
     *
     * @var list<string>
     */
    public const EXAMPLE = [
        '',
        '750,00',
        'out',
        'monthly',
        '5',
        '',
        'home',
        'needed',
        '',
        '2026-01-01',
        '',
    ];

    /** Righe massime: ventimila. */
    public const MAX_ROWS = 20000;

    /** Byte massimi: due mebibyte, controllati prima di aprire il file. */
    public const MAX_BYTES = 2097152;

    /** Byte massimi per riga. */
    public const MAX_ROW_BYTES = 4096;

    /** Celle massime per riga. */
    public const MAX_ROW_CELLS = self::MAX_FIELDS * 4;

    /** Motivi massimi nel rapporto: cento. */
    public const MAX_FAULTS = 100;

    /** Righe interpretate mostrate prima dei conteggi: cinque. */
    public const PREVIEW_ROWS = 5;

    /** Righe scartate massime nel file del rapporto: mille. */
    public const MAX_REJECTED = 1000;

    /** La colonna aggiunta al file delle righe scartate. */
    public const REASON_COLUMN = 'reason';

    /** Colonne massime di una riga. */
    public const MAX_FIELDS = 64;

    /** Lunghezza massima del nome di una spesa. */
    public const NAME_MAX = 150;

    /** Lunghezza massima del nome di un conto. */
    public const ACCOUNT_MAX = 120;

    /** L'importo massimo, lo stesso del modulo. */
    public const AMOUNT_MAX = 100000000000;

    /** I motivi per cui una cella non si accetta; le frasi stanno nel catalogo. */
    public const REQUIRED_FAULT = ImportFault::RequiredFault->value;
    public const TOO_LONG = ImportFault::TooLong->value;
    public const NOT_TEXT = ImportFault::NotText->value;
    public const NOT_AMOUNT = ImportFault::NotAmount->value;
    public const NOT_POSITIVE = ImportFault::NotPositive->value;
    public const TOO_BIG = ImportFault::TooBig->value;
    public const UNKNOWN_DIRECTION = ImportFault::UnknownDirection->value;
    public const UNKNOWN_FREQUENCY = ImportFault::UnknownFrequency->value;
    public const BAD_DAY = ImportFault::BadDay->value;
    public const BAD_MONTH = ImportFault::BadMonth->value;
    public const MONTH_ON_MONTHLY = ImportFault::MonthOnMonthly->value;
    public const UNKNOWN_CATEGORY = ImportFault::UnknownCategory->value;
    public const UNKNOWN_ESSENTIAL = ImportFault::UnknownEssential->value;
    public const UNKNOWN_ACCOUNT = ImportFault::UnknownAccount->value;
    public const NOT_DATE = ImportFault::NotDate->value;
    public const OUT_OF_ORDER = ImportFault::OutOfOrder->value;
    public const REPEATED = ImportFault::Repeated->value;
    public const ALREADY_THERE = ImportFault::AlreadyThere->value;
    public const AMBIGUOUS = ImportFault::Ambiguous->value;
    public const WRONG_WIDTH = ImportFault::WrongWidth->value;
    public const NOT_READABLE = ImportFault::NotReadable->value;
    public const OVER_QUOTA = ImportFault::OverQuota->value;
    public const REVERSED = ImportFault::Reversed->value;

    /** I due modi di trattare una riga con un nome che esiste già. */
    public const REFUSE_EXISTING = ImportExisting::RefuseExisting->value;
    public const UPDATE_EXISTING = ImportExisting::UpdateExisting->value;

    /** @var list<string> */
    public const EXISTING_MODES = [self::REFUSE_EXISTING, self::UPDATE_EXISTING];

    /** I due modi di trattare un file con righe non valide. */
    public const ALL_OR_NOTHING = ImportInvalid::AllOrNothing->value;
    public const VALID_ONLY = ImportInvalid::ValidOnly->value;

    /** @var list<string> */
    public const INVALID_MODES = [self::ALL_OR_NOTHING, self::VALID_ONLY];

    /** I due modi di eseguire: provare o fare. */
    public const PREVIEW = ImportRun::Preview->value;
    public const APPLY = ImportRun::Apply->value;

    /** @var list<string> */
    public const RUNS = [self::PREVIEW, self::APPLY];

    /** Che cosa succede a una riga. */
    public const ADDED = ImportOutcome::Added->value;
    public const UPDATED = ImportOutcome::Updated->value;
    public const DISCARDED = ImportOutcome::Discarded->value;

    /** I motivi che riguardano l'intestazione. */
    public const MISSING_COLUMNS = ImportHeaderFault::MissingColumns->value;
    public const UNKNOWN_COLUMNS = ImportHeaderFault::UnknownColumns->value;

    /**
     * Che cosa non va nell'intestazione: colonne obbligatorie mancanti e colonne sconosciute.
     *
     * @param list<string> $header
     * @return array{missing: list<string>, unknown: list<string>}
     */
    public static function headerFaults(array $header): array
    {
        $seen = array_map(self::normalise(...), $header);

        return [
            'missing' => array_values(array_diff(self::REQUIRED, $seen)),
            'unknown' => array_values(array_filter(
                array_unique($seen),
                static fn (string $column): bool => !in_array($column, self::COLUMNS, true),
            )),
        ];
    }

    /** Il nome di una colonna senza maiuscole e spazi ai lati. */
    public static function normalise(string $column): string
    {
        return mb_strtolower(trim($column), 'UTF-8');
    }

    /**
     * La riga letta: i valori pronti, o i motivi per cui non lo sono.
     *
     * @param array<string, string> $values     colonna verso il valore della cella
     * @param array<string, string|bool> $categories i codici di categoria, con la fascia quando è nota
     * @param array<string, int>    $accounts   nome del conto in minuscolo verso identificativo
     * @param string                $fallback   la categoria di chi non ne dichiara una
     * @return array{faults: list<array{column: string, reason: string}>, record: array<string, mixed>|null}
     */
    public static function read(array $values, array $categories, array $accounts, string $fallback): array
    {
        $faults = [];
        $record = [];

        self::readName($values, $faults, $record);
        self::readAmount($values, $faults, $record);
        self::readSchedule($values, $faults, $record);
        self::readClassification($values, $categories, $fallback, $faults, $record);
        self::readAccount($values, $accounts, $faults, $record);
        self::readPeriod($values, $faults, $record);

        return [
            'faults' => $faults,
            'record' => $faults === [] ? $record : null,
        ];
    }

    /**
     * Il nome: obbligatorio, pulito, entro la lunghezza.
     *
     * @param array<string, string>                        $values
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readName(array $values, array &$faults, array &$record): void
    {
        $name = trim($values[self::NAME] ?? '');

        if ($name === '') {
            $faults[] = self::fault(self::NAME, self::REQUIRED_FAULT);
        } elseif (!SafeText::isClean($name)) {
            $faults[] = self::fault(self::NAME, self::NOT_TEXT);
        } elseif (SafeText::length($name) > self::NAME_MAX) {
            $faults[] = self::fault(self::NAME, self::TOO_LONG);
        } else {
            $record[self::NAME] = $name;
        }
    }

    /**
     * L'importo: obbligatorio, positivo, entro il tetto.
     *
     * @param array<string, string>                        $values
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readAmount(array $values, array &$faults, array &$record): void
    {
        $written = trim($values[self::AMOUNT] ?? '');
        $amount = $written === '' ? null : Money::parse($written);

        if ($written === '') {
            $faults[] = self::fault(self::AMOUNT, self::REQUIRED_FAULT);
        } elseif ($amount === null) {
            $faults[] = self::fault(self::AMOUNT, self::NOT_AMOUNT);
        } elseif ($amount <= 0) {
            $faults[] = self::fault(self::AMOUNT, self::NOT_POSITIVE);
        } elseif ($amount > self::AMOUNT_MAX) {
            $faults[] = self::fault(self::AMOUNT, self::TOO_BIG);
        } else {
            $record[self::AMOUNT] = $amount;
        }
    }

    /**
     * Verso, frequenza, giorno e mese dell'addebito.
     *
     * @param array<string, string>                        $values
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readSchedule(array $values, array &$faults, array &$record): void
    {
        $direction = self::choice($values, self::DIRECTION, Movement::OUTGOING);

        if (!in_array($direction, Movement::DIRECTIONS, true)) {
            $faults[] = self::fault(self::DIRECTION, self::UNKNOWN_DIRECTION);
        } else {
            $record[self::DIRECTION] = $direction;
        }

        $frequency = self::choice($values, self::FREQUENCY, Frequency::MONTHLY);

        if (!Frequency::known($frequency)) {
            $faults[] = self::fault(self::FREQUENCY, self::UNKNOWN_FREQUENCY);
        } else {
            $record[self::FREQUENCY] = $frequency;
        }

        $day = trim($values[self::CHARGE_DAY] ?? '');

        if ($day === '') {
            $record[self::CHARGE_DAY] = null;
        } elseif (!self::isWhole($day) || !Frequency::validDay((int) $day)) {
            $faults[] = self::fault(self::CHARGE_DAY, self::BAD_DAY);
        } else {
            $record[self::CHARGE_DAY] = (int) $day;
        }

        $month = trim($values[self::CHARGE_MONTH] ?? '');

        if ($month === '') {
            $record[self::CHARGE_MONTH] = null;
        } elseif (!Frequency::needsMonth($frequency)) {
            $faults[] = self::fault(self::CHARGE_MONTH, self::MONTH_ON_MONTHLY);
        } elseif (!self::isWhole($month) || !Frequency::validMonth((int) $month)) {
            $faults[] = self::fault(self::CHARGE_MONTH, self::BAD_MONTH);
        } else {
            $record[self::CHARGE_MONTH] = (int) $month;
        }
    }

    /**
     * La categoria e se la spesa è essenziale.
     *
     * @param array<string, string>                        $values
     * @param array<string, string|bool>                   $categories
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readClassification(
        array $values,
        array $categories,
        string $fallback,
        array &$faults,
        array &$record,
    ): void {
        $category = self::choice($values, self::CATEGORY, $fallback);

        if (!isset($categories[$category])) {
            $faults[] = self::fault(self::CATEGORY, self::UNKNOWN_CATEGORY);
        } else {
            $record[self::CATEGORY] = $category;
        }

        $essential = self::choice($values, self::ESSENTIAL, ($categories[$category] ?? null) === Budget::NEEDS ? Movement::NEEDED : Movement::OPTIONAL);
        $flag = Movement::flagOf($essential);

        if ($flag === null) {
            $faults[] = self::fault(self::ESSENTIAL, self::UNKNOWN_ESSENTIAL);
        } else {
            $record[self::ESSENTIAL] = $flag;
        }
    }

    /**
     * Il conto, facoltativo, fra quelli che esistono.
     *
     * @param array<string, string>                        $values
     * @param array<string, int>                           $accounts
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readAccount(array $values, array $accounts, array &$faults, array &$record): void
    {
        $account = trim($values[self::ACCOUNT] ?? '');

        if ($account === '') {
            $record[self::ACCOUNT] = null;
        } elseif (SafeText::length($account) > self::ACCOUNT_MAX) {
            $faults[] = self::fault(self::ACCOUNT, self::TOO_LONG);
        } elseif (!isset($accounts[self::normalise($account)])) {
            $faults[] = self::fault(self::ACCOUNT, self::UNKNOWN_ACCOUNT);
        } else {
            $record[self::ACCOUNT] = $accounts[self::normalise($account)];
        }
    }

    /**
     * Le date di inizio e di fine, facoltative, e il loro ordine.
     *
     * @param array<string, string>                        $values
     * @param list<array{column: string, reason: string}> $faults
     * @param array<string, mixed>                         $record
     */
    private static function readPeriod(array $values, array &$faults, array &$record): void
    {
        $start = trim($values[self::STARTS_ON] ?? '');
        $end = trim($values[self::ENDS_ON] ?? '');

        foreach ([self::STARTS_ON => $start, self::ENDS_ON => $end] as $column => $written) {
            if ($written === '') {
                $record[$column] = null;

                continue;
            }

            if (!CalendarDate::valid($written)) {
                $faults[] = self::fault($column, self::NOT_DATE);

                continue;
            }

            $record[$column] = $written;
        }

        if (
            ($record[self::STARTS_ON] ?? null) !== null
            && ($record[self::ENDS_ON] ?? null) !== null
            && !CalendarDate::notAfter($start, $end)
        ) {
            $faults[] = self::fault(self::ENDS_ON, self::OUT_OF_ORDER);
        }
    }

    /**
     * Il valore di una colonna a scelta chiusa, o quello dichiarato per la cella vuota.
     *
     * @param array<string, string> $values
     */
    private static function choice(array $values, string $column, string $fallback): string
    {
        $written = self::normalise($values[$column] ?? '');

        return $written === '' ? $fallback : $written;
    }

    /** Se un testo è fatto di sole cifre. */
    private static function isWhole(string $written): bool
    {
        return preg_match('/^[0-9]{1,3}$/', $written) === 1;
    }

    /**
     * Un errore di importazione: in quale colonna e perché.
     *
     * @return array{column: string, reason: string}
     */
    private static function fault(string $column, string $reason): array
    {
        return ['column' => $column, 'reason' => $reason];
    }
}
