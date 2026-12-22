<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Http\Invitation;
use Wf\Security\FormGate;
use Wf\Security\Password;
use Wf\Security\Token;
use Wf\Security\Validator;

/**
 * L'accettazione di un invito. L'indirizzo viene dall'invito e non è un campo.
 */

return [
    'form' => [
        Validator::QUERY => [
            Routes::TOKEN => ['type' => Validator::PATTERN, 'shape' => Token::SHAPE],
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'accept' => [
        Validator::FORM => [
            Routes::TOKEN => ['type' => Validator::PATTERN, 'shape' => Token::SHAPE],
            Invitation::NAME_FIELD => [
                'type' => Validator::TEXT,
                'max' => Invitation::NAME_MAX,
                'autocomplete' => 'name',
            ],
            Invitation::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'new-password',
            ],
            Invitation::CONSENT_FIELD => [
                'type' => Validator::CHOICE,
                'values' => [Invitation::CONSENT_VALUE],
            ],
            FormGate::DECOY_FIELD => ['type' => Validator::DECOY],
            FormGate::STAMP_FIELD => ['type' => Validator::PATTERN, 'shape' => FormGate::STAMP_SHAPE],
        ],
    ],
];
