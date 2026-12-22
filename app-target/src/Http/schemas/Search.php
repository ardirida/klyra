<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Domain\Search;
use Wf\Security\Validator;

/**
 * La ricerca: un testo solo. Un testo troppo corto lo segnala la schermata.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::SEARCH_TEXT => ['type' => Validator::TEXT, 'max' => Search::TERM_MAX],
        ],
    ],
];
