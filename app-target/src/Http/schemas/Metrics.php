<?php
declare(strict_types=1);

use Wf\Core\Release;
use Wf\Core\Router;
use Wf\Core\Routes;
use Wf\Security\Validator;
use Wf\Domain\Metric;
use Wf\Http\Metrics;

/**
 * La pagina delle misure e il rilievo che il browser le manda.
 */

$durationDigits = strlen((string) Metric::MAX_MILLIS);

$widthDigits = strlen((string) Metric::MAX_WIDTH);

$degradationDigits = strlen((string) Metric::MAX_DEGRADATIONS);

return [
    'show' => [
        Validator::QUERY => [
            Routes::BASELINE => ['type' => Validator::PATTERN, 'shape' => Release::REVISION_SHAPE],
            Routes::CANDIDATE => ['type' => Validator::PATTERN, 'shape' => Release::REVISION_SHAPE],
        ],
    ],
    'report' => [
        Validator::FORM => [
            Routes::MEASURED_PATH => ['type' => Validator::TEXT, 'max' => Router::MAX_PATH_LENGTH],
            Routes::MEASURED_MILLIS => ['type' => Validator::NUMBER, 'max' => $durationDigits],
            Routes::SCREEN_WIDTH => ['type' => Validator::NUMBER, 'max' => $widthDigits],
            Routes::DEGRADATIONS => ['type' => Validator::NUMBER, 'max' => $degradationDigits],
            Routes::BLOCKED_MILLIS => ['type' => Validator::NUMBER, 'max' => $durationDigits],
        ],
        Validator::REPLY => [Metrics::RECORDED],
    ],
];
