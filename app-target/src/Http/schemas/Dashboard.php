<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Http\Dashboard;
use Wf\Security\Validator;

/**
 * Il quadro riceve due scelte chiuse: gli anni della proiezione e la finestra delle variazioni.
 */

return [
    'show' => [
        Validator::QUERY => [
            Dashboard::PROJECTION_SPAN => [
                'type' => Validator::CHOICE,
                'values' => array_map(strval(...), Dashboard::PROJECTION_SPANS),
            ],
            Dashboard::PERIOD => [
                'type' => Validator::CHOICE,
                'values' => \Wf\Domain\Variation::PERIODS,
            ],
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
];
