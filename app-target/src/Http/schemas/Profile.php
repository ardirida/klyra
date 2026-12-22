<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Profile;
use Wf\Security\Password;

/**
 * Il cambio di password: la password attuale, quella nuova e la scelta sulle chiavi dell'API.
 */

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'password' => [
        Validator::FORM => [
            Profile::CURRENT_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
            Profile::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'new-password',
            ],
            Profile::KEYS_FIELD => ['type' => Validator::CHOICE, 'values' => [Profile::KEYS_ON]],
        ],
    ],
];
