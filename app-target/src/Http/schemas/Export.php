<?php
declare(strict_types=1);

use Wf\Http\Consent;
use Wf\Security\Password;
use Wf\Security\Validator;

/**
 * L'esportazione di tutti i dati: si chiedono solo la password e il nome dello spazio.
 */

return [
    'download' => [
        Validator::FORM => [
            Consent::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
            Consent::CONFIRM_FIELD => ['type' => Validator::TEXT, 'max' => Consent::CONFIRM_MAX],
        ],
    ],
];
