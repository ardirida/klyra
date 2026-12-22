<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\Goals as GoalStore;
use Wf\Data\Page;
use Wf\Data\PublicId;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Domain\CalendarDate;
use Wf\Domain\Money;
use Wf\Http\Goals;
use Wf\View\Conflict;

/**
 * Gli obiettivi: quanto serve, per quando, su quale conto. Il conto può restare vuoto.
 */

$plan = [
    Goals::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Goals::NAME_MAX],
    Goals::AMOUNT_FIELD => ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH],
    Goals::ACCOUNT_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Goals::DUE_FIELD => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
];

$named = [
    Goals::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
];

// Il filtro lo porta anche la scheda di una riga, il segnalibro no.
$pair = [
    Routes::FILTER => [
        'type' => Validator::CHOICE,
        'values' => [Routes::FILTER_REACHED, Routes::FILTER_ABANDONED],
    ],
];

$list = $pair + [Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE]];

/*
 * L'esito di un invio e la riga che una cancellazione offre di riportare indietro.
 */
$outcome = [
    Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
    Routes::UNDO => ['type' => Validator::PATTERN, 'shape' => PublicId::SHAPE, 'max' => PublicId::LENGTH],
];

return [
    'index' => [Validator::QUERY => $list + $outcome],
    'show' => [Validator::QUERY => $pair + $outcome],
    'create' => [Validator::QUERY => $list, Validator::FORM => $plan],
    // Le scelte che risolvono un conflitto, una per campo.
    'save' => [Validator::FORM => $plan + $named + Conflict::schema($plan)],
    'state' => [
        Validator::FORM => $named + [
            Goals::STATE_FIELD => ['type' => Validator::CHOICE, 'values' => GoalStore::STATUSES],
        ],
    ],
    'remove' => [Validator::FORM => $named],
];
