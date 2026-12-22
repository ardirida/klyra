<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Core\Sort;
use Wf\Http\ListView;
use Wf\Security\Validator;
use Wf\Http\SavedViewForms;
use Wf\Domain\SavedView;
use Wf\Data\Categories;
use Wf\Data\Page;
use Wf\Data\PublicId;
use Wf\Data\Recurring as RecurringStore;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Domain\CalendarDate;
use Wf\Domain\Frequency;
use Wf\Domain\Label;
use Wf\Domain\Money;
use Wf\Domain\Movement;
use Wf\Http\Recurring;
use Wf\View\AfterSave;
use Wf\View\Conflict;

/**
 * I movimenti ricorrenti e i gesti che li cambiano, uno schema per gesto.
 */

$plan = [
    Recurring::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Recurring::NAME_MAX],
    Recurring::AMOUNT_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Recurring::FROM_FIELD => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
    Recurring::FREQUENCY_FIELD => ['type' => Validator::CHOICE, 'values' => Frequency::CHOICES],
    Recurring::DAY_FIELD => ['type' => Validator::NUMBER, 'max' => Recurring::DAY_DIGITS],
    Recurring::MONTH_FIELD => [
        'type' => Validator::CHOICE,
        'values' => array_map(strval(...), range(Frequency::FIRST_MONTH, Frequency::LAST_MONTH)),
    ],
    Recurring::CATEGORY_FIELD => ['type' => Validator::TEXT, 'max' => Categories::CODE_MAX],
    Recurring::NECESSITY_FIELD => ['type' => Validator::CHOICE, 'values' => Movement::NECESSITIES],
    Recurring::ACCOUNT_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Recurring::START_FIELD => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
    Recurring::END_FIELD => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
    Recurring::NOTES_FIELD => ['type' => Validator::BLOCK, 'max' => Recurring::NOTES_MAX],

    // Le etichette arrivano come testo: chi ne scrive una nuova la crea.
    Recurring::LABELS_FIELD => [
        'type' => Validator::TEXT,
        'max' => Label::fieldMax(),
    ],
];

$named = [
    Recurring::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
];

/**
 * Le chiavi con cui i due gesti immediati rispondono alla pagina, che le legge per nome.
 */
$applied = ['status', 'version', 'next', 'done', 'shown', 'operation'];

$cursor = [Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE]];
/*
 * L'esito di un invio e la riga che una cancellazione offre di riportare indietro.
 */
$outcome = [
    Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
    Routes::UNDO => ['type' => Validator::PATTERN, 'shape' => PublicId::SHAPE, 'max' => PublicId::LENGTH],
];

// La vista dell'elenco: la porta anche la scheda di una riga.
$pair = [
    Routes::DIRECTION => ['type' => Validator::CHOICE, 'values' => [Routes::DIRECTION_INCOMING]],
    Routes::FILTER => ['type' => Validator::CHOICE, 'values' => [Routes::FILTER_PAUSED]],

    // L'etichetta del filtro, con il limite di un'etichetta sola.
    Routes::LABEL => ['type' => Validator::TEXT, 'max' => Label::NAME_MAX],

    // Ordinamento, righe e colonne: qui si controlla la forma, i nomi li controlla chi legge i dati.
    Routes::SORT => ['type' => Validator::PATTERN, 'shape' => Sort::SHAPE, 'max' => 48],
    Routes::ROWS => ['type' => Validator::CHOICE, 'values' => array_map(strval(...), ListView::ROW_CHOICES)],
    Routes::COLUMNS => ['type' => Validator::PATTERN, 'shape' => ListView::COLUMNS_SHAPE, 'max' => 64],
];

$list = $cursor + $pair;

// L'uscita dopo il salvataggio, scelta dal pulsante premuto.
$after = [AfterSave::FIELD => ['type' => Validator::CHOICE, 'values' => AfterSave::CHOICES]];

// La vista da salvare o togliere, nella forma che l'elenco compone.
$view = [
    SavedViewForms::QUERY_FIELD => ['type' => Validator::PATTERN, 'shape' => SavedView::QUERY_SHAPE, 'max' => SavedView::QUERY_MAX],
];

return [
    'index' => [
        Validator::QUERY => $list + $outcome + [
            // Il movimento da cui il modulo nasce già compilato.
            Routes::COPY => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
        ],
    ],
    'show' => [Validator::QUERY => $cursor + $pair + $outcome],
    'create' => [
        Validator::QUERY => $list,
        Validator::FORM => $plan + $after + [
            Recurring::DIRECTION_FIELD => ['type' => Validator::CHOICE, 'values' => Movement::DIRECTIONS],

            // Il movimento simile già mostrato, solo al secondo invio.
            Recurring::TWIN_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Repository::IDENTIFIER_SHAPE,
            ],

            // La risposta già data alla domanda sullo stipendio.
            Recurring::SALARY_FIELD => ['type' => Validator::CHOICE, 'values' => [Recurring::SALARY_ASKED]],
        ],
    ],
    // Le scelte che risolvono un conflitto, una per campo.
    'save' => [Validator::QUERY => $cursor, Validator::FORM => $plan + $named + $after + Conflict::schema($plan)],
    'state' => [
        Validator::FORM => $named + [
            Recurring::STATE_FIELD => ['type' => Validator::CHOICE, 'values' => RecurringStore::STATUSES],
        ],
        Validator::REPLY => $applied,
    ],
    'necessity' => [
        Validator::FORM => $named + [
            Recurring::NECESSITY_FIELD => ['type' => Validator::CHOICE, 'values' => Movement::NECESSITIES],
        ],
        Validator::REPLY => $applied,
    ],
    'revert' => [
        Validator::FORM => $named + [
            Recurring::ENTRY_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
            Recurring::FROM_FIELD => $plan[Recurring::FROM_FIELD],
        ],
    ],
    'remove' => [Validator::FORM => $named],
    'salaryAnswer' => [Validator::FORM => $named],
    'saveView' => [Validator::FORM => $view + [
        SavedViewForms::NAME_FIELD => ['type' => Validator::TEXT, 'max' => SavedView::NAME_MAX],
    ]],
    'forgetView' => [Validator::FORM => $view + [
        SavedViewForms::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    ]],
];
