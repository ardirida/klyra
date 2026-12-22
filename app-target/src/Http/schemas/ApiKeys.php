<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Http\ApiKeys;
use Wf\Security\ApiToken;
use Wf\Security\Password;
use Wf\Security\Validator;

/**
 * La schermata delle chiavi dell'API: la pagina, la creazione, la revoca. Un campo per ambito.
 */
$scopes = [];

foreach (ApiKeys::SCOPE_FIELDS as $field) {
    $scopes[$field] = ['type' => Validator::CHOICE, 'values' => [ApiKeys::SCOPE_ON]];
}

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'create' => [
        Validator::FORM => $scopes + [
            ApiKeys::NAME_FIELD => ['type' => Validator::TEXT, 'max' => ApiToken::NAME_MAX],
            ApiKeys::LIFETIME_FIELD => [
                'type' => Validator::CHOICE,
                'values' => array_map(strval(...), ApiToken::LIFETIMES_DAYS),
            ],
            ApiKeys::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
        ],
    ],
    'revoke' => [
        Validator::FORM => [
            ApiKeys::KEY_FIELD => ['type' => Validator::PATTERN, 'shape' => '/^[1-9][0-9]{0,18}$/', 'max' => 19],
        ],
    ],
];
