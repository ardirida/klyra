<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\Page;
use Wf\Data\PublicId;
use Wf\Data\Repository;
use Wf\Data\Version;
use Wf\Domain\Money;
use Wf\Domain\Scenario;
use Wf\Http\Scenarios;
use Wf\View\Conflict;

/**
 * Gli scenari, cioè le variazioni da provare sopra i dati veri.
 */

$plan = [Scenarios::NAME_FIELD => ['type' => Validator::TEXT, 'max' => Scenarios::NAME_MAX]];

foreach (Scenario::SHIFTS as $shift) {
    $plan[$shift] = ['type' => Validator::DECIMAL, 'max' => Money::MAX_LENGTH];
}

$named = [
    Scenarios::IDENTIFIER_FIELD => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE],
    Version::FIELD => ['type' => Validator::PATTERN, 'shape' => Version::SHAPE, 'max' => Version::DIGITS],
];

$cursor = [Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE]];
$target = [Routes::TARGET => ['type' => Validator::PATTERN, 'shape' => Repository::IDENTIFIER_SHAPE]];
/*
 * L'esito di un invio e la riga che una cancellazione offre di riportare indietro.
 */
$outcome = [
    Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
    Routes::UNDO => ['type' => Validator::PATTERN, 'shape' => PublicId::SHAPE, 'max' => PublicId::LENGTH],
];

$side = [
    'type' => Validator::PATTERN,
    'shape' => Repository::IDENTIFIER_SHAPE,
    'values' => [Routes::BASE_SIDE],
];

return [
    'index' => [Validator::QUERY => $cursor + $outcome],
    'show' => [Validator::QUERY => $target + $outcome],
    'compare' => [
        Validator::QUERY => $target + [Routes::FIRST_SIDE => $side, Routes::SECOND_SIDE => $side],
    ],
    'create' => [Validator::QUERY => $cursor + $target, Validator::FORM => $plan],
    // Le scelte che risolvono un conflitto, una per campo.
    'save' => [Validator::QUERY => $cursor + $target, Validator::FORM => $plan + $named + Conflict::schema($plan)],
    'remove' => [Validator::FORM => $named],
];
