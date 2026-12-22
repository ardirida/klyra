<?php
declare(strict_types=1);

use Wf\Security\Validator;

/**
 * Le sonde e la pagina di stato non accettano niente.
 */

return [
    'alive' => [],
    'ready' => [
        Validator::REPLY => ['ready', 'checks'],
    ],
    'show' => [],
];
