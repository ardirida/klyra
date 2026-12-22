<?php
declare(strict_types=1);

use Wf\Security\Validator;
use Wf\View\Conditions;
use Wf\View\Preferences;

/**
 * La libreria dei componenti: larghezza, tema ed effetti, tutte scelte chiuse.
 */

return [
    'show' => [
        Validator::QUERY => [
            Conditions::WIDTH => ['type' => Validator::CHOICE, 'values' => array_merge([Conditions::WIDTH_WINDOW], Conditions::widths())],
            Preferences::THEME => ['type' => Validator::CHOICE, 'values' => Preferences::VALUES[Preferences::THEME]],
            Preferences::EFFECTS => ['type' => Validator::CHOICE, 'values' => Preferences::VALUES[Preferences::EFFECTS]],
        ],
    ],
];
