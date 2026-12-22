<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Sessions;
use Wf\Security\SessionCookie;
use Wf\Security\SessionStore;

/**
 * Le sessioni aperte, i gesti che le chiudono e la domanda su quanto resta a questa.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'signOut' => [],
    'state' => [
        Validator::REPLY => [Sessions::LEFT],
    ],
    'revoke' => [
        Validator::FORM => [
            Sessions::SESSION_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => SessionCookie::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'revokeAll' => [
        Validator::FORM => [
            Sessions::KEYS_FIELD => ['type' => Validator::CHOICE, 'values' => [Sessions::KEYS_ON]],
        ],
    ],
    'limit' => [
        Validator::FORM => [
            Sessions::LIMIT_FIELD => ['type' => Validator::NUMBER, 'max' => SessionStore::LIMIT_DIGITS],
        ],
    ],
    'offer' => [],
    'revokeByLink' => [],
];
