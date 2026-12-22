<?php
declare(strict_types=1);

use Wf\Security\Validator;
use Wf\Core\Idempotency;
use Wf\Domain\Import;
use Wf\Http\Csv;

/**
 * La tabella dei movimenti in uscita e in entrata. Del file si controlla solo il peso.
 */

$modes = [
    Csv::RUN_FIELD => ['type' => Validator::CHOICE, 'values' => Import::RUNS],
    Csv::EXISTING_FIELD => ['type' => Validator::CHOICE, 'values' => Import::EXISTING_MODES],
    Csv::INVALID_FIELD => ['type' => Validator::CHOICE, 'values' => Import::INVALID_MODES],
    Idempotency::FIELD => ['type' => Validator::PATTERN, 'shape' => Idempotency::SHAPE],

    // Il peso massimo, dichiarato al browser e all'interprete.
    Csv::SIZE_FIELD => ['type' => Validator::NUMBER, 'max' => strlen((string) Import::MAX_BYTES)],
];

return [
    'download' => [],
    'template' => [],
    'form' => [],
    'submit' => [
        Validator::FORM => $modes,
        Validator::FILES => [Csv::FILE_FIELD => ['type' => Validator::FILE]],
    ],
];
