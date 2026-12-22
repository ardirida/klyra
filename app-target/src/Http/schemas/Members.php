<?php
declare(strict_types=1);

use Wf\Core\Idempotency;
use Wf\Core\Routes;
use Wf\Data\Memberships;
use Wf\Domain\Access;
use Wf\Http\Consent;
use Wf\Http\Members;
use Wf\Security\Authentication;
use Wf\Security\Password;
use Wf\Security\Permissions;
use Wf\Security\Validator;

/**
 * L'elenco dei membri e i gesti che lo cambiano.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'invite' => [
        Validator::FORM => [
            Members::EMAIL_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'off',
            ],
            Idempotency::FIELD => ['type' => Validator::PATTERN, 'shape' => Idempotency::SHAPE],

            // Invitare qualcuno chiede la password corrente.
            Consent::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
                'required' => true,
            ],
        ],
    ],
    'withdraw' => [
        Validator::FORM => [
            Members::INVITATION_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'role' => [
        Validator::FORM => [
            Members::MEMBER_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
            Members::ROLE_FIELD => ['type' => Validator::CHOICE, 'values' => Permissions::ASSIGNABLE],

            // La durata del ruolo concesso; senza, vale finché qualcuno lo cambia.
            Access::UNTIL_FIELD => ['type' => Validator::CHOICE, 'values' => Access::choices()],
            Consent::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
            Consent::CONFIRM_FIELD => ['type' => Validator::TEXT, 'max' => Consent::CONFIRM_MAX],
        ],
    ],

    // La richiesta di poter scrivere non porta campi.
    'request' => [Validator::FORM => []],
    'observe' => [
        Validator::FORM => [
            Members::MEMBER_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'restore' => [
        Validator::FORM => [],
    ],
    'remove' => [
        Validator::FORM => [
            Members::MEMBER_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
            Consent::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
            Consent::CONFIRM_FIELD => ['type' => Validator::TEXT, 'max' => Consent::CONFIRM_MAX],
        ],
    ],
];
