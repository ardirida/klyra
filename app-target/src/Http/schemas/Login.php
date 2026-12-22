<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Login;
use Wf\Security\Authentication;
use Wf\Security\Destination;
use Wf\Security\FormGate;
use Wf\Security\Password;
use Wf\Security\ProofOfWork;
use Wf\Security\RecoveryCodes;
use Wf\Security\WebAuthn;

/**
 * L'accesso e il secondo passo. Il campo del codice accetta anche la lunghezza di un codice di rientro.
 */

$destination = [
    Routes::DESTINATION => [
        'type' => Validator::PATTERN,
        'shape' => Destination::SHAPE,
        'max' => Destination::MAX_LENGTH,
    ],
];

$outcome = [Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES]];

// Quale codice presenta il secondo passo: senza valore è quello del telefono.
$method = [Routes::CODE_METHOD => ['type' => Validator::CHOICE, 'values' => [Routes::CODE_RECOVERY]]];

return [
    'form' => [Validator::QUERY => $destination + $outcome],
    'submit' => [
        Validator::FORM => $destination + [
            Login::EMAIL_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'username',
                'required' => true,
            ],
            Login::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
                'required' => true,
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
    // L'accesso con una chiave del dispositivo: la firma e la sfida emessa dalla pagina.
    'passkey' => [
        Validator::FORM => $destination + [
            Login::CHALLENGE_FIELD => ['type' => Validator::PATTERN, 'shape' => WebAuthn::ISSUED_SHAPE, 'max' => 142],
            Login::CREDENTIAL_FIELD => ['type' => Validator::ENCODED, 'max' => 1368],
            Login::CLIENT_FIELD => ['type' => Validator::ENCODED, 'max' => 4096],
            Login::AUTHENTICATOR_FIELD => ['type' => Validator::ENCODED, 'max' => 4096],
            Login::SIGNATURE_FIELD => ['type' => Validator::ENCODED, 'max' => 1024],
        ],
    ],
    'challenge' => [Validator::QUERY => $destination + $outcome + $method],
    'verify' => [
        Validator::FORM => $destination + $method + [
            Login::CODE_FIELD => ['type' => Validator::CODE, 'max' => RecoveryCodes::WRITTEN_LENGTH],
        ],
    ],
];
