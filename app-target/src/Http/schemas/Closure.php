<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Http\Closure;
use Wf\Security\Authentication;
use Wf\Security\Password;

/**
 * La chiusura del conto, confermata riscrivendo il proprio indirizzo, e la riapertura da collegamento.
 */

return [
    'form' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
        ],
    ],
    'close' => [
        Validator::FORM => [
            Closure::PASSWORD_FIELD => [
                'type' => Validator::SECRET,
                'max' => Password::MAX_LENGTH,
                'autocomplete' => 'current-password',
            ],
            Closure::CONFIRM_FIELD => [
                'type' => Validator::EMAIL,
                'max' => Authentication::EMAIL_MAX,
                'autocomplete' => 'off',
            ],
        ],
    ],
    'offer' => [],
    'restore' => [],
];
