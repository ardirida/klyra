<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Data\Page;
use Wf\Domain\Activity;
use Wf\Domain\CalendarDate;

/**
 * Il registro delle proprie azioni, con i due filtri che lo restringono.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::SINCE => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
            Routes::UNTIL => ['type' => Validator::DATE, 'max' => CalendarDate::LENGTH],
            Routes::KIND => ['type' => Validator::CHOICE, 'values' => Activity::KINDS],
            Routes::CURSOR => ['type' => Validator::PATTERN, 'shape' => Page::SHAPE],
        ],
    ],
];
