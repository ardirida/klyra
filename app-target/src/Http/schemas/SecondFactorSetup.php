<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\SecondFactorSetup;
use Wf\Security\Password;
use Wf\Security\Totp;

/**
 * Attivazione, conferma e rimozione del secondo fattore. La rimozione chiede la password.
 */

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'propose' => [
        Validator::FORM => [
            SecondFactorSetup::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
        ],
    ],
    'arm' => [
        Validator::FORM => [
            SecondFactorSetup::CODE_FIELD => ['type' => Validator::CODE, 'max' => Totp::DIGITS],
            SecondFactorSetup::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
        ],
    ],
    'disarm' => [
        Validator::FORM => [
            SecondFactorSetup::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
        ],
    ],
];
