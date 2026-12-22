<?php
declare(strict_types=1);

use Wf\Core\Routes;
use Wf\Data\Approvals as ApprovalStore;
use Wf\Data\Memberships;
use Wf\Domain\Approval;
use Wf\Http\Approvals;
use Wf\Security\Validator;

/**
 * Le richieste di consenso e i tre gesti che le governano.
 */

return [
    'index' => [
        Validator::QUERY => [
            Routes::OUTCOME => ['type' => Validator::CHOICE, 'values' => Routes::OUTCOMES],
            Routes::OPERATION => ['type' => Validator::CHOICE, 'values' => Approval::OPERATIONS],
            Routes::IDENTIFIER => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'request' => [
        Validator::FORM => [
            Approvals::OPERATION_FIELD => [
                'type' => Validator::CHOICE,
                'values' => Approval::OPERATIONS,
            ],
            Approvals::MEMBER_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => Memberships::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'grant' => [
        Validator::FORM => [
            Approvals::REQUEST_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => ApprovalStore::IDENTIFIER_SHAPE,
            ],
        ],
    ],
    'withdraw' => [
        Validator::FORM => [
            Approvals::REQUEST_FIELD => [
                'type' => Validator::PATTERN,
                'shape' => ApprovalStore::IDENTIFIER_SHAPE,
            ],
        ],
    ],
];
