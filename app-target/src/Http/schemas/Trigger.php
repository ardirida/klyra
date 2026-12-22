<?php
declare(strict_types=1);

use Wf\Security\Validator;
use Wf\Http\Email;

/**
 * L'innesco delle attività periodiche: un campo facoltativo, il messaggio da rimettere in coda.
 */

return [
    'run' => [
        Validator::FORM => [
            Email::MESSAGE_FIELD => ['type' => Validator::PATTERN, 'shape' => '/^[1-9][0-9]{0,9}$/', 'max' => Email::ID_DIGITS],
        ],
        Validator::REPLY => ['locked', 'stopped', 'enforced', 'tasks', 'queue'],
    ],
];
