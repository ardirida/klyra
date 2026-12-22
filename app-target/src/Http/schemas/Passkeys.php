<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Passkeys;
use Wf\Security\Password;
use Wf\Security\WebAuthn;

/**
 * Le chiavi del dispositivo: aggiunta, rimozione, password spenta e riaccesa.
 */

$password = [
    Passkeys::PASSWORD_FIELD => [
        'type' => Validator::SECRET,
        'max' => Password::MAX_LENGTH,
        'autocomplete' => 'current-password',
    ],
];

$challenge = [
    Passkeys::CHALLENGE_FIELD => ['type' => Validator::PATTERN, 'shape' => WebAuthn::ISSUED_SHAPE, 'max' => 142],
];

$signed = $challenge + [
    Passkeys::CREDENTIAL_FIELD => ['type' => Validator::ENCODED, 'max' => 1368],
    Passkeys::CLIENT_FIELD => ['type' => Validator::ENCODED, 'max' => 4096],
    Passkeys::AUTHENTICATOR_FIELD => ['type' => Validator::ENCODED, 'max' => 4096],
    Passkeys::SIGNATURE_FIELD => ['type' => Validator::ENCODED, 'max' => 1024],
];

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'add' => [
        Validator::FORM => $password + $challenge + [
            Passkeys::NAME_FIELD => ['type' => Validator::TEXT, 'max' => WebAuthn::NAME_MAX],
            Passkeys::ATTESTATION_FIELD => ['type' => Validator::ENCODED, 'max' => 8192],
            Passkeys::CLIENT_FIELD => ['type' => Validator::ENCODED, 'max' => 4096],
            Passkeys::TRANSPORTS_FIELD => ['type' => Validator::PATTERN, 'shape' => '/^[a-z-]{1,20}(,[a-z-]{1,20})*$/', 'max' => 100],
        ],
    ],
    'remove' => [
        Validator::FORM => $password + [
            Passkeys::KEY_FIELD => ['type' => Validator::PATTERN, 'shape' => '/^[1-9][0-9]{0,18}$/', 'max' => 19],
        ],
    ],
    'disablePassword' => [Validator::FORM => $password],
    'enablePassword' => [Validator::FORM => $signed],
];
