<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Recovery;
use Wf\Security\Authentication;
use Wf\Security\FormGate;
use Wf\Security\ProofOfWork;
use Wf\Security\Password;

/**
 * Il recupero della password. Il gettone sta nel percorso, non fra i campi.
 */

$outcome = [Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES]];

return [
    'form' => [Validator::QUERY => $outcome],
    'request' => [
        Validator::FORM => [
            Recovery::EMAIL_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'username',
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
    'choose' => [Validator::QUERY => $outcome],
    'save' => [
        Validator::FORM => [
            Recovery::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'new-password',
            ],
        ],
    ],
];
