<?php
declare(strict_types=1);

namespace Wf\View;

use RuntimeException;
use Throwable;

/**
 * I componenti condivisi dell'interfaccia, uno per file.
 *
 * Il nome passa dall'elenco dichiarato qui, quindi un valore esterno non fa includere niente. Il file
 * incluso vede solo $component e restituisce markup già codificato.
 */
final class Component
{
    /** Il riquadro con un titolo. */
    public const CARD = ComponentName::Card->value;

    /** La tabella con didascalia e intestazioni. */
    public const TABLE = ComponentName::Table->value;

    /** La fila di scelte sopra un elenco: filtri, ordinamento, colonne e righe. Ogni scelta è un collegamento. */
    public const FILTERS = ComponentName::Filters->value;

    /** I filtri in vigore, ciascuno con il comando che lo toglie. */
    public const APPLIED_FILTERS = ComponentName::AppliedFilters->value;

    /** Le viste salvate di un elenco e il modulo per salvarne una. */
    public const SAVED_VIEWS = ComponentName::SavedViews->value;

    /** L'elenco accanto alla scheda aperta, sugli schermi larghi. */
    public const COMPANION = ComponentName::Companion->value;

    /** Il conflitto di scrittura: per ogni campo il valore di adesso e quello inviato, con la scelta. */
    public const CONFLICT = ComponentName::Conflict->value;

    /** Un campo con etichetta, regola ed errore. */
    public const FIELD = ComponentName::Field->value;

    public const FORM = ComponentName::Form->value;

    /** La finestra di dialogo, che si chiude con Escape e restituisce il fuoco. */
    public const MODAL = ComponentName::Modal->value;

    /** Il messaggio che annuncia un esito. */
    public const TOAST = ComponentName::Toast->value;

    /** Lo stato vuoto, che spiega perché e che cosa fare. */
    public const EMPTY_STATE = ComponentName::EmptyState->value;

    /** Lo scheletro che tiene il posto del contenuto. */
    public const SKELETON = ComponentName::Skeleton->value;

    /** Il grafico di una serie, con gli stessi numeri in tabella. */
    public const CHART = ComponentName::Chart->value;

    /** La spiegazione di un termine, accanto al termine. */
    public const GLOSSARY = ComponentName::Glossary->value;

    /** Il comando che il ruolo non porta, con il nome di chi lo porta. */
    public const DENIED = ComponentName::Denied->value;

    /** Un consiglio per risparmiare, in fondo alla schermata che parla del suo argomento. */
    public const ADVICE = ComponentName::Advice->value;

    /** Oltre queste voci un selettore porta la ricerca al suo interno. */
    public const SEARCHABLE_ABOVE = 12;

    /** Oltre queste righe la tabella tiene ferma l'intestazione. */
    public const STICKY_HEAD_ABOVE = 12;

    /** La scala delle larghezze dei campi, in caratteri; una prova la confronta con il foglio. */
    public const FIELD_WIDTHS = [
        'code' => 8,
        'date' => 14,
        'number' => 24,
        'phrase' => 34,
    ];

    /** Le righe iniziali di un'area di testo; una prova la confronta con il foglio. */
    public const AREA_LINES = 4;

    /** Il suggerimento del tasto di invio sulle tastiere a schermo: avanti, poi invio sull'ultimo campo. */
    public const ENTER_NEXT = 'next';
    public const ENTER_LAST = 'send';

    /** I comandi in cui il tasto di invio fa altro, e che quindi non hanno suggerimento. */
    private const ENTER_MUTE = ['textarea', 'select', 'checkbox', 'file'];

    /** L'elenco dei componenti: uno che non compare qui non esiste. */
    public const NAMES = [
        self::CARD,
        self::TABLE,
        self::FILTERS,
        self::APPLIED_FILTERS,
        self::SAVED_VIEWS,
        self::COMPANION,
        self::CONFLICT,
        self::FIELD,
        self::FORM,
        self::MODAL,
        self::TOAST,
        self::EMPTY_STATE,
        self::DENIED,
        self::SKELETON,
        self::CHART,
        self::GLOSSARY,
        self::ADVICE,
    ];

    /** I toni del messaggio di esito. */
    public const TONE_SUCCESS = 'success';

    public const TONE_DANGER = 'danger';

    public const TONE_WARNING = 'warning';

    public const TONE_INFO = 'info';

    /** Le righe massime di uno scheletro. */
    public const SKELETON_MAX_ROWS = 8;

    /**
     * Rende un componente e restituisce il markup già codificato.
     *
     * @param array<string, mixed> $data
     * @throws RuntimeException se il nome non è dichiarato
     */
    public static function render(string $name, array $data): string
    {
        if (!in_array($name, self::NAMES, true)) {
            throw new RuntimeException('Componente non dichiarato: ' . $name . '.');
        }

        $run = static function (string $file, array $component): string {
            ob_start();

            try {
                require $file;
            } catch (Throwable $error) {
                ob_end_clean();

                throw $error;
            }

            return (string) ob_get_clean();
        };

        return $run(__DIR__ . '/partials/' . $name . '.php', $data);
    }

    /**
     * Il gradino della scala adatto al contenuto, oppure null per la riga intera.
     *
     * @param int $expected i caratteri attesi
     */
    public static function fieldWidth(int $expected): ?string
    {
        foreach (self::FIELD_WIDTHS as $step => $budget) {
            if ($expected <= $budget) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Rende i campi di un modulo, con il suggerimento del tasto di invio e il segno dei facoltativi.
     *
     * @param list<array{0: string, 1: array<string, mixed>}> $components nome e dati di ciascuno
     * @param string $optional la parola che segna un campo facoltativo
     */
    public static function fields(array $components, string $optional): string
    {
        $last = null;
        $marks = false;

        foreach ($components as $position => [$name, $data]) {
            if ($name !== self::FIELD) {
                continue;
            }

            $marks = $marks || ($data['required'] ?? false) === true;

            if (in_array($data['type'] ?? '', self::ENTER_MUTE, true)) {
                continue;
            }

            $last = $position;
        }

        foreach ($components as $position => [$name, $data]) {
            if ($name !== self::FIELD) {
                continue;
            }

            if ($marks && ($data['required'] ?? false) !== true) {
                $components[$position][1]['optional'] = $optional;
            }

            if (in_array($data['type'] ?? '', self::ENTER_MUTE, true)) {
                continue;
            }

            if (($data['enterkeyhint'] ?? null) !== null) {
                continue;
            }

            $components[$position][1]['enterkeyhint'] = $position === $last ? self::ENTER_LAST : self::ENTER_NEXT;
        }

        return self::sequence($components);
    }

    /**
     * Rende più componenti in fila e ne concatena il markup.
     *
     * @param list<array{0: string, 1: array<string, mixed>}> $components nome e dati di ciascuno
     */
    public static function sequence(array $components): string
    {
        $markup = '';

        foreach ($components as [$name, $data]) {
            $markup .= self::render($name, $data);
        }

        return $markup;
    }

    /**
     * Una tabella già resa, riscritta perché si legga per righe come nel sistema visivo: sotto i 520 px
     * diventa a schede. Cambiano solo classi e contenitori, mai il testo.
     */
    public static function readByRow(string $markup, bool $comparison): string
    {
        $markup = str_replace(
            ['class="wf-table wf-table--numeric k-ge-tab-num', 'class="wf-table__grid k-tab"'],
            ['class="wf-table', 'class="wf-table__grid k-tab k-tab-carte k-ge-tabella"'],
            $markup,
        );
        $markup = str_replace(
            ['class="wf-table__grid k-tab k-tab-carte k-ge-tabella"', ' class="k-dx k-su"', ' class="k-dx"'],
            [$comparison ? 'class="wf-table__grid k-tab k-tab-carte k-ge-tabella k-ge-confronto"' : 'class="wf-table__grid k-tab k-tab-carte k-ge-tabella"', '', ''],
            $markup,
        );
        $figure = $comparison
            ? '/^[+\-\x{2212}]?[0-9][0-9.,]*(?:[\x{00A0} ]?%|[\x{00A0} ][A-Z]{3})$/u'
            : '/^[+\-\x{2212}]?[0-9][0-9.,]*[\x{00A0} ][A-Z]{3}$/u';

        return (string) preg_replace_callback(
            '#<span class="k-num">(.*?)</span>#u',
            static fn (array $match): string => preg_match($figure, $match[1]) === 1 ? $match[0] : $match[1],
            $markup,
        );
    }
}
