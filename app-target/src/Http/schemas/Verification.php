<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Http\Verification;
use Wf\Security\Password;
use Wf\Security\Validator;
use Wf\Security\Token;

/**
 * La conferma dell'indirizzo: il gettone nella stringa di ricerca e la password scelta alla registrazione.
 */

return [
    'confirm' => [
        Validator::QUERY => [
            Routes::TOKEN => ['type' => Validator::PATTERN, 'shape' => Token::SHAPE],
        ],
    ],
    'submit' => [
        Validator::FORM => [
            Verification::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
                'required' => true,
            ],
        ],
    ],
];
