<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Registration;
use Wf\Security\Authentication;
use Wf\Security\FormGate;
use Wf\Security\ProofOfWork;
use Wf\Security\Password;

/**
 * La registrazione, con il campo esca e il marcatore temporale firmato della difesa del modulo.
 */

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'submit' => [
        Validator::FORM => [
            Registration::NAME_FIELD => [
                'type' => Validator::TEXT,
                'max' => Registration::NAME_MAX,
                'autocomplete' => 'name',
            ],
            Registration::EMAIL_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'username',
            ],
            Registration::EMAIL_CONFIRM_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'off',
            ],
            Registration::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'new-password',
            ],
            Registration::CONSENT_FIELD => [
                'type' => Validator::CHOICE,
                'values' => [Registration::CONSENT_VALUE],
            ],
            Registration::AGE_FIELD => [
                'type' => Validator::CHOICE,
                'values' => [Registration::AGE_VALUE],
            ],
            FormGate::DECOY_FIELD => ['type' => Validator::DECOY],
            FormGate::STAMP_FIELD => ['type' => Validator::PATTERN, 'shape' => FormGate::STAMP_SHAPE],
            ProofOfWork::CHALLENGE_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => ProofOfWork::CHALLENGE_SHAPE,
            ],
            ProofOfWork::SOLUTION_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => ProofOfWork::SOLUTION_SHAPE,
            ],
        ],
    ],
];
